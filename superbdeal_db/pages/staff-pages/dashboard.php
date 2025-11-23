<?php
// dashboard.php - All-in-one dashboard backend using config.php and PDO
// Staff Dashboard: handles AJAX (stats, bookings, payments, profile) + full frontend (HTML+JS)

// --- START BACKEND LOGIC ---

// --- FIX: Start session early for staff-utils.php (Matching reports.php implementation) ---
session_start();

// --- Load Database Config ---
// Requires ../../backend/config.php (adjust path if needed).
require_once __DIR__ . '/../../config.php';

// ==== GLOBAL UTILITIES & NOTIFICATIONS ====
// Includes json_response, get_logged_in_user, notification functions, and the AJAX router.
require_once __DIR__ . '/staff-utils.php';
        
// The helper functions are now provided by staff_utils.php, so they are removed from here.

// Helper for % change indicator structure (kept here as it's dashboard-specific)
function diff_percent($cur, $prev) {
    $cur = floatval($cur);
    $prev = floatval($prev);
    if ($prev == 0 || $cur == $prev) {
        return [ 'percentage' => 0, 'direction' => 'flat' ];
    }
    $perc = abs($prev) > 0 ? round( 100 * ($cur - $prev) / abs($prev), 1 ) : 0;
    if ($cur > $prev) {
        return [ 'percentage' => $perc, 'direction' => 'up' ];
    } else {
        return [ 'percentage' => $perc, 'direction' => 'down' ];
    }
}

// Helper function to format numbers with commas (kept here as it's dashboard-specific)
function format_number($number) {
    // Format large numbers (like counts) with thousands separator
    return number_format((int)$number, 0, '.', ',');
}


// ===================================
// ==== STAFF ID CHECK & DEFINITION ====
// ===================================
// Get the logged-in staff ID
$staff_id = $_SESSION['user_id'] ?? null;
$staff_user = $staff_id ? get_logged_in_user($pdo) : null;

// ASSUMPTION: To filter by assigned staff, a column named 'assigned_staff_id'
// MUST EXIST in the 'orders' table. If it does not, this filtering will fail.
// This ensures consistency with the bookings.php file.
$STAFF_FILTER_CLAUSE = $staff_id ? " WHERE o.assigned_staff_id = :staff_id " : "";
$STAFF_FILTER_PARAM = $staff_id ? ['staff_id' => $staff_id] : [];


// ============ AJAX ROUTING ====================

