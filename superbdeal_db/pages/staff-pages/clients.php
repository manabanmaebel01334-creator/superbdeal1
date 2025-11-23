<?php
// clients.php - Now using the theme and backend hooks from dashboard.php
// Handles notifications and profile, plus client list display AND client detail view.

// --- START BACKEND LOGIC (Copied from dashboard.php) ---

// --- FIX: Start session early for staff-utils.php ---
session_start();

// --- Load Database Config ---
require_once __DIR__ . '/../../config.php';

// ==== GLOBAL UTILITIES & NOTIFICATIONS ====
// Includes json_response, get_logged_in_user, notification functions, and the AJAX router.
require_once __DIR__ . '/staff-utils.php';
        
// ===================================
// ==== STAFF ID CHECK & DEFINITION ====
// ===================================
// Get the logged-in staff ID. This is crucial for filtering data.
$staff_id = $_SESSION['user_id'] ?? null;
$staff_user = $staff_id ? get_logged_in_user($pdo) : null;

// ============ AJAX ROUTING ====================
// This file only needs the notification and profile actions from the dashboard.

// --- Check for action parameter ---
if (!empty($_GET['action'])) {
    
    // Check if the request is for a global notification action.
    if (handle_notification_actions($pdo)) {
        // Handled and exited in staff-utils.php
    }

    $action = $_GET['action'];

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

    // --- NEW ACTION: Get Client Details (NOW CONNECTED TO DB) ---
    if ($action === 'get_client_details') {
        // Ensure staff is logged in
        if (!$staff_id) {
            http_response_code(401);
            json_response(['error' => 'Not authenticated']);
        }
        
        $client_id = $_GET['client_id'] ?? 0;
        
        // --- 1. Get Client Info (from users table) ---
        // We also check that this client has an order assigned to this staff member.
        $sql_user = "
            SELECT u.id, u.fullname, u.email
            FROM users u
            WHERE u.id = :client_id AND u.role = 'customer'
            AND EXISTS (
                SELECT 1 FROM orders o 
                WHERE o.user_id = u.id AND o.assigned_staff_id = :staff_id
            )
        ";
        $stmt_user = $pdo->prepare($sql_user);
        $stmt_user->execute(['client_id' => $client_id, 'staff_id' => $staff_id]);
        $client_info = $stmt_user->fetch(PDO::FETCH_ASSOC);

        if (!$client_info) {
            http_response_code(404);
            json_response(['error' => 'Client not found or not assigned to this staff member.']);
        }

        // --- 2. Get Contact Info (from *most recent* order) ---
        $sql_contact = "
            SELECT contact_phone, delivery_address
            FROM orders
            WHERE user_id = :client_id AND assigned_staff_id = :staff_id
            ORDER BY created_at DESC
            LIMIT 1
        ";
        $stmt_contact = $pdo->prepare($sql_contact);
        $stmt_contact->execute(['client_id' => $client_id, 'staff_id' => $staff_id]);
        $contact_info = $stmt_contact->fetch(PDO::FETCH_ASSOC);

        // --- 3. Get Client History (all orders) ---
        $sql_history = "
            SELECT 
                o.created_at,
                o.status,
                o.amount,
                o.purchase_type,
                COALESCE(s.title, t.title, o.service, 'Manual Order') as description
            FROM orders o
            LEFT JOIN services s ON s.id = o.item_id AND o.is_tyre = 0
            LEFT JOIN tyres t ON t.id = o.item_id AND o.is_tyre = 1
            WHERE o.user_id = :client_id AND o.assigned_staff_id = :staff_id
            ORDER BY o.created_at DESC
        ";
        $stmt_history = $pdo->prepare($sql_history);
        $stmt_history->execute(['client_id' => $client_id, 'staff_id' => $staff_id]);
        $history_raw = $stmt_history->fetchAll(PDO::FETCH_ASSOC);

        // --- 4. Format Data for JSON Response ---
        
        // Determine Status from last order
        $last_status = $history_raw[0]['status'] ?? 'inactive';
        $status_text = 'Inactive';
        $status_color = 'danger';
        if ($last_status === 'paid') {
            $status_text = 'Active';
            $status_color = 'success';
        } elseif ($last_status === 'pending') {
            $status_text = 'Pending';
            $status_color = 'warning';
        }

        // Format history
        $history = [];
        foreach ($history_raw as $item) {
            $type_text = 'Order';
            $type_color = 'blue';
            $item_status = strtolower($item['status']);

            // --- NEW AMOUNT LOGIC based on user request ---
            if ($item_status == 'pending') {
                $amount_text = 'Pending';
                $amount_color = 'text-warning'; // Yellow for pending
                $type_text = 'Booking';
                $type_color = 'blue';
            } else {
                // All other statuses are "complete" and show the price
                $amount_text = '₱' . number_format($item['amount'], 2);
                
                if ($item_status == 'paid') {
                    $type_text = 'Payment';
                    $type_color = 'green';
                    $amount_color = 'text-success'; // Green for paid amount
                } else if ($item_status == 'canceled' || $item_status == 'failed') {
                    $type_text = 'Order';
                    $type_color = 'red';
                    $amount_color = 'text-danger'; // Red for canceled/failed
                } else {
                    // Default for 'partial_paid' or other statuses
                    $type_text = 'Order';
                    $type_color = 'blue';
                    $amount_color = 'text-text-main'; // Standard price color
                }
            }
            // --- END NEW AMOUNT LOGIC ---
            
            $history[] = [
                "date" => date("Y-m-d", strtotime($item['created_at'])),
                "type" => $type_text,
                "typeColor" => $type_color,
                "desc" => $item['description'],
                "amount" => $amount_text,
                "amountColor" => $amount_color
            ];
        }

        $response_data = [
            "name" => $client_info['fullname'],
            "id" => 'C-' . $client_info['id'],
            "status" => $status_text,
            "statusColor" => $status_color,
            "email" => $client_info['email'],
            "phone" => $contact_info['contact_phone'] ?? 'N/A',
            "address" => $contact_info['delivery_address'] ?? 'N/A',
            "history" => $history
        ];
        
        json_response($response_data);
    }


    // Fallback: Unknown action for this page
    http_response_code(400);
    json_response(['error' => 'Unknown action or action not applicable to this page.']);
}