// --- Check for action parameter (Matching reports.php implementation) ---
if (!empty($_GET['action'])) {
    
    // Check if the request is for a global notification action.
    // If handled, it will call json_response() and exit the script.
    if (handle_notification_actions($pdo)) {
        // Handled and exited in staff-utils.php
    }

    $action = $_GET['action'];
    
    // Ensure the staff filter clause and parameter definitions are available to the AJAX handler
    if ($staff_id) {
        // Since we cannot pass $STAFF_FILTER_CLAUSE directly, we'll redefine the parameters needed.
        $staff_param = ['staff_id' => $staff_id];
        $filter_clause = " AND assigned_staff_id = :staff_id ";
    } else {
        $staff_param = [];
        $filter_clause = "";
    }


    // STATS
    if ($action === 'stats') {
        
        $curMonth = date('Y-m');

        // Fetch total bookings - FILTERED (NOW MONTHLY)
        $sql_total = "SELECT COUNT(*) as cnt FROM orders WHERE DATE_FORMAT(created_at, '%Y-%m') = :curMonth {$filter_clause}";
        $stmt_total = $pdo->prepare($sql_total);
        $stmt_total->execute(array_merge(['curMonth' => $curMonth], $staff_param));
        $total_bookings = $stmt_total->fetch()['cnt'] ?? 0;
        
        // Fix: Fetch monthly revenue using full_amount (only paid orders) - FILTERED
        $sql_revenue = "SELECT SUM(full_amount) as revenue FROM orders WHERE payment_status='paid' AND DATE_FORMAT(created_at, '%Y-%m') = :curMonth {$filter_clause}";
        $stmt = $pdo->prepare($sql_revenue);
        $stmt->execute(array_merge(['curMonth' => $curMonth], $staff_param));
        $monthly_revenue = $stmt->fetch()['revenue'] ?? 0;
        // Format revenue with two decimal places and commas for thousands
        $monthly_revenue_formatted = $monthly_revenue ? number_format($monthly_revenue, 2, '.', ',') : '0.00';

        // Fetch active clients (distinct users with orders this month) - FILTERED
        // NOTE: This filter uses user_id, not staff_id. We must filter by orders assigned to this staff member.
        $sql_active_clients = "SELECT COUNT(DISTINCT user_id) as cnt FROM orders WHERE DATE_FORMAT(created_at, '%Y-%m') = :curMonth {$filter_clause}";
        $stmt = $pdo->prepare($sql_active_clients);
        $stmt->execute(array_merge(['curMonth' => $curMonth], $staff_param));
        $active_clients = $stmt->fetch()['cnt'] ?? 0;

        // Fetch pending payments (orders with pending/partial_paid status) - FILTERED (NOW MONTHLY)
        // NOTE: The UI shows 'Pending Payments' based on the 'pending' *status* count.
        // It should probably check payment_status != 'paid', but sticking to existing logic for now.
        $sql_pending = "SELECT COUNT(*) as cnt FROM orders WHERE status='pending' AND DATE_FORMAT(created_at, '%Y-%m') = :curMonth {$filter_clause}";
        $stmt_pending = $pdo->prepare($sql_pending);
        $stmt_pending->execute(array_merge(['curMonth' => $curMonth], $staff_param));
        $pending_payments = $stmt_pending->fetch()['cnt'] ?? 0;

        // Previous month for comparison (diff_percent)
        $prevMonth = date('Y-m', strtotime('-1 month'));
        
        // Previous bookings - FILTERED
        $sql_prev_bookings = "SELECT COUNT(*) as cnt FROM orders WHERE DATE_FORMAT(created_at, '%Y-%m') = :prevMonth {$filter_clause}";
        $stmt = $pdo->prepare($sql_prev_bookings);
        $stmt->execute(array_merge(['prevMonth' => $prevMonth], $staff_param));
        $prev_bookings = $stmt->fetch()['cnt'] ?? 0;
        $bookings_change = diff_percent($total_bookings, $prev_bookings);

        // Fix: Previous revenue using full_amount - FILTERED
        $sql_prev_revenue = "SELECT SUM(full_amount) as revenue FROM orders WHERE payment_status='paid' AND DATE_FORMAT(created_at, '%Y-%m') = :prevMonth {$filter_clause}";
        $stmt = $pdo->prepare($sql_prev_revenue);
        $stmt->execute(array_merge(['prevMonth' => $prevMonth], $staff_param));
        $prev_revenue = $stmt->fetch()['revenue'] ?? 0;
        $revenue_change = diff_percent($monthly_revenue, $prev_revenue);

        // Previous active clients - FILTERED
        $sql_prev_clients = "SELECT COUNT(DISTINCT user_id) as cnt FROM orders WHERE DATE_FORMAT(created_at, '%Y-%m') = :prevMonth {$filter_clause}";
        $stmt = $pdo->prepare($sql_prev_clients);
        $stmt->execute(array_merge(['prevMonth' => $prevMonth], $staff_param));
        $prev_clients = $stmt->fetch()['cnt'] ?? 0;
        $clients_change = diff_percent($active_clients, $prev_clients);

        json_response([
            // Apply format_number for counts
            'total_bookings' => format_number($total_bookings), 
            'monthly_revenue' => $monthly_revenue_formatted, // Already formatted
            'active_clients' => format_number($active_clients),
            'pending_payments' => format_number($pending_payments),
            'bookings_change' => $bookings_change,
            'revenue_change' => $revenue_change,
            'clients_change' => $clients_change
        ]);
    }

    // RECENT BOOKINGS - FILTERED (NOW MONTHLY)
    if ($action === 'recent_bookings') {
        $curMonth = date('Y-m'); // Add current month
        // NOTE: We need to use LEFT JOIN on orders (o) to apply the filter on 'o'
        $sql = "
            SELECT o.id, o.appointment_date, u.fullname AS client,
                   COALESCE(s.title, t.title) AS service
            FROM orders o
            LEFT JOIN users u ON u.id = o.user_id
            LEFT JOIN services s ON s.id = o.item_id AND o.is_tyre = 0
            LEFT JOIN tyres t ON t.id = o.item_id AND o.is_tyre = 1
            WHERE DATE_FORMAT(o.created_at, '%Y-%m') = :curMonth {$filter_clause}
            ORDER BY o.appointment_date DESC
            LIMIT 8
        ";
        $stmt = $pdo->prepare($sql);
        $stmt->execute(array_merge(['curMonth' => $curMonth], $staff_param)); // Add curMonth to params
        
        $results = [];
        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $results[] = [
                'id' => $row['id'], // ADDED: Include Order ID
                'client' => $row['client'],
                'service' => $row['service'],
                'appointment_date' => $row['appointment_date']
            ];
        }
        json_response($results);
    }

    // RECENT PAYMENTS - FILTERED (NOW MONTHLY)
    if ($action === 'recent_payments') {
        $curMonth = date('Y-m'); // Add current month
        $sql = "
            SELECT o.id, o.full_amount, o.payment_method, o.created_at, u.fullname AS client
            FROM orders o
            LEFT JOIN users u ON u.id = o.user_id
            WHERE o.payment_status = 'paid' AND DATE_FORMAT(o.created_at, '%Y-%m') = :curMonth {$filter_clause}
            ORDER BY o.created_at DESC
            LIMIT 8
        ";
        $stmt = $pdo->prepare($sql);
        $stmt->execute(array_merge(['curMonth' => $curMonth], $staff_param)); // Add curMonth to params
        
        $results = [];
        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            // Apply format_number for amount (two decimal places and thousands comma)
            $amount_formatted = number_format($row['full_amount'], 2, '.', ',');
            $results[] = [
                'id' => $row['id'],
                'client' => $row['client'],
                'amount' => $amount_formatted,
                'purchase_type' => $row['payment_method'],
                'appointment_date' => $row['created_at'] // Using created_at for payments
            ];
        }
        json_response($results);
    }

    // GET PROFILE (dashboard header/modal)
    if ($action === 'get_profile') {
        $user = get_logged_in_user($pdo);
        if (!$user) {
            http_response_code(401);
            json_response(['error' => 'Not authenticated']);
        }
        unset($user['password']);

        // JSON decode the preferences field for the client-side
        if (isset($user['preferences']) && is_string($user['preferences'])) {
            $user['preferences'] = json_decode($user['preferences'], true);
            if (json_last_error() !== JSON_ERROR_NONE) {
                $user['preferences'] = []; 
            }
        } else if (!isset($user['preferences'])) {
             $user['preferences'] = [];
        }

        json_response($user);
    }

    // Fallback: Unknown
    http_response_code(400);
    json_response(['error' => 'Unknown action']);
}

// ========== FRONTEND: HTML + JS ==========
?>
<!DOCTYPE html>
<html lang="en" class="dark">
<head>
<meta charset="utf-8"/>
<meta content="width=device-width, initial-scale=1.0" name="viewport"/>
<title>Staff Main Dashboard</title>
<link href="../../assets/css/global.css" rel="stylesheet"/>
<link href="https://fonts.googleapis.com/css2?family=Orbitron:wght@400;500;700&display=swap" rel="stylesheet"/>
<link href="https://fonts.googleapis.com/css2?family=Roboto:wght@400;700&display=swap" rel="stylesheet"/>
<link href="https://fonts.googleapis.com/icon?family=Material+Icons" rel="stylesheet"/>

<!-- Load Tailwind and apply the custom theme configuration from history.php -->
<script src="https://cdn.tailwindcss.com?plugins=forms,typography"></script>
<script>
    // --- EXACT Tailwind config copied from history.php for theme consistency ---
    tailwind.config = {
        darkMode: "class",
        theme: {
            extend: {
                colors: {
                    'primary': '#00e5ff',
                    'success': '#10b981', // green-500
                    'warning': '#f59e0b', // amber-500
                    'danger': '#ef4444',  // red-500
                },
                fontFamily: {
                    display: ['Orbitron', 'sans-serif'],
                    body: ['Roboto', 'sans-serif'],
                },
                boxShadow: {
                    'glow-primary': '0 0 10px 2px rgba(0, 229, 255, 0.5)',
                    'glow-primary-hover': '0 0 15px 5px rgba(0, 229, 255, 0.7)',
                },
                borderColor: theme => ({
                    ...theme('colors'),
                    'border-color': 'rgba(0, 229, 255, 0.3)', // A subtle border color for dark mode
                }),
                backgroundColor: theme => ({
                    ...theme('colors'),
                    'bg-main': '#0a192f', // Dark blue background
                    'bg-card': '#1a2a44', // Slightly lighter blue for cards
                    'bg-light': '#2a3a54', // Lightest blue for hover/active states
                }),
                textColor: theme => ({
                    ...theme('colors'),
                    'text-main': '#c9d1d9', // Light gray/blue text
                    'primary': '#00e5ff', // Neon primary
                    'secondary': '#8899a8', // Secondary text
                })
            },
        },
        // Apply custom utility classes (card, sidebar-link, primary-button, table-header)
        plugins: [
            function({ addComponents, theme }) {
                addComponents({
                    '.card': {
                        backgroundColor: theme('backgroundColor.bg-card'),
                        borderRadius: theme('borderRadius.xl'),
                        boxShadow: '0 4px 6px -1px rgba(0, 0, 0, 0.1), 0 2px 4px -2px rgba(0, 0, 0, 0.1), 0 0 15px rgba(0, 229, 255, 0.1)',
                        border: `1px solid ${theme('borderColor.border-color')}`,
                        transition: 'all 0.3s ease-in-out',
                    },
                    '.sidebar-link': {
                        color: theme('textColor.text-main'),
                        '&:hover': {
                            color: theme('textColor.primary'),
                            backgroundColor: theme('backgroundColor.bg-light'),
                            borderRadius: theme('borderRadius.lg'),
                        },
                        '&.active': {
                            color: theme('textColor.primary'),
                            backgroundColor: theme('backgroundColor.bg-light'),
                            boxShadow: theme('boxShadow.glow-primary'),
                            fontWeight: theme('fontWeight.bold'),
                            borderRadius: theme('borderRadius.lg'),
                        },
                    },
                    '.primary-button': {
                        backgroundColor: theme('colors.primary'),
                        color: theme('colors.gray.900'),
                        fontWeight: theme('fontWeight.bold'),
                        padding: '0.75rem 1.5rem',
                        borderRadius: theme('borderRadius.full'),
                        transition: 'all 0.3s ease-in-out',
                        boxShadow: theme('boxShadow.glow-primary'),
                        '&:hover': {
                            boxShadow: theme('boxShadow.glow-primary-hover'),
                            backgroundColor: theme('colors.primary'),
                            transform: 'translateY(-2px)',
                        },
                        '&:active': {
                            transform: 'translateY(0)',
                        }
                    },
                    '.table-header': {
                        padding: theme('spacing.4'),
                        fontWeight: theme('fontWeight.bold'),
                        textTransform: 'uppercase',
                        letterSpacing: theme('letterSpacing.wider'),
                        color: theme('textColor.primary'),
                        borderBottom: `2px solid ${theme('borderColor.border-color')}`,
                    }
                });
            }
        ],
    };
    // --- END Tailwind config ---
</script>