// ===================================
// ==== PAGE LOAD DATA FETCHING ====
// ===================================
// This code runs BEFORE the HTML is rendered.
// We must check if staff is logged in.
if (!$staff_id) {
    // Redirect to login or show error if not logged in
    // For this example, we'll just show empty data.
    $total_clients = 0;
    $new_clients = 0;
    $active_clients = 0;
    $clients_list = [];
} else {
    // --- Stat 1: Total Clients (Unique clients assigned to this staff) ---
    $sql_total_clients = "SELECT COUNT(DISTINCT o.user_id) as cnt FROM orders o WHERE o.assigned_staff_id = :staff_id";
    $stmt = $pdo->prepare($sql_total_clients);
    $stmt->execute(['staff_id' => $staff_id]);
    $total_clients = $stmt->fetch()['cnt'] ?? 0;

    // --- Stat 2: New Clients (Month) (Clients whose *first order* with this staff was this month) ---
    $sql_new_clients = "
        SELECT COUNT(user_id) as cnt FROM (
            SELECT 
                user_id, 
                MIN(created_at) as first_order_date
            FROM orders
            WHERE assigned_staff_id = :staff_id
            GROUP BY user_id
        ) as first_orders
        WHERE first_order_date >= DATE_FORMAT(NOW(), '%Y-%m-01')
    ";
    $stmt = $pdo->prepare($sql_new_clients);
    $stmt->execute(['staff_id' => $staff_id]);
    $new_clients = $stmt->fetch()['cnt'] ?? 0;

    // --- Stat 3: Active Clients (Clients with an order in the last 6 months) ---
    $sql_active_clients = "
        SELECT COUNT(DISTINCT o.user_id) as cnt 
        FROM orders o 
        WHERE o.assigned_staff_id = :staff_id 
        AND o.created_at >= DATE_SUB(NOW(), INTERVAL 6 MONTH)
    ";
    $stmt = $pdo->prepare($sql_active_clients);
    $stmt->execute(['staff_id' => $staff_id]);
    $active_clients = $stmt->fetch()['cnt'] ?? 0;

    // --- Client List Table Data ---
    // Gets all customers (u) who have at least one order (o) assigned to this staff member.
    // It also gets the status of their *most recent* order.
    $sql_client_list = "
        SELECT 
            u.id, 
            u.fullname, 
            u.email,
            (
                SELECT o.status 
                FROM orders o 
                WHERE o.user_id = u.id AND o.assigned_staff_id = :staff_id_1 
                ORDER BY o.created_at DESC 
                LIMIT 1
            ) as last_status
        FROM users u
        WHERE u.role = 'customer'
        AND EXISTS (
            SELECT 1 FROM orders o 
            WHERE o.user_id = u.id AND o.assigned_staff_id = :staff_id_2
        )
    ";
    $stmt_clients = $pdo->prepare($sql_client_list);
    // FIX: Provide a unique parameter for each placeholder
    $stmt_clients->execute([
        'staff_id_1' => $staff_id,
        'staff_id_2' => $staff_id
    ]);
    $clients_list = $stmt_clients->fetchAll(PDO::FETCH_ASSOC);
}