<script>
    // ======================= DASHBOARD JS ===========================

    // --- Dropdown/Sidebar Logic (Shared) ---
    function closeProfileDropdown() {
        const dropdown = document.getElementById('profile-dropdown');
        const arrow = document.getElementById('profile-arrow');
        if (dropdown) {
            dropdown.classList.remove('opacity-100', 'scale-100', 'pointer-events-auto');
            dropdown.classList.add('opacity-0', 'scale-95', 'pointer-events-none');
        }
        if (arrow) {
            arrow.classList.remove('rotate-180');
        }
    }
    function toggleProfileDropdown(event) {
        event.stopPropagation();
        const dropdown = document.getElementById('profile-dropdown');
        const arrow = document.getElementById('profile-arrow');
        const isVisible = dropdown.classList.contains('opacity-100');
        if (isVisible) {
            closeProfileDropdown();
        } else {
            closeNotificationDropdown(); // Ensure only one dropdown is open
            dropdown.classList.remove('opacity-0', 'scale-95', 'pointer-events-none');
            dropdown.classList.add('opacity-100', 'scale-100', 'pointer-events-auto');
            if (arrow) arrow.classList.add('rotate-180');
        }
    }

    function closeNotificationDropdown() {
        const dropdown = document.getElementById('notification-dropdown');
        if (dropdown && dropdown.classList.contains('opacity-100')) {
            dropdown.classList.remove('opacity-100', 'scale-100', 'pointer-events-auto');
            dropdown.classList.add('opacity-0', 'scale-95', 'pointer-events-none');
        }
    }

    function toggleNotificationDropdown(event) {
        event.stopPropagation();
        const dropdown = document.getElementById('notification-dropdown');
        const isVisible = dropdown.classList.contains('opacity-100');

        if (isVisible) {
            closeNotificationDropdown();
        } else {
            closeProfileDropdown(); 
            // Refresh content every time it opens
            fetchNotifications(); 
            dropdown.classList.remove('opacity-0', 'scale-95', 'pointer-events-none');
            dropdown.classList.add('opacity-100', 'scale-100', 'pointer-events-auto');
        }
    }

    // UPDATED: Now targets the original settingsModal (from settings.php)
    function openSettingsModal(event) {
        event.preventDefault();
        const modal = document.getElementById('settingsModal');
        if (modal) {
             // settings.php handles its own backdrop, just trigger the visible state
             modal.classList.remove('opacity-0', 'pointer-events-none');
             modal.classList.add('opacity-100', 'pointer-events-auto');
        }
    }

    // UPDATED: Now targets the original settingsModal (from settings.php)
    function closeSettingsModal(event, isBackdrop = false) {
        const modal = document.getElementById('settingsModal');
        // Only close if the click is directly on the backdrop (ID matches) or if explicitly called (isBackdrop is false)
        if (!event || (event.currentTarget.id === 'settingsModal' && isBackdrop) || !isBackdrop) {
            if (modal) {
                modal.classList.remove('opacity-100', 'pointer-events-auto');
                modal.classList.add('opacity-0', 'pointer-events-none');
            }
        }
    }
    
    function setActiveLink() {
        const currentPath = window.location.pathname.split('/').pop();
        const links = document.querySelectorAll('.sidebar-link');
        const clientSubMenu = document.getElementById('client-sub-menu');
        const clientParentLink = document.getElementById('clients-parent-link');
        const clientToggleIcon = document.getElementById('client-toggle-icon');
        
        const clientGroupPages = ['clients.php', 'history.php'];
        const isActiveClientGroup = clientGroupPages.includes(currentPath);

        links.forEach(link => {
            const href = link.getAttribute('href') ? link.getAttribute('href').split('/').pop() : '';
            if (href === currentPath || (currentPath === '' && href === 'dashboard.php')) {
                link.classList.add('active');
            } else {
                link.classList.remove('active');
            }
        });
        
        if (clientSubMenu && clientParentLink && clientToggleIcon) {
            if (isActiveClientGroup) {
                clientSubMenu.classList.remove('hidden');
                clientToggleIcon.textContent = 'keyboard_arrow_down';
                clientParentLink.classList.remove('active');
                clientParentLink.classList.add('bg-bg-light', 'rounded-lg'); 
            } else {
                clientSubMenu.classList.add('hidden');
                clientToggleIcon.textContent = 'keyboard_arrow_right';
                clientParentLink.classList.remove('bg-bg-light', 'rounded-lg');
            }
        }
    }

    function toggleClientSubMenu(event) {
        event.preventDefault();
        const subMenu = document.getElementById('client-sub-menu');
        const clientLink = document.getElementById('clients-parent-link');
        const toggleIcon = document.getElementById('client-toggle-icon');
        const isActive = !subMenu.classList.contains('hidden');

        if (isActive) {
            subMenu.classList.add('hidden');
            toggleIcon.textContent = 'keyboard_arrow_right';
            clientLink.classList.remove('bg-bg-light', 'rounded-lg');
        } else {
            subMenu.classList.remove('hidden');
            toggleIcon.textContent = 'keyboard_arrow_down';
            clientLink.classList.add('bg-bg-light', 'rounded-lg');
        }
    }
    // --- End Sidebar Logic ---

    function updateChangeIndicator(containerId, changeData) {
        const container = document.getElementById(containerId);
        if (!container) return;
        let icon = 'horizontal_rule';
        let colorClass = 'text-secondary';
        let text = 'No change vs last month';
        
        const colorSuccess = 'text-success';
        const colorDanger = 'text-danger';
        const colorSecondary = 'text-secondary';

        if (changeData && changeData.direction !== 'flat') {
            if (changeData.direction === 'up') {
                icon = 'arrow_upward';
                colorClass = colorSuccess;
                text = `+${changeData.percentage}% vs last month`;
            } else if (changeData.direction === 'down') {
                icon = 'arrow_downward';
                colorClass = colorDanger;
                text = `-${changeData.percentage}% vs last month`;
            }
        } else if (!changeData) {
            text = 'N/A vs last month';
        }
        container.classList.remove(colorSuccess, colorDanger, colorSecondary);
        container.classList.add(colorClass);
        container.innerHTML = `<span class="material-icons text-base mr-1">${icon}</span>${text}`;
    }

    document.addEventListener('click', function(event) {
        const profileDropdown = document.getElementById('profile-dropdown');
        const profileButton = document.getElementById('profile-icon-button');
        const notifDropdown = document.getElementById('notification-dropdown');
        const notifButton = document.getElementById('notification-icon-button');

        if (profileDropdown && profileButton && !profileDropdown.contains(event.target) && !profileButton.contains(event.target)) {
            closeProfileDropdown();
        }
        if (notifDropdown && notifButton && !notifDropdown.contains(event.target) && !notifButton.contains(event.target)) {
            closeNotificationDropdown();
        }
    });

    // --- GLOBAL NOTIFICATION FUNCTIONS ---

    // New function to mark all notifications as read
    async function markAllAsRead() {
        const button = document.getElementById('mark-all-read-button');
        button.disabled = true;
        button.textContent = 'Marking...';
        
        try {
            const res = await fetch('dashboard.php?action=mark_all_read', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({}) // Empty body is fine for this action
            });

            if (res.ok) {
                // Refresh the notification list and count immediately
                await fetchNotifications();
            } else {
                console.error('Failed to mark all as read:', res.status);
            }
        } catch (error) {
            console.error('Error marking all as read:', error);
        } finally {
            button.textContent = 'Mark all as read';
            button.disabled = false;
        }
    }

    async function fetchNotifications() {
        try {
            // Note: The notification AJAX endpoint is now handled by staff_utils.php
            // The URL path needs to reference the PHP file where staff_utils.php is included.
            const res = await fetch('dashboard.php?action=notifications'); 
            const dropdown = document.getElementById('notification-dropdown');
            const countBadge = document.getElementById('notification-count');
            const listContainer = document.getElementById('notification-list-container');
            const headerText = dropdown.querySelector('.font-semibold');
            const markAllButton = document.getElementById('mark-all-read-button');

            if (!res.ok) {
                countBadge.textContent = 'E';
                headerText.textContent = 'Notifications (Error)';
                listContainer.innerHTML = `<div class="px-4 py-3 text-sm text-danger">Error loading notifications.</div>`;
                if(markAllButton) markAllButton.classList.add('hidden');
                return;
            }
            const data = await res.json();
            const notifications = data.notifications || [];
            const unreadCount = data.unread_count || 0;

            countBadge.textContent = unreadCount > 9 ? '9+' : unreadCount.toString();
            countBadge.classList.toggle('hidden', unreadCount === 0); // Hide if 0
            headerText.textContent = `Notifications (${unreadCount} Unread)`;
            if(markAllButton) markAllButton.classList.toggle('hidden', unreadCount === 0);

            listContainer.innerHTML = ''; // Clear existing
            
            if (notifications.length === 0) {
                listContainer.innerHTML = `<div class="px-4 py-3 text-sm text-secondary">No recent notifications.</div>`;
                return;
            }

            for (const notif of notifications) {
                const isReadClass = notif.is_read ? 'text-secondary opacity-70' : 'text-text-main font-semibold';
                const bgColor = notif.is_read ? '' : 'bg-bg-light/50';
                
                // Using a utility function to format text with Markdown bold (**text**)
                const formattedText = notif.text.replace(/\*\*(.*?)\*\*/g, '<strong>$1</strong>');

                listContainer.innerHTML += `
                    <a href="${notif.link}" data-id="${notif.source}_${notif.id}" 
                       class="notification-item block px-4 py-3 border-b border-border-color/30 last:border-b-0 hover:bg-bg-light transition duration-100 ${bgColor}">
                        <div class="flex items-start">
                            <span class="material-icons text-base mr-2 ${notif.is_read ? 'text-secondary' : 'text-primary'}">${notif.icon}</span>
                            <div class="flex-1">
                                <p class="text-sm ${isReadClass} leading-tight">${formattedText}</p>
                                <p class="text-xs text-secondary mt-1">${new Date(notif.timestamp).toLocaleString()}</p>
                            </div>
                        </div>
                    </a>
                `;
            }

            // Attach click handler to mark as read
            document.querySelectorAll('.notification-item').forEach(item => {
                item.addEventListener('click', function(e) {
                    const id = this.getAttribute('data-id');
                    const link = this.getAttribute('href');
                    
                    // Mark as read without blocking navigation
                    fetch('dashboard.php?action=mark_read', {
                        method: 'POST',
                        headers: { 'Content-Type': 'application/json' },
                        body: JSON.stringify({ notification_id: id })
                    }).then(res => {
                        // Optimistically update the UI if the fetch succeeds
                        if (res.ok) {
                            // If the dropdown is still open, refresh the content
                            if (document.getElementById('notification-dropdown').classList.contains('opacity-100')) {
                                // Only update the list content, not close the dropdown
                                fetchNotifications(); 
                            }
                        }
                    }).catch(error => console.error('Error marking read:', error));
                    
                    // Allow navigation if a link exists
                    if (link && link !== '#') {
                       // continue with navigation
                    } else {
                        e.preventDefault();
                    }
                });
            });

        } catch (error) {
            console.error('Error fetching notifications:', error);
            document.getElementById('notification-count').textContent = 'E';
            document.getElementById('notification-dropdown').querySelector('.font-semibold').textContent = 'Notifications (Offline)';
        }
    }
    // --- End Global Notification Functions ---


    // --- Data Fetching Functions (Modified to use new backend structure) ---
    async function fetchDashboardStats() {
        try {
            const res = await fetch('dashboard.php?action=stats');
            if (!res.ok) {
                // Handle non-200 responses (e.g., 400, 500)
                console.error('Failed to fetch stats:', res.status);
                // Set to error state
                document.getElementById('dashboard-total-bookings').textContent = 'Error';
                document.getElementById('dashboard-monthly-revenue').textContent = 'Error';
                document.getElementById('dashboard-active-clients').textContent = 'Error';
                document.getElementById('dashboard-pending-payments').textContent = 'Error';
                throw new Error('Server error when fetching stats.');
            }
            const stats = await res.json();
            
            // Update stat cards
            // Stat values already formatted with commas by PHP backend (format_number)
            document.getElementById('dashboard-total-bookings').textContent = stats.total_bookings ?? '0';
            document.getElementById('dashboard-monthly-revenue').textContent = '₱' + (stats.monthly_revenue ?? '0.00');
            document.getElementById('dashboard-active-clients').textContent = stats.active_clients ?? '0';
            document.getElementById('dashboard-pending-payments').textContent = stats.pending_payments ?? '0';
            
            // Update change indicators
            updateChangeIndicator('bookings-change-container', stats.bookings_change);
            updateChangeIndicator('revenue-change-container', stats.revenue_change);
            updateChangeIndicator('clients-change-container', stats.clients_change);
        } catch (error) {
            console.error('Error fetching dashboard stats:', error);
            // Fallback for network error
            updateChangeIndicator('bookings-change-container', null);
            updateChangeIndicator('revenue-change-container', null);
            updateChangeIndicator('clients-change-container', null);
        }
    }
    async function fetchRecentBookings() {
        try {
            const res = await fetch('dashboard.php?action=recent_bookings');
            const list = document.getElementById('dashboard-bookings-list');
            list.innerHTML = ''; // Clear loading state
            if (!res.ok) {
                list.innerHTML = `<tr><td class="p-4 text-center text-danger" colspan="4">Error loading bookings.</td></tr>`;
                return;
            }
            const bookings = await res.json();
            if (bookings.length === 0) {
                list.innerHTML = `<tr>
                <td class="p-4 text-center text-secondary" colspan="4">No booking activity this month.</td>
            </tr>`;
                return;
            }
            for (const b of bookings) {
                console.log('Fetched Order ID:', b.id); // Log the new ID field
                const dateTime = b.appointment_date || b.created_at; // Use created_at if appointment_date is missing
                const datePart = dateTime?.split(' ')[0] ?? '';
                const timePart = dateTime?.split(' ')[1]?.slice(0,5) ?? '';
                list.innerHTML += `<tr class="border-b border-border-color/20 last:border-b-0 hover:bg-bg-light transition duration-100">
                <td class="p-4 text-text-main font-semibold">
                    <a href="client_details.php?order_id=${b.id}" class="hover:text-primary transition duration-100">${b.client ?? 'Unknown Client'}</a>
                </td>
                <td class="p-4 text-secondary">${b.service ?? 'N/A'}</td>
                <td class="p-4 text-secondary">${datePart}</td>
                <td class="p-4 text-secondary">${timePart}</td>
            </tr>`;
            }
        } catch (error) {
            console.error('Error fetching recent bookings:', error);
            document.getElementById('dashboard-bookings-list').innerHTML = `<tr><td class="p-4 text-center text-danger" colspan="4">Network error loading bookings.</td></tr>`;
        }
    }
    async function fetchRecentPayments() {
        try {
            const res = await fetch('dashboard.php?action=recent_payments');
            const list = document.getElementById('dashboard-payments-list');
            list.innerHTML = ''; // Clear loading state
            if (!res.ok) {
                 list.innerHTML = `<tr><td class="p-4 text-center text-danger" colspan="5">Error loading payments.</td></tr>`;
                return;
            }
            const payments = await res.json();
            if (payments.length === 0) {
                list.innerHTML = `<tr>
                <td class="p-4 text-center text-secondary" colspan="5">No payment transactions this month.</td>
            </tr>`;
                return;
            }
            for (const p of payments) {
                const datePart = p.appointment_date?.split(' ')[0] ?? '';
                // NOTE: p.amount is already formatted with commas by PHP backend
                list.innerHTML += `<tr class="border-b border-border-color/20 last:border-b-0 hover:bg-bg-light transition duration-100">
                <td class="p-4 text-secondary font-mono text-xs">${p.id}</td>
                <td class="p-4 text-text-main font-semibold">
                    <a href="client_details.php?order_id=${p.id}" class="hover:text-primary transition duration-100">${p.client ?? 'Unknown Client'}</a>
                </td>
                <td class="p-4 text-primary font-bold">₱${p.amount ?? '0.00'}</td>
                <td class="p-4 text-secondary">${p.purchase_type ?? 'N/A'}</td>
                <td class="p-4 text-secondary">${datePart}</td>
            </tr>`;
            }
        } catch (error) {
            console.error('Error fetching recent payments:', error);
            document.getElementById('dashboard-payments-list').innerHTML = `<tr><td class="p-4 text-center text-danger" colspan="5">Network error loading payments.</td></tr>`;
        }
    }
    
    // Combined refresh function
    async function refreshDashboard() {
        // Show loading state immediately
        document.getElementById('dashboard-total-bookings').textContent = '...';
        document.getElementById('dashboard-monthly-revenue').textContent = '...';
        document.getElementById('dashboard-active-clients').textContent = '...';
        document.getElementById('dashboard-pending-payments').textContent = '...';
        document.getElementById('bookings-change-container').innerHTML = `<span class="text-secondary">Loading...</span>`;
        document.getElementById('revenue-change-container').innerHTML = `<span class="text-secondary">Loading...</span>`;
        document.getElementById('clients-change-container').innerHTML = `<span class="text-secondary">Loading...</span>`;
        document.getElementById('dashboard-bookings-list').innerHTML = `<tr><td class="p-4 text-center text-secondary" colspan="4">Loading...</td></tr>`;
        document.getElementById('dashboard-payments-list').innerHTML = `<tr><td class="p-4 text-center text-secondary" colspan="5">Loading...</td></tr>`;
        
        // Initial fetch for count
        fetchNotifications();
        
        await Promise.all([fetchDashboardStats(), fetchRecentBookings(), fetchRecentPayments()]);
    }
    
    async function loadDashboardProfileData() {
        try {
            const res = await fetch('dashboard.php?action=get_profile');
            if (!res.ok) {
                const nameEl = document.getElementById('dashboard-user-name');
                if (nameEl) nameEl.textContent = 'Welcome, Guest';
                return;
            }
            const data = await res.json();
            if (data.error) {
                document.getElementById('dashboard-user-name').textContent = 'Welcome (Error)';
                return;
            }
            const nameEl = document.getElementById('dashboard-user-name');
            if (nameEl) {
                const displayName = data.fullname || data.email || 'User';
                nameEl.textContent = `Welcome, ${displayName.split(' ')[0]}`;
            }
            const avatarEl = document.getElementById('dashboard-user-avatar');
            if (avatarEl) {
                const defaultAvatar = 'https://placehold.co/32x32/0a192f/00e5ff?text=S';
                // Check if preferences exists and is an object (was JSON decoded in PHP)
                const profilePic = data.preferences && typeof data.preferences === 'object' ? data.preferences.profilePictureUrl : null;
                if (profilePic) {
                    // FIX: Construct the path correctly assuming 'uploads/' is parallel to 'staff/'
                    avatarEl.src = profilePic.startsWith('uploads/') ? '../' + profilePic : defaultAvatar;
                } else {
                    const initials = (data.fullname || 'S').charAt(0).toUpperCase();
                    avatarEl.src = `https://placehold.co/32x32/0a192f/00e5ff?text=${initials}`;
                }
                avatarEl.onerror = () => {
                    avatarEl.src = defaultAvatar;
                    avatarEl.onerror = null;
                };
            }
            // Check if preferences exists and is an object
            const isDark = data.preferences && typeof data.preferences === 'object' ? data.preferences.isDarkMode === true : true;
            document.documentElement.classList.toggle('dark', isDark);
        } catch (e) {
            console.error('Error loading profile data:', e);
            const nameEl = document.getElementById('dashboard-user-name');
            if (nameEl) { nameEl.textContent = 'Welcome (Error)'; }
        }
    }
    window.loadDashboardProfileData = loadDashboardProfileData;
    window.toggleProfileDropdown = toggleProfileDropdown;
    window.closeProfileDropdown = closeProfileDropdown;
    window.toggleNotificationDropdown = toggleNotificationDropdown;
    window.closeNotificationDropdown = closeNotificationDropdown;
    // Expose settings functions globally
    window.openSettingsModal = openSettingsModal;
    window.closeSettingsModal = closeSettingsModal;
    window.onload = setActiveLink;
    document.addEventListener('DOMContentLoaded', function() {
        refreshDashboard();
        loadDashboardProfileData();
        const refreshBtn = document.getElementById('refresh-data-button');
        if (refreshBtn) {
            refreshBtn.addEventListener('click', refreshDashboard);
        }
    });