// ========== FRONTEND: HTML + JS ==========
?>
<!DOCTYPE html>
<html lang="en" class="dark">
<head>
<meta charset="utf-8"/>
<meta content="width=device-width, initial-scale=1.0" name="viewport"/>
<!-- Changed title -->
<title>Clients - Staff Portal</title> 
<link href="../../assets/css/global.css" rel="stylesheet"/>
<!-- FIX: Corrected 'https.` to 'https://' -->
<link href="https://fonts.googleapis.com/css2?family=Orbitron:wght@400;500;700&display=swap" rel="stylesheet"/>
<link href="https://fonts.googleapis.com/css2?family=Roboto:wght@400;700&display=swap" rel="stylesheet"/>
<link href="https://fonts.googleapis.com/icon?family=Material+Icons" rel="stylesheet"/>

<!-- Load Tailwind and apply the custom theme configuration from dashboard.php -->
<script src="https://cdn.tailwindcss.com?plugins=forms,typography"></script>
<!-- FIX: Added the opening <script> tag here -->
<script>
    // --- EXACT Tailwind config copied from dashboard.php for theme consistency ---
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
                    },
                    // Button variant for secondary actions
                    '.secondary-button': {
                        backgroundColor: 'transparent',
                        color: theme('colors.primary'),
                        border: `1px solid ${theme('colors.primary')}`,
                        fontWeight: theme('fontWeight.bold'),
                        padding: '0.5rem 1rem', // Smaller padding
                        fontSize: '0.875rem',
                        borderRadius: theme('borderRadius.full'),
                        transition: 'all 0.3s ease-in-out',
                        '&:hover': {
                            backgroundColor: 'rgba(0, 229, 255, 0.1)',
                            boxShadow: theme('boxShadow.glow-primary'),
                        }
                    },
                    // Button variant for primary actions in detail view
                    '.primary-button-small': {
                        backgroundColor: theme('colors.primary'),
                        color: theme('colors.gray.900'),
                        fontWeight: theme('fontWeight.bold'),
                        padding: '0.5rem 1rem', // Smaller padding
                        fontSize: '0.875rem',
                        borderRadius: theme('borderRadius.full'),
                        transition: 'all 0.3s ease-in-out',
                        boxShadow: theme('boxShadow.glow-primary'),
                        '&:hover': {
                            boxShadow: theme('boxShadow.glow-primary-hover'),
                            transform: 'translateY(-1px)',
                        },
                    }
                });
            }
        ],
    };
    // --- END Tailwind config ---
</script>