</script>
<style>
    .dashboard-container { height: 100vh; overflow-y: auto; }
    .data-card { padding: 1.5rem; }
    /* Keeping font styles specific to the dark theme for Orbitron/Roboto combination */
    .data-card-title { font-family: 'Orbitron', sans-serif; font-size: 0.875rem; }
    .data-card-value { font-family: 'Orbitron', sans-serif; font-size: 2.25rem; font-weight: 700; margin-top: 0.25rem; }
    .table-container { max-height: 400px; overflow-y: auto; }
</style>
</head>
<!-- Body classes updated to use theme names -->
<body class="bg-bg-main font-body text-text-main antialiased dashboard-container">

<div class="flex">
    <!-- Sidebar -->
    <aside class="w-64 fixed top-0 left-0 h-full bg-bg-card border-r border-border-color p-4 flex flex-col z-30">
        <div class="text-2xl font-display text-primary mb-8 border-b border-border-color pb-4">Staff Portal</div>
        <nav class="space-y-2 flex-grow">
            <!-- Dashboard Link -->
            <a href="dashboard.php" class="flex items-center sidebar-link active p-3">
                <span class="material-icons mr-3 text-lg">dashboard</span> Dashboard
            </a>
            <!-- Bookings Link -->
            <a href="bookings.php" class="flex items-center sidebar-link p-3">
                <span class="material-icons mr-3 text-lg">schedule</span> Bookings
            </a>
            <!-- Clients Parent/Submenu Block -->
            <div>
                <!-- Clients Parent Link (Note: this link now toggles the submenu) -->
                <a href="#" id="clients-parent-link" onclick="toggleClientSubMenu(event)" class="flex items-center p-3 sidebar-link">
                    <span class="material-icons mr-3 text-lg">people</span>
                    Clients
                    <span id="client-toggle-icon" class="material-icons ml-auto text-sm transition-transform duration-300">
                        keyboard_arrow_right <!-- Initial arrow content -->
                    </span>
                </a>
                
                <div id="client-sub-menu" class="space-y-1 pt-1 transition-all duration-300 ease-in-out collapse-transition hidden">
                    <a href="clients.php" class="flex items-center sidebar-link p-3 text-sm rounded-lg pl-8">
                        <span class="material-icons mr-3 text-base">person_search</span>
                        Current Clients
                    </a>
                    <a href="history.php" class="flex items-center sidebar-link p-3 text-sm rounded-lg pl-8">
                        <span class="material-icons mr-3 text-base">history</span>
                        Customer History
                    </a>
                </div>
            </div>
            <!-- Payments Link -->
            <a href="payments.php" class="flex items-center sidebar-link p-3">
                <span class="material-icons mr-3 text-lg">payments</span> Payments
            </a>
            <!-- Reports Link -->
            <a href="reports.php" class="flex items-center sidebar-link p-3">
                <span class="material-icons mr-3 text-lg">assessment</span> Reports
            </a>
        </nav>
        <div class="mt-8 text-center border-t border-border-color pt-4">
            <p class="text-sm text-secondary">V 1.2.1</p>
        </div>
    </aside>
    <div class="flex-1 ml-64 p-8">
        <header class="flex justify-between items-center pb-6 border-b border-border-color/50 mb-8">
            <div>
                <h1 class="text-3xl font-display text-primary">System Overview</h1>
                <span id="dashboard-user-name" class="text-lg text-secondary font-body">Welcome...</span>
            </div>
            <div class="flex items-center space-x-4">
                <div class="relative">
                    <button id="notification-icon-button" onclick="toggleNotificationDropdown(event)" class="relative p-2 rounded-full bg-bg-light hover:bg-bg-light/75 transition duration-150 text-text-main hover:text-primary">
                        <span class="material-icons">notifications</span>
                        <!-- Notification Count (Updated by JS) -->
                        <span id="notification-count" class="absolute top-0 right-0 inline-flex items-center justify-center w-5 h-5 text-xs font-bold leading-none text-gray-900 transform translate-x-1/2 -translate-y-1/2 bg-primary rounded-full ring-2 ring-bg-main">...</span>
                    </button>
                    <!-- Notification Dropdown (Dynamic Content) -->
                    <div id="notification-dropdown" class="absolute right-0 mt-2 w-72 bg-bg-main border border-border-color rounded-lg shadow-xl py-2 z-50 transform origin-top-right transition-all duration-200 opacity-0 scale-95 pointer-events-none">
                        <!-- Header Text (Updated by JS) -->
                        <div class="px-4 py-2 text-sm font-semibold text-primary border-b border-border-color/50">Notifications (...)</div>
                        
                        <!-- DYNAMIC LIST CONTAINER -->
                        <div id="notification-list-container">
                            <!-- Loading state on initial load -->
                            <div class="px-4 py-3 text-sm text-secondary">Loading...</div>
                        </div>
                        
                        <!-- REPLACED: View All Activity with Mark All As Read Button -->
                        <button id="mark-all-read-button" onclick="markAllAsRead()" class="block w-full text-center text-xs text-primary py-2 hover:bg-bg-light/50 transition duration-100 border-t border-border-color/50 mt-1 pt-2 hidden">
                             <span class="material-icons text-sm align-middle mr-1">done_all</span>
                             Mark all as read
                        </button>
                    </div>
                </div>
                <div class="relative">
                    <button id="profile-icon-button" onclick="toggleProfileDropdown(event)" class="flex items-center p-2 rounded-full bg-bg-light hover:bg-bg-light/75 transition duration-1G0">
                        <img id="dashboard-user-avatar" 
                             src="https://placehold.co/32x32/0a192f/00e5ff?text=S" 
                             onerror="this.onerror=null; this.src='https://placehold.co/32x32/0a192f/00e5ff?text=S';" 
                             alt="Staff Profile" 
                             class="w-8 h-8 rounded-full border-2 border-primary object-cover">

                        <span id="profile-arrow" class="material-icons text-sm ml-2 text-primary transition-transform duration-200">keyboard_arrow_down</span>
                    </button>
                    <div id="profile-dropdown" class="absolute right-0 mt-2 w-48 bg-bg-main border border-border-color rounded-lg shadow-xl py-1 z-50 transform origin-top-right transition-all duration-200 opacity-0 scale-95 pointer-events-none">
                        <a href="#" onclick="openSettingsModal(event); closeProfileDropdown();" class="flex items-center px-4 py-2 text-sm text-text-main hover:bg-bg-light hover:text-primary">
                            <span class="material-icons mr-2 text-base">account_circle</span>
                            Profile & Settings
                        </a>
                        <a href="../../logout.php" class="block px-4 py-2 text-sm text-text-main hover:bg-bg-light hover:text-primary border-t border-border-color/50 mt-1 pt-2">Log Out</a>
                    </div>
                </div>
            </div>
        </header>
        <main>
            <div class="grid grid-cols-1 md:grid-cols-4 gap-6">
                <!-- Data Card: Uses the shared .card utility class -->
                <div class="card data-card">
                    <p class="data-card-title">Monthly Bookings</p>
                    <p class="data-card-value text-primary" id="dashboard-total-bookings">...</p>
                    <div class="flex items-center text-sm mt-2 text-secondary" id="bookings-change-container">
                        <span>Loading...</span>
                    </div>
                </div>
                <!-- Data Card: Uses the shared .card utility class -->
                <div class="card data-card">
                    <p class="data-card-title">Monthly Revenue</p>
                    <p class="data-card-value text-primary" id="dashboard-monthly-revenue">...</p>
                    <div class="flex items-center text-sm mt-2 text-secondary" id="revenue-change-container">
                        <span>Loading...</span>
                    </div>
                </div>
                <!-- Data Card: Uses the shared .card utility class -->
                <div class="card data-card">
                    <p class="data-card-title">Active Clients</p>
                    <p class="data-card-value text-primary" id="dashboard-active-clients">...</p>
                    <div class="flex items-center text-sm mt-2 text-secondary" id="clients-change-container">
                        <span>Loading...</span>
                    </div>
                </div>
                <!-- Data Card: Uses the shared .card utility class -->
                <div class="card data-card">
                    <p class="data-card-title">Pending Payments</p>
                    <p class="data-card-value text-primary" id="dashboard-pending-payments">...</p>
                    <div class="flex items-center text-warning text-sm mt-2">
                        <span class="material-icons text-base mr-1">info</span>
                        Action Required
                    </div>
                </div>
            </div>
            <div class="mt-8 grid grid-cols-1 lg:grid-cols-2 gap-6">
                <div>
                    <h2 class="text-xl font-display text-text-main mb-4 border-b border-border-color/50 pb-2">Recent Bookings</h2>
                    <!-- Table Card: Uses the shared .card utility class -->
                    <div class="card table-container">
                        <table class="w-full text-left">
                            <thead>
                                <tr>
                                    <!-- Using the shared .table-header utility class -->
                                    <th class="table-header">Client</th>
                                    <th class="table-header">Service</th>
                                    <th class="table-header">Date</th>
                                    <th class="table-header">Time</th>
                                </tr>
                            </thead>
                            <tbody id="dashboard-bookings-list">
                                <tr>
                                    <td class="p-4 text-center text-secondary" colspan="4">Loading...</td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </div>
                <div>
                    <h2 class="text-xl font-display text-text-main mb-4 border-b border-border-color/50 pb-2">Recent Payments</h2>
                    <!-- Table Card: Uses the shared .card utility class -->
                    <div class="card table-container">
                        <table class="w-full text-left">
                            <thead>
                                <tr>
                                    <!-- Using the shared .table-header utility class -->
                                    <th class="table-header">Transaction ID</th>
                                    <th class="table-header">Client</th>
                                    <th class="table-header">Amount</th>
                                    <th class="table-header">Method</th>
                                    <th class="table-header">Date Paid</th>
                                </tr>
                            </thead>
                            <tbody id="dashboard-payments-list">
                                <tr>
                                    <td class="p-4 text-center text-secondary" colspan="5">Loading...</td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
            <div class="mt-8 text-center">
                <!-- Using the shared .primary-button utility class -->
                <button id="refresh-data-button" class="primary-button flex items-center mx-auto">
                    <span class="material-icons mr-2">refresh</span>
                    Refresh Data
                </button>
            </div>
        </main>
    </div>
</div>

<!-- Include the global settings modal here. settings.php contains the modal with ID 'settingsModal' -->
<?php include '../settings.php'; ?>

</body>
</html>