<script>
    // ======================= SHARED JS (From Dashboard) ===========================

    // --- Dropdown/Sidebar Logic (Shared) ---
    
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

    // --- Global Click Listener ---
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

    // --- NEW: Mark All As Read Function ---
    async function markAllAsRead() {
        const button = document.getElementById('mark-all-read-button');
        const originalText = button.textContent;
        button.disabled = true;
        button.textContent = 'Marking...';
        
        try {
            // Use this page's PHP file path
            const res = await fetch('clients.php?action=mark_all_read', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({})
            });

            if (res.ok) {
                await fetchNotifications();
            } else {
                console.error('Failed to mark all as read:', res.status);
            }
        } catch (error) {
            console.error('Error marking all as read:', error);
        } finally {
            button.textContent = originalText;
            button.disabled = false;
        }
    }

    // --- GLOBAL NOTIFICATION FUNCTIONS ---
    async function fetchNotifications() {
        try {
            // Note: The notification AJAX endpoint is handled by this file's PHP backend
            const res = await fetch('clients.php?action=notifications'); 
            const dropdown = document.getElementById('notification-dropdown');
            const countBadge = document.getElementById('notification-count');
            const listContainer = document.getElementById('notification-list-container');
            const headerText = dropdown.querySelector('.font-semibold');
            const markAllButton = document.getElementById('mark-all-read-button'); // Get the button

            if (!res.ok) {
                countBadge.textContent = 'E';
                headerText.textContent = 'Notifications (Error)';
                listContainer.innerHTML = `<div class="px-4 py-3 text-sm text-danger">Error loading notifications.</div>`;
                if(markAllButton) markAllButton.classList.add('hidden'); // Hide on error
                return;
            }
            const data = await res.json();
            const notifications = data.notifications || [];
            const unreadCount = data.unread_count || 0;

            countBadge.textContent = unreadCount > 9 ? '9+' : unreadCount.toString();
            countBadge.classList.toggle('hidden', unreadCount === 0); // Hide if 0
            headerText.textContent = `Notifications (${unreadCount} Unread)`;
            if(markAllButton) markAllButton.classList.toggle('hidden', unreadCount === 0); // Show/hide Mark All

            listContainer.innerHTML = ''; // Clear existing
            
            if (notifications.length === 0) {
                listContainer.innerHTML = `<div class="px-4 py-3 text-sm text-secondary">No recent notifications.</div>`;
                return;
            }

            for (const notif of notifications) {
                const isReadClass = notif.is_read ? 'text-secondary opacity-70' : 'text-text-main font-semibold';
                const bgColor = notif.is_read ? '' : 'bg-bg-light/50';
                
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
                    
                    fetch('clients.php?action=mark_read', {
                        method: 'POST',
                        headers: { 'Content-Type': 'application/json' },
                        body: JSON.stringify({ notification_id: id })
                    }).then(res => {
                        if (res.ok) {
                            if (document.getElementById('notification-dropdown').classList.contains('opacity-100')) {
                                fetchNotifications(); 
                            }
                        }
                    }).catch(error => console.error('Error marking read:', error));
                    
                    if (link && link !== '#') {
                       // continue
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

    // --- Profile/Header Data Loading ---
    async function loadDashboardProfileData() {
        try {
            // Use this page's PHP backend
            const res = await fetch('clients.php?action=get_profile'); 
            if (!res.ok) {
                console.error("Failed to load profile data");
                return;
            }
            const data = await res.json();
            if (data.error) {
                console.error("Error in profile data:", data.error);
                return;
            }

            const avatarEl = document.getElementById('dashboard-user-avatar');
            if (avatarEl) {
                const defaultAvatar = 'https://placehold.co/32x32/0a192f/00e5ff?text=S';
                const profilePic = data.preferences && typeof data.preferences === 'object' ? data.preferences.profilePictureUrl : null;
                if (profilePic) {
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
            const isDark = data.preferences && typeof data.preferences === 'object' ? data.preferences.isDarkMode === true : true;
            document.documentElement.classList.toggle('dark', isDark);
        } catch (e) {
            console.error('Error loading profile data:', e);
        }
    }
    
    // --- ================================== ---
    // --- NEW JS FOR CLIENT VIEW TOGGLING ---
    // --- ================================== ---

    function showClientList(event) {
        if (event) event.preventDefault();
        document.getElementById('client-list-view').classList.remove('hidden');
        document.getElementById('client-detail-view').classList.add('hidden');
    }

    function showClientDetails(clientId) {
        // The client ID from the data attribute will be just the number (e.g., "1025")
        // The AJAX endpoint expects just the number.
        document.getElementById('client-list-view').classList.add('hidden');
        document.getElementById('client-detail-view').classList.remove('hidden');
        
        // Set loading placeholders
        setLoadingPlaceholders();
        
        // Fetch and populate data
        fetchClientDetails(clientId);
    }

    function setLoadingPlaceholders() {
        document.getElementById('detail-client-name').textContent = 'Loading...';
        document.getElementById('detail-client-id').textContent = 'Client ID: ...';
        document.getElementById('detail-client-status').innerHTML = '';
        document.getElementById('detail-contact-email').textContent = '...';
        document.getElementById('detail-contact-phone').textContent = '...';
        document.getElementById('detail-contact-address').textContent = '...';
        document.getElementById('detail-history-table-body').innerHTML = `
            <tr>
                <td class="p-4 text-center text-secondary" colspan="4">Loading history...</td>
            </tr>
        `;
    }

    async function fetchClientDetails(clientId) {
        try {
            // Use the client ID (which is the user_id)
            const res = await fetch(`clients.php?action=get_client_details&client_id=${clientId}`);
            if (!res.ok) {
                const errorData = await res.json();
                throw new Error(errorData.error || 'Failed to fetch client details');
            }
            const data = await res.json();
            populateClientDetails(data);
        } catch (error) {
            console.error('Error fetching client details:', error);
            // Show error state
            document.getElementById('detail-client-name').textContent = 'Error Loading Client';
            document.getElementById('detail-client-id').textContent = 'Error';
            document.getElementById('detail-history-table-body').innerHTML = `
                <tr>
                    <td class="p-4 text-center text-danger" colspan="4">Could not load client history. ${error.message}</td>
                </tr>
            `;
        }
    }

    function populateClientDetails(data) {
        // --- Status Badge Logic ---
        let statusColorClass = 'bg-green-500/20 text-green-400'; // Default to success
        if (data.statusColor === 'warning') {
            statusColorClass = 'bg-yellow-500/20 text-yellow-400';
        } else if (data.statusColor === 'danger') {
            statusColorClass = 'bg-red-500/20 text-red-400';
        }
        
        // --- Populate Profile Card ---
        document.getElementById('detail-client-name').textContent = data.name;
        document.getElementById('detail-client-id').textContent = `Client ID: ${data.id}`; // Already formatted as C-1025
        document.getElementById('detail-client-status').innerHTML = `
            <span class="mt-4 inline-block text-xs font-medium px-3 py-1 ${statusColorClass} rounded-full">${data.status}</span>
        `;
        
        // --- Populate Contact Card ---
        document.getElementById('detail-contact-email').textContent = data.email;
        document.getElementById('detail-contact-phone').textContent = data.phone;
        document.getElementById('detail-contact-address').textContent = data.address;
        
        // --- Populate History Table ---
        const historyTableBody = document.getElementById('detail-history-table-body');
        historyTableBody.innerHTML = ''; // Clear loading
        
        if (data.history && data.history.length > 0) {
            data.history.forEach(item => {
                let typeColorClass = 'bg-blue-500/20 text-blue-400'; // Default Booking
                if (item.typeColor === 'green') {
                    typeColorClass = 'bg-green-500/20 text-green-400'; // Payment
                } else if (item.typeColor === 'red') {
                    typeColorClass = 'bg-red-500/20 text-red-400'; // Canceled
                } else if (item.typeColor === 'yellow') {
                    // This color is currently not used but kept for future proofing
                    typeColorClass = 'bg-yellow-500/20 text-yellow-400';
                }
                
                historyTableBody.innerHTML += `
                    <tr class="border-b border-border-color/20 last:border-b-0 hover:bg-bg-light transition duration-100">
                        <td class="p-3 text-secondary whitespace-nowrap">${item.date}</td>
                        <td class="p-3">
                            <span class="px-2 py-1 text-xs rounded-full ${typeColorClass}">${item.type}</span>
                        </td>
                        <td class="p-3 text-text-main">${item.desc}</td>
                        <td class="p-3 text-right ${item.amountColor} font-semibold">${item.amount}</td>
                    </tr>
                `;
            });
        } else {
            historyTableBody.innerHTML = `
                <tr>
                    <td class="p-4 text-center text-secondary" colspan="4">No account history found.</td>
                </tr>
            `;
        }
    }

    // --- Global Expose & Initial Load ---
    window.loadDashboardProfileData = loadDashboardProfileData;
    window.toggleProfileDropdown = toggleProfileDropdown;
    window.closeProfileDropdown = closeProfileDropdown;
    window.toggleNotificationDropdown = toggleNotificationDropdown;
    window.closeNotificationDropdown = closeNotificationDropdown;
    window.openSettingsModal = openSettingsModal;
    window.closeSettingsModal = closeSettingsModal;
    window.markAllAsRead = markAllAsRead; // Expose new function
    
    // Set active link on load
    window.onload = setActiveLink;

    // Load header data on DOM ready
    document.addEventListener('DOMContentLoaded', function() {
        fetchNotifications();
        loadDashboardProfileData();
        
        // --- NEW: Add click listener for client table rows ---
        const clientTableBody = document.getElementById('client-list-tbody');
        if (clientTableBody) {
            clientTableBody.addEventListener('click', function(e) {
                // Find the closest parent 'tr' with the 'client-row' class
                const row = e.target.closest('tr.client-row');
                if (row) {
                    const clientId = row.dataset.clientId;
                    if (clientId) {
                        showClientDetails(clientId);
                    }
                }
            });
        }
        
        // --- NEW: Add click listener for the "Back" button ---
        const backBtn = document.getElementById('back-to-list-btn');
        if (backBtn) {
            backBtn.addEventListener('click', showClientList);
        }
        
        // --- NEW: Real-time search for Client List ---
        const searchInput = document.getElementById('client-search-input');
        // const clientTableBody = document.getElementById('client-list-tbody'); // Already defined
        const clientRows = clientTableBody.querySelectorAll('tr.client-row');
        const noResultsRow = document.getElementById('client-search-no-results');
        const emptyListRow = document.getElementById('client-list-empty'); // The row from PHP

        if (searchInput && clientTableBody && noResultsRow) { // Check noResultsRow exists
            searchInput.addEventListener('input', function() {
                const searchTerm = this.value.toLowerCase().trim();
                let visibleRows = 0;

                // Hide the default "empty list" message if it exists
                if (emptyListRow) {
                    emptyListRow.classList.add('hidden');
                }

                clientRows.forEach(row => {
                    // Get text content from relevant cells
                    const clientId = row.cells[0].textContent.toLowerCase();
                    const clientName = row.cells[1].textContent.toLowerCase();
                    const clientEmail = row.cells[2].textContent.toLowerCase();

                    // Check if any cell contains the search term
                    const isVisible = clientId.includes(searchTerm) || 
                                      clientName.includes(searchTerm) || 
                                      clientEmail.includes(searchTerm);
                    
                    row.classList.toggle('hidden', !isVisible);
                    
                    if (isVisible) {
                        visibleRows++;
                    }
                });

                // Show/hide the "no results" row
                noResultsRow.classList.toggle('hidden', visibleRows > 0);
                
                // If search is empty, show all rows and hide "no results"
                if (searchTerm === "") {
                    clientRows.forEach(row => row.classList.remove('hidden'));
                    noResultsRow.classList.add('hidden');
                    // If the original list was empty, show that message again
                    if (emptyListRow && clientRows.length === 0) {
                         emptyListRow.classList.remove('hidden');
                    }
                }
            });
        }
    });
</script>
<style>
    /* Copied from dashboard.php */
    .dashboard-container { height: 100vh; overflow-y: auto; }
    .data-card { padding: 1.5rem; }
    .data-card-title { font-family: 'Orbitron', sans-serif; font-size: 0.875rem; }
    .data-card-value { font-family: 'Orbitron', sans-serif; font-size: 2.25rem; font-weight: 700; margin-top: 0.25rem; }
    .table-container { max-height: 400px; overflow-y: auto; }

    /* Helper to fade views in/out (optional) */
    /*
    .view-panel {
        transition: opacity 0.3s ease-in-out;
    }
    .view-panel.hidden {
        opacity: 0;
        pointer-events: none;
        position: absolute;
    }
    */
</style>
</head>
<!-- Body classes updated to use theme names -->
<body class="bg-bg-main font-body text-text-main antialiased dashboard-container">

<div class="flex">
    <!-- Sidebar (Copied from dashboard.php) -->
    <aside class="w-64 fixed top-0 left-0 h-full bg-bg-card border-r border-border-color p-4 flex flex-col z-30">
        <div class="text-2xl font-display text-primary mb-8 border-b border-border-color pb-4">Staff Portal</div>
        <nav class="space-y-2 flex-grow">
            <!-- Dashboard Link -->
            <a href="dashboard.php" class="flex items-center sidebar-link p-3">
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
                    <!-- This link will be set to 'active' by setActiveLink() -->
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
    
    <!-- Main Content Area (wrapper from dashboard.php) -->
    <div class="flex-1 ml-64 p-8">
        <!-- Header (Copied from dashboard.php) -->
        <header class="flex justify-between items-center pb-6 border-b border-border-color/50 mb-8">
            <div>
                <!-- Changed title -->
                <h1 class="text-3xl font-display text-primary">Client Management</h1>
                <span class="text-lg text-secondary font-body">Manage all client accounts and history.</span>
            </div>
            <!-- Notification and Profile buttons (copied directly) -->
            <div class="flex items-center space-x-4">
                <div class="relative">
                    <button id="notification-icon-button" onclick="toggleNotificationDropdown(event)" class="relative p-2 rounded-full bg-bg-light hover:bg-bg-light/75 transition duration-150 text-text-main hover:text-primary">
                        <span class="material-icons">notifications</span>
                        <span id="notification-count" class="absolute top-0 right-0 inline-flex items-center justify-center w-5 h-5 text-xs font-bold leading-none text-gray-900 transform translate-x-1/2 -translate-y-1/2 bg-primary rounded-full ring-2 ring-bg-main">...</span>
                    </button>
                    <div id="notification-dropdown" class="absolute right-0 mt-2 w-72 bg-bg-main border border-border-color rounded-lg shadow-xl py-2 z-50 transform origin-top-right transition-all duration-200 opacity-0 scale-95 pointer-events-none">
                        <div class="px-4 py-2 text-sm font-semibold text-primary border-b border-border-color/50">Notifications (...)</div>
                        <div id="notification-list-container">
                            <div class="px-4 py-3 text-sm text-secondary">Loading...</div>
                        </div>
                        <!-- NEW: Mark All As Read Button -->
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
                             onerror="this.onerror=null; this.src='https.placehold.co/32x32/0a192f/00e5ff?text=S';" 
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

        <!-- Main content: Contains BOTH list and detail views -->
        <main>
            <!-- ======================= -->
            <!-- === CLIENT LIST VIEW === -->
            <!-- ======================= -->
            <div id="client-list-view" class="view-panel">
                <!-- Stats cards (Re-styled with .card and .data-card) -->
                <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-6 mb-8">
                    <!-- Card 1 -->
                    <div class="card data-card">
                        <p class="data-card-title">Total Clients</p>
                        <!-- Data is now from PHP -->
                        <p class="data-card-value text-primary"><?= htmlspecialchars($total_clients) ?></p>
                        <div class="flex items-center text-sm mt-2 text-secondary">
                             <span class="material-icons text-base mr-1">groups</span>
                            Your assigned clients
                        </div>
                    </div>
                    <!-- Card 2 -->
                    <div class="card data-card">
                        <p class="data-card-title">New Clients (Month)</p>
                        <!-- Data is now from PHP -->
                        <p class="data-card-value text-primary"><?= htmlspecialchars($new_clients) ?></p>
                        <div class="flex items-center text-sm mt-2 text-secondary">
                            <span class="material-icons text-base mr-1">person_add</span>
                            This month
                        </div>
                    </div>
                    <!-- Card 3 -->
                    <div class="card data-card">
                        <p class="data-card-title">Active Clients</p>
                        <!-- Data is now from PHP -->
                        <p class="data-card-value text-primary"><?= htmlspecialchars($active_clients) ?></p>
                        <div class="flex items-center text-sm mt-2 text-success">
                            <span class="material-icons text-base mr-1">verified_user</span>
                            Active in last 6 months
                        </div>
                    </div>
                </div>

                <!-- Client List Table (Re-styled with .card and .table-header) -->
                <div class="card">
                    <div class="p-6 flex justify-between items-center border-b border-border-color/50">
                        <h3 class="text-xl font-display text-text-main">Client List</h3>
                        <div class="flex items-center space-x-4">
                            <div class="relative">
                                <!-- Re-styled search input - ADDED ID -->
                                <span class="material-icons absolute left-3 top-1/2 -translate-y-1/2 text-secondary text-lg">search</span>
                                <input id="client-search-input" class="w-64 bg-bg-main border border-border-color rounded-md py-2 pl-10 pr-4 text-sm text-text-main focus:ring-primary focus:border-primary" placeholder="Search clients..." type="text"/>
                            </div>
                            <!-- Re-styled button with .primary-button -->
                            <button class="primary-button flex items-center" style="padding: 0.5rem 1rem; font-size: 0.875rem;">
                                <span class="material-icons mr-2 text-base">add</span>
                                New Client
                            </button>
                        </div>
                    </div>
                    
                    <div class="overflow-x-auto">
                        <table class="w-full text-left text-sm">
                            <thead>
                                <tr>
                                    <!-- Applied .table-header class -->
                                    <th class="table-header">Client ID</th>
                                    <th class="table-header">Name</th>
                                    <th class="table-header">Email</th>
                                    <th class="table-header">Status</th>
                                </tr>
                            </thead>
                            <!-- Applied dashboard table row/cell styles -->
                            <!-- NEW: Table body is now generated by PHP -->
                            <tbody id="client-list-tbody">
                                <?php if (empty($clients_list)): ?>
                                    <tr id="client-list-empty">
                                        <td class="p-4 text-center text-secondary" colspan="4">
                                            <?php if (!$staff_id): ?>
                                                Error: Not logged in.
                                            <?php else: ?>
                                                No clients found for this account.
                                            <?php endif; ?>
                                        </td>
                                    </tr>
                                <?php else: ?>
                                    <?php foreach ($clients_list as $client): ?>
                                        <?php
                                            $status_text = 'Inactive';
                                            $status_color = 'bg-red-500/20 text-red-400';
                                            if ($client['last_status'] === 'paid') {
                                                $status_text = 'Active';
                                                $status_color = 'bg-green-500/20 text-green-400';
                                            } elseif ($client['last_status'] === 'pending') {
                                                $status_text = 'Pending';
                                                $status_color = 'bg-yellow-500/20 text-yellow-400';
                                            }
                                        ?>
                                        <!-- The data-client-id is the user's ID (number) -->
                                        <tr class="client-row border-b border-border-color/20 last:border-b-0 hover:bg-bg-light transition duration-100 cursor-pointer" data-client-id="<?= htmlspecialchars($client['id']) ?>">
                                            <td class="p-4 text-secondary">C-<?= htmlspecialchars($client['id']) ?></td>
                                            <td class="p-4 text-text-main font-semibold"><?= htmlspecialchars($client['fullname']) ?></td>
                                            <td class="p-4 text-secondary"><?= htmlspecialchars($client['email']) ?></td>
                                            <td class="p-4">
                                                <span class="px-2 py-1 text-xs rounded-full <?= $status_color ?>"><?= $status_text ?></span>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                                <!-- This row is shown by JS when search has no results -->
                                <tr id="client-search-no-results" class="hidden border-b border-border-color/20 last:border-b-0">
                                    <td class="p-4 text-center text-secondary" colspan="4">
                                        No clients match your search.
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>

            <!-- ========================= -->
            <!-- === CLIENT DETAIL VIEW === -->
            <!-- ========================= -->
            <!-- This content is from your new HTML, but re-styled with .card, .table-header, etc. -->
            <div id="client-detail-view" class="view-panel hidden">
                <!-- Back Button -->
                <div class="flex items-center mb-6">
                    <a href="#" id="back-to-list-btn" class="flex items-center text-primary hover:underline font-semibold">
                        <span class="material-icons mr-1">arrow_back</span>
                        Back to Client List
                    </a>
                </div>
                
                <div class="grid grid-cols-1 lg:grid-cols-3 gap-8">
                    <!-- Left Column -->
                    <div class="lg:col-span-1 space-y-8">
                        <!-- Profile Card -->
                        <div class="card p-6">
                            <div class="text-left">
                                <h3 id="detail-client-name" class="text-2xl font-bold text-text-main font-display">...</h3>
                                <p id="detail-client-id" class="text-primary mt-1 font-semibold">Client ID: ...</p>
                                <div id="detail-client-status">
                                    <!-- Status badge goes here -->
                                </div>
                            </div>
                        </div>
                        
                        <!-- Contact Info Card -->
                        <!-- FIX: Corrected the 'class_left' typo to 'class' -->
                        <div class="card p-6">
                            <h4 class="text-xl font-semibold text-text-main font-display mb-4">Contact Information</h4>
                            <div class="space-y-4 text-sm">
                                <div class="flex items-start">
                                    <span class="material-icons text-primary mt-1 mr-3">email</span>
                                    <div>
                                        <p class="text-secondary">Email</p>
                                        <p id="detail-contact-email" class="text-text-main font-semibold">...</p>
                                    </div>
                                </div>
                                <div class="flex items-start">
                                    <span class="material-icons text-primary mt-1 mr-3">phone</span>
                                    <div>
                                        <p class="text-secondary">Phone</p>
                                        <p id="detail-contact-phone" class="text-text-main font-semibold">...</p>
                                    </div>
                                </div>
                                <div class="flex items-start">
                                    <span class="material-icons text-primary mt-1 mr-3">home</span>
                                    <div>
                                        <p class="text-secondary">Address</p>
                                        <p id="detail-contact-address" class="text-text-main font-semibold">...</p>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                    
                    <!-- Right Column -->
                    <div class="lg:col-span-2">
                        <!-- Account History Card -->
                        <div class="card">
                            <div class="p-6 flex justify-between items-center border-b border-border-color/50">
                                <h4 class="text-xl font-semibold text-text-main font-display">Account History</h4>
                                <!-- FIX: Removed the div containing the buttons -->
                            </div>
                            <div class="overflow-x-auto">
                                <table class="w-full text-left text-sm">
                                    <thead>
                                        <tr>
                                            <th class="table-header p-3">Date</th>
                                            <th class="table-header p-3">Type</th>
                                            <th class="table-header p-3">Description</th>
                                            <th class="table-header p-3 text-right">Amount</th>
                                        </tr>
                                    </thead>
                                    <tbody id="detail-history-table-body" class="divide-y divide-border-color/20">
                                        <!-- History rows inserted by JS -->
                                        <tr>
                                            <td class="p-4 text-center text-secondary" colspan="4">Loading history...</td>
                                        </tr>
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </main>
    </div>
</div>

<!-- Include the global settings modal (Copied from dashboard.php) -->
<?php include '../settings.php'; ?>

</body>
</html>