<?php
// Note: history.php
// This file is now fully consistent with clients.php aesthetics, including the two-panel layout,
// CSS/Tailwind configuration, and all interactive elements (sidebar, notifications, profile dropdown/modal).

// Start session
session_start();

// Include the database configuration
require_once __DIR__ . '/../../config.php'; 

// --- STAFF UTILITIES ---
// Assumes staff-utils.php is in the same directory
// This file provides get_logged_in_user(), json_response(), and handle_notification_actions()
require_once __DIR__ . '/staff-utils.php'; 

// ===================================
// ==== STAFF ID CHECK & DEFINITION ====
// ===================================
// Get the logged-in staff user details for use in the script
$staff_user = get_logged_in_user($pdo);

// --- GLOBAL ACTION ROUTER ---
// First, check for global actions handled by staff-utils (e.g., notifications)
// handle_notification_actions($pdo) will call json_response and exit if it handles the action.
if (isset($_GET['action'])) {
    handle_notification_actions($pdo);
    // If the action wasn't a notification, it continues here.
}


// --- PAGE-SPECIFIC API ROUTER ---
if (isset($_GET['action'])) {
    $action = $_GET['action'];

    try {
        switch ($action) {
            // --- ACTION: GET STAFF PROFILE (ADDED) ---
            case 'get_profile':
                if (!$staff_user) {
                    http_response_code(401);
                    json_response(['error' => 'Not authenticated']);
                }
                $user_data = $staff_user;
                unset($user_data['password']); // Never send password hash
        
                // JSON decode the preferences field for the client-side
                if (isset($user_data['preferences']) && is_string($user_data['preferences'])) {
                    $user_data['preferences'] = json_decode($user_data['preferences'], true);
                    if (json_last_error() !== JSON_ERROR_NONE) {
                        $user_data['preferences'] = []; 
                    }
                } else if (!isset($user_data['preferences'])) {
                     $user_data['preferences'] = [];
                }
        
                json_response($user_data);
                break;
            
            default:
                // Unknown action, continue to render the page
                break;
        }
    } catch (PDOException $e) {
        http_response_code(500);
        json_response(['error' => 'Database error: ' . $e->getMessage()]);
    } catch (Exception $e) {
        http_response_code(500);
        json_response(['error' => 'Server error: ' . $e->getMessage()]);
    }
}


// --- PHP Backend Logic for Order History and Grouping ---

$orders_history = [];
$clients_data = [];
$default_client = null;
$error_message = '';

// --- Date Filter Logic ---
$filter_period = $_GET['filter_period'] ?? 'all'; // Default to 'all'
$filter_date_sql = "";
$date_filter_label = "All Time";

if ($filter_period !== 'all' && is_numeric($filter_period)) {
    $months = (int)$filter_period;
    // Calculate the date X months ago from today
    $cutoff_date = date('Y-m-d H:i:s', strtotime("-$months months"));
    // Filter orders created *after* this cutoff date
    $filter_date_sql = "WHERE o.created_at >= :cutoff_date";
    
    $date_filter_label = "Last $months Month" . ($months > 1 ? "s" : "");
} else {
    $filter_period = 'all'; // Sanitize in case of invalid value
    $date_filter_label = "All Time";
}
// --- End Date Filter Logic ---


try {
    // Check if the PDO connection exists (from config.php)
    if (!isset($pdo)) {
        throw new Exception("Database connection object (\$pdo) is not available. Check config.php.");
    }

    // SQL query to fetch all relevant order and user data
    // UPDATED SQL: Added LEFT JOINs for services and tyres
    $sql = "
        SELECT 
            o.id AS order_id, 
            u.id AS user_id,
            u.fullname, 
            u.email,
            o.created_at, 
            o.appointment_date, 
            o.status,
            o.amount,
            o.is_tyre,
            o.quantity,
            o.item_id,
            o.vehicle_type,
            o.car_model,
            o.plate_number,
            o.service,
            s.title AS service_title,
            t.title AS tyre_title
        FROM 
            orders o
        JOIN 
            users u ON o.user_id = u.id
        LEFT JOIN
            services s ON o.item_id = s.id AND o.is_tyre = 0
        LEFT JOIN
            tyres t ON o.item_id = t.id AND o.is_tyre = 1
        $filter_date_sql
        ORDER BY 
            u.fullname ASC, o.created_at DESC
        LIMIT 200
    ";
    
    $stmt = $pdo->prepare($sql);
    
    // Bind the cutoff date if filtering
    if ($filter_period !== 'all' && isset($cutoff_date)) {
        $stmt->bindParam(':cutoff_date', $cutoff_date);
    }
    
    $stmt->execute();
    $orders_history = $stmt->fetchAll(PDO::FETCH_ASSOC); // ensure associative

    // Group orders by customer and calculate totals
    foreach ($orders_history as $order) {
        $user_key = $order['user_id'];
        $model = $order['car_model'] ?? '';
        $plate = $order['plate_number'] ?? '';
        $clientCarInfo = trim($model . ($plate ? " - $plate" : ""));

        if (!isset($clients_data[$user_key])) {
            // Initialize client data
            $clients_data[$user_key] = [
                'id' => $order['user_id'],
                'fullname' => $order['fullname'],
                'email' => $order['email'],
                'latest_order' => $order['created_at'],
                'car_info' => $clientCarInfo ?: 'N/A',
                'total_billed' => 0.0,
                'total_paid' => 0.0,
                'orders' => [] // Store all raw orders for this client
            ];
        }

        // Clean the status string
        $order_status = strtolower(trim($order['status'] ?? ''));

        // FIX 1: Only add to Bill if the order is NOT cancelled/refunded/failed
        if (!in_array($order_status, ['cancelled', 'refunded', 'failed', 'declined'])) {
            $clients_data[$user_key]['total_billed'] += (float)$order['amount'];
            
            // FIX 2: Check for 'completed' (with d) and other variations
            if (in_array($order_status, ['complete', 'completed', 'paid', 'done'])) {
                $clients_data[$user_key]['total_paid'] += (float)$order['amount'];
            }
        }

        // Store the order regardless of status so it shows in the history list
        $clients_data[$user_key]['orders'][] = $order;
    }

    // Set the default client for the right panel
    if (!empty($clients_data)) {
        $default_client = reset($clients_data);
        $default_client['total_outstanding'] = (float)$default_client['total_billed'] - (float)$default_client['total_paid'];
    }

} catch (\PDOException $e) {
    $error_message = "Database Query Error: " . $e->getMessage();
} catch (Exception $e) {
    $error_message = "Application Error: " . $e->getMessage();
}

/**
 * Helper function to determine the color class for the order status
 * Uses the new Tailwind colors: success, warning, danger
 */
function get_status_color($status) {
    switch (strtolower($status)) {
        case 'paid':
        case 'complete':
        case 'completed': // Added
        case 'done':      // Added
            return 'bg-success/10 text-success';
        case 'pending':
        case 'on process':
            return 'bg-warning/10 text-warning';
        case 'cancelled':
        case 'refunded':
        case 'failed':    // Added
        case 'declined':  // Added
            return 'bg-danger/10 text-danger';
        default:
            return 'bg-secondary/10 text-secondary';
    }
}

/**
 * Helper function to map item ID to a generic description
 * UPDATED: Now checks for service text, then titles, then falls back.
 */
function get_item_description($order) {
    $quantity_text = ($order['quantity'] ?? 1) > 1 ? " x{$order['quantity']}" : "";
    
    // 1. Check for custom service text first
    if (!empty($order['service'])) {
        return htmlspecialchars($order['service']) . $quantity_text;
    }
    
    // 2. Check for tyre title (from JOIN)
    if (!empty($order['is_tyre']) && !empty($order['tyre_title'])) {
        return htmlspecialchars($order['tyre_title']) . $quantity_text;
    } 
    
    // 3. Check for service title (from JOIN)
    elseif (empty($order['is_tyre']) && !empty($order['service_title'])) {
        return htmlspecialchars($order['service_title']) . $quantity_text;
    }
    
    // 4. Fallback if title is missing
    $type = !empty($order['is_tyre']) ? 'Tyre' : 'Service';
    $itemId = $order['item_id'] ?? 'null';
    return "{$type} ID: {$itemId}{$quantity_text}";
}

?>
<!DOCTYPE html>
<html lang="en" class="dark">
<head>
<meta charset="utf-8"/>
<meta content="width=device-width, initial-scale=1.0" name="viewport"/>
<title>Customer History - Staff Portal</title>
<!-- Global CSS link is for non-Tailwind styles (copied from clients.php) -->
<link href="../../assets/css/global.css" rel="stylesheet"/>
<!-- Orbitron font (copied from clients.php) -->
<link href="https://fonts.googleapis.com/css2?family=Orbitron:wght@400;500;700&display=swap" rel="stylesheet"/>
<!-- Material Icons (copied from clients.php) -->
<link href="https://fonts.googleapis.com/icon?family=Material+Icons" rel="stylesheet"/>
<script src="https://cdn.tailwindcss.com?plugins=forms,typography"></script>
<script>
    // --- EXACT Tailwind config copied from clients.php ---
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
        // Apply custom utility classes
        plugins: [
            function({ addComponents, theme }) {
                addComponents({
                    '.card': {
                        backgroundColor: theme('backgroundColor.bg-card'),
                        borderRadius: theme('borderRadius.xl'),
                        boxShadow: '0 4px 6px -1px rgba(0, 0, 0, 0.1), 0 2px 4px -2px rgba(0, 0, 0, 0.1), 0 0 15px rgba(0, 229, 255, 0.1)',
                        border: `1px solid ${theme('borderColor.border-color')}`,
                        transition: 'all 0.3s ease-in-out',
                        // Removed glowing hover effect from base card
                    },
                    '.history-card:hover': {
                        boxShadow: theme('boxShadow.glow-primary-hover'), // Added hover effect back here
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
    // --- END EXACT Tailwind config copied from clients.php ---
    
    // --- JS Data Storage (JSON encoded from PHP) ---
    // The ALL_CLIENTS_DATA object uses user_id as keys for quick lookup.
    const ALL_CLIENTS_DATA = <?php echo json_encode($clients_data); ?>; 

    // --- Dynamic Content Update Function ---
    /**
     * Updates the right panel (Order History details) based on the selected customer.
     * @param {string} userId The unique ID of the customer.
     * @param {HTMLElement} clickedRow The <tr> element that was clicked.
     */
    function showClientDetails(userId, clickedRow) {
        const client = ALL_CLIENTS_DATA[userId];
        if (!client) {
             console.error('Client data not found for ID:', userId);
             return;
        }

        // 1. Update Left Panel (Active Row Highlight)
        document.querySelectorAll('.client-row').forEach(row => {
            row.classList.remove('selected-client');
        });
        if (clickedRow) {
            clickedRow.classList.add('selected-client');
        }

        // 2. Calculate and format summary data
        const totalBilled = parseFloat(client.total_billed);
        const totalPaid = parseFloat(client.total_paid);
        const totalOutstanding = (totalBilled - totalPaid);
        const formattedOutstanding = totalOutstanding.toLocaleString('en-US', {minimumFractionDigits: 2, maximumFractionDigits: 2});
        
        // 3. Update Right Panel Content
        document.getElementById('right-panel-title').innerText = client.fullname + ' - Order History';
        
        // Update Summary Cards
        document.getElementById('billed-amount').innerText = '₱' + totalBilled.toLocaleString('en-US', {minimumFractionDigits: 2});
        document.getElementById('paid-amount').innerText = '₱' + totalPaid.toLocaleString('en-US', {minimumFractionDigits: 2});
        document.getElementById('outstanding-amount').innerText = '₱' + formattedOutstanding;

        // Update Outstanding Card Color and Text
        const outstandingCard = document.getElementById('outstanding-card');
        const outstandingText = document.getElementById('outstanding-status');
        
        // Reset classes
        outstandingCard.classList.remove('border-warning/50', 'border-success/50');
        outstandingText.classList.remove('text-warning', 'text-success');
        document.getElementById('outstanding-amount').classList.remove('text-warning', 'text-success');

        if (totalOutstanding > 0.01) {
            outstandingCard.classList.add('border-warning/50');
            outstandingText.classList.add('text-warning');
            outstandingText.innerText = 'Payment Due'; // Ensure status text is updated dynamically
            document.getElementById('outstanding-amount').classList.add('text-warning');
        } else {
            outstandingCard.classList.add('border-success/50');
            outstandingText.classList.add('text-success');
            outstandingText.innerText = 'Paid Up'; // Ensure status text is updated dynamically
            document.getElementById('outstanding-amount').classList.add('text-success');
        }


        // 4. Update Transaction History Table
        const transactionBody = document.getElementById('transaction-history-body');
        transactionBody.innerHTML = ''; // Clear existing rows
        
        const orders = client.orders.slice(0, 10); // Limit to top 10

        if (orders.length === 0) {
            transactionBody.innerHTML = `<tr><td colspan="4" class="py-4 text-center text-secondary">No recent transactions for this customer.</td></tr>`;
            return;
        }

        orders.forEach(order => {
            const statusLower = (order.status || '').toLowerCase();
            let statusClass = 'bg-secondary/10 text-secondary';
            let amountClass = 'text-text-main';

            // JS equivalent of PHP's get_status_color() and amount color logic
            if (['paid', 'complete', 'completed', 'done'].includes(statusLower)) {
                statusClass = 'bg-success/10 text-success';
                amountClass = 'text-success';
            } else if (['pending', 'on process'].includes(statusLower)) {
                statusClass = 'bg-warning/10 text-warning';
            } else if (['cancelled', 'refunded', 'failed', 'declined'].includes(statusLower)) {
                statusClass = 'bg-danger/10 text-danger';
            }

            // === UPDATED JAVASCRIPT DESCRIPTION LOGIC ===
            const quantityText = order.quantity > 1 ? ` x${order.quantity}` : "";
            let description = '';
            
            // 1. Check for custom service text
            if (order.service) {
                description = order.service + quantityText;
            } 
            // 2. Check for tyre title (from JOIN)
            else if (order.is_tyre == 1 && order.tyre_title) {
                description = order.tyre_title + quantityText;
            } 
            // 3. Check for service title (from JOIN)
            else if (order.is_tyre != 1 && order.service_title) {
                description = order.service_title + quantityText;
            } 
            // 4. Fallback
            else {
                // Fallback
                const type = order.is_tyre ? 'Tyre' : 'Service';
                const itemId = order.item_id || 'null';
                description = `${type} ID: ${itemId}${quantityText}`;
            }
            // === END UPDATED JAVASCRIPT ===

            const date = new Date(order.created_at).toISOString().split('T')[0];
            const amount = parseFloat(order.amount).toLocaleString('en-US', {minimumFractionDigits: 2});
            const statusText = order.status ? order.status.charAt(0).toUpperCase() + order.status.slice(1) : 'Unknown';
            
            const row = `
                <tr class="hover:bg-bg-light/50 transition-colors">
                    <td class="py-3 px-3 text-sm text-secondary">${date}</td>
                    <td class="py-3 px-3 text-sm text-text-main">${description}</td>
                    <td class="py-3 px-3 text-sm">
                        <span class="inline-flex items-center rounded-full px-2 py-0.5 text-xs font-medium ${statusClass}">${statusText}</span>
                    </td>
                    <td class="py-3 px-3 text-sm ${amountClass} font-semibold text-right">
                        ₱${amount}
                    </td>
                </tr>
            `;
            transactionBody.insertAdjacentHTML('beforeend', row);
        });
    }

    // --- Search Filter Functionality ---
    /**
     * Filters the client list table based on the input text.
     */
    function filterClientList() {
        // Get the search input value and convert it to lower case for case-insensitive search
        const input = document.getElementById('client-search-input');
        if (!input) return;

        const filter = input.value.toLowerCase();
        // Get all rows in the client list table body
        const tableBody = document.getElementById('client-list-body');
        if (!tableBody) return;

        const rows = tableBody.getElementsByTagName('tr');

        // Iterate through all table rows, and hide those that don't match the search query
        for (let i = 0; i < rows.length; i++) {
            const row = rows[i];
            // Check if the row contains a client's data (it might be an error row or a no-data row)
            const clientInfoCell = row.querySelector('.client-searchable-data');
            
            if (clientInfoCell) {
                // Get the text content of the searchable data container and convert to lower case
                const rowText = clientInfoCell.textContent || clientInfoCell.innerText;
                
                if (rowText.toLowerCase().includes(filter)) {
                    // Match found: show the row
                    row.style.display = "";
                } else {
                    // No match: hide the row
                    row.style.display = "none";
                }
            } else {
                // Special case for non-client rows (like error messages or 'no data' message)
                // Hide them only if we are actively searching
                row.style.display = filter.length > 0 ? "none" : ""; 
            }
        }
    }


    // --- Dropdown/Sidebar Logic (Copied/Adapted) ---
    function closeProfileDropdown() {
        const dropdown = document.getElementById('profile-dropdown');
        const arrow = document.getElementById('profile-arrow');
        if (dropdown && dropdown.classList.contains('opacity-100')) {
            dropdown.classList.remove('opacity-100', 'scale-100', 'pointer-events-auto');
            dropdown.classList.add('opacity-0', 'scale-95', 'pointer-events-none');
            if (arrow) arrow.classList.remove('rotate-180');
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
            if (typeof closeNotificationDropdown === 'function') {
                 closeNotificationDropdown(); 
            }
            dropdown.classList.remove('opacity-0', 'scale-95', 'pointer-events-none');
            dropdown.classList.add('opacity-100', 'scale-100', 'pointer-events-auto');
            if (arrow) arrow.classList.add('rotate-180');
        }
    }
    
    // --- ADDED notification.js functions ---
    // (These are in notification.js, but added here for completeness of dropdown logic)
    function closeNotificationDropdown() {
        const dropdown = document.getElementById('notification-dropdown');
        if (dropdown && dropdown.classList.contains('opacity-100')) {
            dropdown.classList.remove('opacity-100', 'scale-100', 'pointer-events-auto');
            dropdown.classList.add('opacity-0', 'scale-95', 'pointer-events-none');
        }
    }

    // --- GLOBAL NOTIFICATION FUNCTIONS ---
    // NEW: Function to mark all notifications as read (Copied from bookings.php)
    async function markAllAsRead() {
        const button = document.getElementById('mark-all-read-button');
        const originalText = button.textContent;
        button.disabled = true;
        button.textContent = 'Marking...';
        
        try {
            const res = await fetch('history.php?action=mark_all_read', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({})
            });

            if (res.ok) {
                // Refresh the notification list and count immediately
                // We rely on fetchNotifications to be available in the global scope
                if (typeof fetchNotifications === 'function') {
                    await fetchNotifications();
                }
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

    // NEW: Function to fetch and render notifications (Adapted from clients.php/bookings.php)
    async function fetchNotifications() {
        try {
            const res = await fetch('history.php?action=notifications'); 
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
            countBadge.classList.toggle('hidden', unreadCount === 0);
            headerText.textContent = `Notifications (${unreadCount} Unread)`;
            if(markAllButton) markAllButton.classList.toggle('hidden', unreadCount === 0);

            listContainer.innerHTML = ''; 
            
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
                    
                    fetch('history.php?action=mark_read', {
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


    function toggleNotificationDropdown(event) {
        event.stopPropagation();
        const dropdown = document.getElementById('notification-dropdown');
        const isVisible = dropdown.classList.contains('opacity-100');

        if (isVisible) {
            closeNotificationDropdown();
        } else {
            closeProfileDropdown(); 
            // Note: fetchNotifications() is now defined above
            fetchNotifications(); 
            dropdown.classList.remove('opacity-0', 'scale-95', 'pointer-events-none');
            dropdown.classList.add('opacity-100', 'scale-100', 'pointer-events-auto');
        }
    }
    // --- END added functions ---


    function openSettingsModal(event) {
        event.preventDefault();
        const modal = document.getElementById('settingsModal');
        if (modal) {
             modal.classList.remove('hidden', 'opacity-0');
             modal.classList.add('flex');
             setTimeout(() => modal.classList.remove('opacity-0'), 10);
        }
    }

    function closeSettingsModal(event, isBackdrop = false) {
        if (isBackdrop && event.target.id !== 'settingsModal') return;
        
        const modal = document.getElementById('settingsModal');
        if (modal) {
            modal.classList.add('opacity-0');
            setTimeout(() => modal.classList.add('hidden'), 300);
        }
    }
    
    // --- Sidebar Collapse Logic (Copied/Adapted) ---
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
            if (href === currentPath) {
                link.classList.add('active');
            } else {
                link.classList.remove('active');
            }
        });
        
        if (clientSubMenu && clientParentLink && clientToggleIcon) {
            if (isActiveClientGroup) {
                clientSubMenu.classList.remove('hidden');
                clientToggleIcon.textContent = 'keyboard_arrow_down';
                // Highlight the parent link for the expanded state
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

        subMenu.classList.toggle('hidden');
        
        clientLink.classList.toggle('bg-bg-light');
        clientLink.classList.toggle('rounded-lg');

        if (subMenu.classList.contains('hidden')) {
            toggleIcon.textContent = 'keyboard_arrow_right';
        } else {
            toggleIcon.textContent = 'keyboard_arrow_down';
        }
    }
    
    // --- Date Filter Change Handler ---
    function handleFilterChange() {
        const filterValue = document.getElementById('date-filter-select').value;
        // Reload the page with the new query parameter
        window.location.href = 'history.php?filter_period=' + filterValue;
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

    /**
     * Initializes the client list by applying the selection style to the default client
     * and running the initial filter.
     */
    function initializeClientSelection() {
        const defaultClientId = '<?php echo $default_client['id'] ?? ''; ?>';
        if (defaultClientId) {
            const defaultRow = document.getElementById('client-row-' + defaultClientId);
            if (defaultRow) {
                defaultRow.classList.add('selected-client');
            }
            // Manually trigger the details view for the default client
            showClientDetails(defaultClientId, defaultRow);
        }
        filterClientList();
    }
    
    /**
     * Fetches and displays the logged-in staff user's avatar and dark mode preference.
     */
    async function loadHistoryProfileData() {
        try {
            // Fetch profile data using the new API endpoint
            const res = await fetch('history.php?action=get_profile');
            if (!res.ok) return;

            const data = await res.json();
            if (data.error) return;

            const avatarEl = document.getElementById('dashboard-user-avatar');
            if (avatarEl) {
                const defaultAvatar = 'https://placehold.co/32x32/0a192f/00e5ff?text=S';
                // Check if preferences exists and is an object
                const profilePic = data.preferences && typeof data.preferences === 'object' ? data.preferences.profilePictureUrl : null;
                
                if (profilePic) {
                    // Assuming 'uploads/' is parallel to 'staff/'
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
            // Apply dark mode preference if available
            const isDark = data.preferences && typeof data.preferences === 'object' ? data.preferences.isDarkMode === true : true;
            document.documentElement.classList.toggle('dark', isDark);

        } catch (e) {
            console.error('Error loading profile data:', e);
        }
    }


    window.onload = function() {
        setActiveLink();
        initializeClientSelection();
        loadHistoryProfileData(); // Load the staff profile data on load
        
        // Initial call to fetch notifications count
        if (typeof fetchNotifications === 'function') {
            fetchNotifications();
        }
    };
</script>
<style>
    /* Custom utility classes based on Tailwind config */
    .dark {
        --bg-main: #0a192f;
        --bg-card: #1a2a44;
        --border-color: rgba(0, 229, 255, 0.3);
        --text-main: #c9d1d9;
        --text-secondary: #8899a8;
        --primary: #00e5ff;
    }
    .dashboard-container {
        height: 100vh;
        overflow-y: auto;
    }
    .collapse-transition {
        transition: height 300ms ease-in-out, opacity 300ms ease-in-out;
        overflow: hidden;
    }
    /* Replicating client list highlight style for the new theme */
    .selected-client {
        background-color: var(--bg-light); /* bg-light from theme */
        border-left: 2px solid var(--primary); /* primary from theme */
    }
    .selected-client td {
        background-color: transparent !important;
    }
    
    /* --- HIDE SCROLLBAR --- */
    .no-scrollbar::-webkit-scrollbar {
        display: none; /* Safari and Chrome */
    }
    .no-scrollbar {
        -ms-overflow-style: none;  /* IE and Edge */
        scrollbar-width: none;  /* Firefox */
    }
    /* --- END HIDE SCROLLBAR --- */
</style>
</head>
<!-- Body classes updated -->
<body class="bg-bg-main font-body text-text-main antialiased dashboard-container">

<div class="flex">
    <!-- Sidebar (Updated classes) -->
    <aside class="w-64 fixed top-0 left-0 h-full bg-bg-card border-r border-border-color p-4 flex flex-col z-30">
        <div class="text-2xl font-display text-primary mb-8 border-b border-border-color pb-4">
            Staff Portal
        </div>
        <nav class="space-y-2 flex-grow">
            <!-- Links use 'sidebar-link' utility class -->
            <a href="dashboard.php" class="flex items-center sidebar-link p-3">
                <span class="material-icons mr-3 text-lg">dashboard</span>
                Dashboard
            </a>
            <a href="bookings.php" class="flex items-center sidebar-link p-3">
                <span class="material-icons mr-3 text-lg">schedule</span>
                Bookings
            </a>
            <div>
                <!-- Clients Parent Link -->
                <a href="#" id="clients-parent-link" onclick="toggleClientSubMenu(event)" class="flex items-center p-3 sidebar-link">
                    <span class="material-icons mr-3 text-lg">people</span>
                    Clients
                    <span id="client-toggle-icon" class="material-icons ml-auto text-sm transition-transform duration-300">
                        <!-- Arrow icon content is set by setActiveLink/toggleClientSubMenu -->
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
            <a href="payments.php" class="flex items-center sidebar-link p-3">
                <span class="material-icons mr-3 text-lg">payments</span>
                Payments
            </a>
            <a href="reports.php" class="flex items-center sidebar-link p-3">
                <span class="material-icons mr-3 text-lg">assessment</span>
                Reports
            </a>
        </nav>
        
        <div class="mt-8 text-center border-t border-border-color pt-4">
            <p class="text-sm text-secondary">V 1.2.0</p>
        </div>
    </aside>

    <!-- Main Content Area -->
    <div class="flex-1 ml-64 p-8">
        <!-- 
          MODIFICATION: 
          - Added 'relative z-20' to the header.
          - This makes the header a stacking context and places it *above* the main content.
          - Its children (the z-50 dropdowns) will now correctly display on top.
        -->
        <header class="relative z-20 flex justify-between items-center pb-6 border-b border-border-color/50 mb-8">
            <h1 class="text-3xl font-display text-primary">Customer Order History</h1>
            
            <div class="flex items-center space-x-4">
                
                <!-- MODIFICATION: Added dynamic notification dropdown -->
                <div class="relative">
                    <button id="notification-icon-button" onclick="toggleNotificationDropdown(event)" class="relative p-2 rounded-full bg-bg-light hover:bg-bg-light/75 transition duration-150 text-text-main hover:text-primary">
                        <span class="material-icons">notifications</span>
                        <!-- notification.js will populate this -->
                        <span id="notification-count" class="hidden absolute top-0 right-0 inline-flex items-center justify-center w-5 h-5 text-xs font-bold leading-none text-gray-900 transform translate-x-1/2 -translate-y-1/2 bg-primary rounded-full ring-2 ring-bg-main">0</span>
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
                
                <!-- Profile Dropdown (Copied structure and classes) -->
                <div class="relative">
                    <button id="profile-icon-button" onclick="toggleProfileDropdown(event)" class="flex items-center p-2 rounded-full bg-bg-light hover:bg-bg-light/75 transition duration-1G0">
                        <!-- Updated avatar element to match dashboard.php structure -->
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
                <!-- END of Profile Dropdown -->
                
            </div>
        </header>

        <!--
          MODIFICATION:
          - Added 'relative z-10' to main.
          - This explicitly places the main content *below* the z-20 header.
        -->
        <main class="relative z-10">
            <!-- Main Content Grid (Two-Panel Structure Preserved, but classes updated) -->
            <div class="grid grid-cols-12 gap-6 flex-1">
                
                <!-- Left Panel: Client List (Dynamic) - STRUCTURE UPDATED -->
                <div class="col-span-12 lg:col-span-5 flex flex-col gap-4">
                    
                    <!-- Customer History Table / List (Now wrapped in the card class + new history-card class for hover glow) -->
                    <div class="card history-card p-6 flex-grow">
                        <!-- Heading matching the Transaction History style -->
                        <div class="flex justify-between items-center border-b border-border-color/50 pb-2 mb-4">
                            <h3 class="text-primary text-xl font-display">Customer History List</h3>
                            
                            <!-- === NEW DATE FILTER === -->
                            <div class="relative">
                                <select id="date-filter-select" onchange="handleFilterChange()" class="w-full pl-3 pr-8 py-2 text-sm bg-bg-light border border-border-color rounded-lg text-text-main focus:ring-primary focus:border-primary appearance-none">
                                    <option value="all" <?php echo ($filter_period === 'all') ? 'selected' : ''; ?>>All Time</option>
                                    <option value="1" <?php echo ($filter_period === '1') ? 'selected' : ''; ?>>Last 1 Month</option>
                                    <option value="2" <?php echo ($filter_period === '2') ? 'selected' : ''; ?>>Last 2 Months</option>
                                    <option value="3" <?php echo ($filter_period === '3') ? 'selected' : ''; ?>>Last 3 Months</option>
                                    <option value="6" <?php echo ($filter_period === '6') ? 'selected' : ''; ?>>Last 6 Months</option>
                                </select>
                                <span class="material-icons absolute right-2 top-1/2 transform -translate-y-1/2 text-secondary text-lg pointer-events-none">expand_more</span>
                            </div>
                            <!-- === END DATE FILTER === -->
                            
                        </div>
                        
                        <!-- Search Input (Moved inside the main card area) -->
                        <div class="relative mb-4">
                             <input type="text" id="client-search-input" onkeyup="filterClientList()" placeholder="Search by name, email, or vehicle" class="w-full p-2 pl-10 bg-bg-main border border-border-color rounded-lg focus:ring-primary focus:border-primary text-text-main" />
                             <span class="material-icons absolute left-3 top-1/2 transform -translate-y-1/2 text-secondary text-lg">search</span>
                        </div>
                        
                        <!-- Dynamic Client List Table -->
                        <!-- ADDED 'no-scrollbar' class -->
                        <div class="overflow-y-auto no-scrollbar" style="max-height: 500px;">
                            <table class="w-full text-left">
                                <thead>
                                    <!-- Added table header row structure from Transaction History -->
                                    <tr>
                                        <th class="table-header w-[70%] py-2 px-3">Customer Info</th>
                                        <th class="table-header w-[30%] py-2 px-3 text-right">Status</th>
                                    </tr>
                                </thead>
                                <!-- Added ID for JavaScript filtering -->
                                <tbody id="client-list-body" class="divide-y divide-border-color/50">
                                    <?php if ($error_message): ?>
                                        <tr>
                                            <td colspan="2" class="p-4 text-center text-danger">
                                                Database error: <?php echo htmlspecialchars($error_message); ?>
                                            </td>
                                        </tr>
                                    <?php elseif (empty($clients_data)): ?>
                                        <tr>
                                            <td colspan="2" class="p-4 text-center text-secondary">
                                                No customers with orders found<?php echo ($filter_period !== 'all') ? ' in the ' . htmlspecialchars(strtolower($date_filter_label)) : ''; ?>.
                                            </td>
                                        </tr>
                                    <?php else: ?>
                                        <?php foreach ($clients_data as $client): ?>
                                            <?php 
                                                // Determine if this is the default selected client for PHP rendering
                                                $is_selected = ($default_client && $client['id'] === $default_client['id']);
                                                $row_class = $is_selected ? 'selected-client' : 'hover:bg-bg-light transition-colors';
                                                
                                                $outstanding = $client['total_billed'] - $client['total_paid'];
                                                $balance_color_class = ($outstanding > 0.01) ? 'text-warning bg-warning/10' : 'text-success bg-success/10';
                                                $balance_text = ($outstanding > 0.01) ? 'Payment Due' : 'Paid Up';
                                            ?>
                                            <!-- Added unique ID and onclick handler to pass the client ID and the row element -->
                                            <tr id="client-row-<?php echo $client['id']; ?>" 
                                                class="<?php echo $row_class; ?> client-row cursor-pointer" 
                                                onclick="showClientDetails('<?php echo $client['id']; ?>', this)">
                                                <!-- Combined searchable client data into one container for easy JS targeting -->
                                                <td class="px-4 py-3 client-searchable-data">
                                                    <p class="text-text-main font-medium"><?php echo htmlspecialchars($client['fullname']); ?></p>
                                                    <p class="text-secondary text-xs truncate"><?php echo htmlspecialchars($client['car_info']); ?></p>
                                                    <!-- Include email as hidden text for searching -->
                                                    <span style="display: none;"><?php echo htmlspecialchars($client['email']); ?></span>
                                                </td>
                                                <td class="px-4 py-3 text-right">
                                                    <span class="inline-flex items-center rounded-full px-3 py-1 text-xs font-medium <?php echo $balance_color_class; ?>" id="balance-status-<?php echo $client['id']; ?>"><?php echo $balance_text; ?></span>
                                                </td>
                                            </tr>
                                        <?php endforeach; ?>
                                    <?php endif; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
                <!-- END Left Panel: Client List -->


                <!-- Right Panel: Payment Details (Defaults to the first customer) -->
                <div class="col-span-12 lg:col-span-7 flex flex-col gap-4">
                    <?php if ($default_client): ?>
                        <div class="flex items-center justify-between">
                            <!-- Added ID for dynamic update -->
                            <h2 id="right-panel-title" class="text-text-main text-3xl font-display leading-tight"><?php echo htmlspecialchars($default_client['fullname']); ?> - Order History</h2>
                            <!-- New Order Button (REMOVED) -->
                        </div>
                        
                        <!-- Summary Cards (Use 'card' utility class) -->
                        <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                            <div class="card p-4">
                                <p class="text-secondary text-sm mb-1">Total Billed (<?php echo $date_filter_label; ?>)</p>
                                <!-- Added ID for dynamic update -->
                                <p id="billed-amount" class="text-primary text-2xl font-bold">₱<?php echo number_format($default_client['total_billed'], 2); ?></p>
                            </div>
                            <div class="card p-4">
                                <p class="text-secondary text-sm mb-1">Total Paid (<?php echo $date_filter_label; ?>)</p>
                                <!-- Added ID for dynamic update -->
                                <p id="paid-amount" class="text-success text-2xl font-bold">₱<?php echo number_format($default_client['total_paid'], 2); ?></p>
                            </div>
                            <!-- Highlighted card for outstanding balance - Added IDs for dynamic styling -->
                            <div id="outstanding-card" class="card p-4 <?php echo ($default_client['total_outstanding'] > 0.01) ? 'border-warning/50' : 'border-success/50'; ?>">
                                <p id="outstanding-status" class="text-sm mb-1 <?php echo ($default_client['total_outstanding'] > 0.01) ? 'text-warning' : 'text-success'; ?>">
                                    <?php echo ($default_client['total_outstanding'] > 0.01) ? 'Payment Due' : 'Paid Up'; ?>
                                </p>
                                <!-- Added ID for dynamic update -->
                                <p id="outstanding-amount" class="text-2xl font-bold <?php echo ($default_client['total_outstanding'] > 0.01) ? 'text-warning' : 'text-success'; ?>">
                                    ₱<?php echo number_format($default_client['total_outstanding'], 2); ?>
                                </p>
                            </div>
                        </div>
                        
                        <!-- Transaction History (Use 'card' utility class) -->
                        <div class="card p-6 flex-grow">
                            <h3 class="text-primary text-xl font-display mb-4 border-b border-border-color/50 pb-2">Recent Transaction History</h3>
                            <div class="overflow-x-auto">
                                <table class="w-full text-left">
                                    <thead>
                                        <tr>
                                            <!-- Use 'table-header' utility class -->
                                            <th class="table-header w-[15%]">Date</th>
                                            <th class="table-header w-[50%]">Description</th>
                                            <th class="table-header w-[15%]">Status</th>
                                            <th class="table-header w-[20%] text-right">Amount</th>
                                        </tr>
                                    </thead>
                                    <!-- Added ID for dynamic update -->
                                    <tbody id="transaction-history-body" class="divide-y divide-border-color/50">
                                        <?php 
                                        // Show most recent orders, regardless of filter, for this specific panel
                                        $orders = array_slice($default_client['orders'], 0, 10);
                                        if (empty($orders)):
                                        ?>
                                            <tr>
                                                <td colspan="4" class="py-4 text-center text-secondary">No recent transactions for this customer.</td>
                                            </tr>
                                        <?php
                                        else:
                                            foreach ($orders as $order): 
                                                $status_badge_style = get_status_color($order['status'] ?? '');
                                                $order_status_lower = strtolower($order['status'] ?? '');
                                                $is_paid = in_array($order_status_lower, ['paid', 'complete', 'completed', 'done']);
                                                $amount_color_class = $is_paid ? 'text-success' : 'text-text-main';
                                            ?>
                                            <tr class="hover:bg-bg-light/50 transition-colors">
                                                <td class="py-3 px-3 text-sm text-secondary"><?php echo date('Y-m-d', strtotime($order['created_at'])); ?></td>
                                                <td class="py-3 px-3 text-sm text-text-main"><?php echo htmlspecialchars(get_item_description($order)); ?></td>
                                                <td class="py-3 px-3 text-sm">
                                                    <span class="inline-flex items-center rounded-full px-2 py-0.5 text-xs font-medium <?php echo $status_badge_style; ?>"><?php echo htmlspecialchars(ucwords($order['status'] ?? '')); ?></span>
                                                </td>
                                                <td class="py-3 px-3 text-sm <?php echo $amount_color_class; ?> font-semibold text-right">
                                                    ₱<?php echo number_format($order['amount'], 2); ?>
                                                </td>
                                            </tr>
                                            <?php endforeach; 
                                        endif;
                                        ?>
                                    </tbody>
                                </table>
                            </div>
                        </div>
                        
                        <!-- Refund Processing Section (Use 'card' utility class) -->
                        <div class="card p-6">
                            <h3 class="text-primary text-xl font-display mb-4 border-b border-border-color/50 pb-2">Process a Refund</h3>
                            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                                <div>
                                    <label class="block text-sm font-medium text-secondary mb-1" for="refund-amount">Refund Amount</label>
                                    <input class="w-full p-2 bg-bg-main border border-border-color rounded-lg focus:ring-primary focus:border-primary text-text-main" id="refund-amount" placeholder="₱0.00" type="text"/>
                                </div>
                                <div>
                                    <label class="block text-sm font-medium text-secondary mb-1" for="refund-method">Refund Method</label>
                                    <select class="w-full p-2 bg-bg-main border border-border-color rounded-lg focus:ring-primary focus:border-primary text-text-main" id="refund-method">
                                        <option>Original Payment Method</option>
                                        <option>Store Credit</option>
                                        <option>Cash</option>
                                    </select>
                                </div>
                                <div class="md:col-span-2">
                                    <label class="block text-sm font-medium text-secondary mb-1" for="refund-reason">Reason for Refund</label>
                                    <input class="w-full p-2 bg-bg-main border border-border-color rounded-lg focus:ring-primary focus:border-primary text-text-main" id="refund-reason" placeholder="e.g., Damaged part, incorrect charge" type="text"/>
                                </div>
                            </div>
                            <div class="flex justify-end gap-3 mt-4">
                                <!-- Use secondary-button and primary-button utility classes -->
                                <button class="secondary-button h-10 px-4 text-sm font-bold">Cancel</button>
                                <button class="primary-button h-10 px-4 text-sm font-bold">Process Refund</button>
                            </div>
                        </div>
                    <?php else: ?>
                        <div class="card p-8 text-center">
                            <p class="text-primary text-xl font-display">No History Available</p>
                            <p class="text-secondary mt-2">
                                <?php 
                                echo ($filter_period !== 'all') 
                                    ? 'No customers with orders found in the ' . htmlspecialchars(strtolower($date_filter_label)) . '.'
                                    : 'The database returned no customer order history to display.';
                                ?>
                            </p>
                            <?php if ($error_message): ?>
                                <p class="text-danger mt-4 text-sm">Error: <?php echo htmlspecialchars($error_message); ?></p>
                            <?php endif; ?>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </main>
    </div>
</div>

<!-- The settings modal is included here, which is what openSettingsModal() controls -->
<!-- The mock modal has been replaced with the PHP include to match dashboard.php's structure. -->
<?php 
if (file_exists(__DIR__ . '/../settings.php')) {
    include __DIR__ . '/../settings.php'; 
} else {
    echo "<!-- settings.php not found -->";
}
?>

<!-- MODIFICATION: Added notification.js script -->
<script src="../../assets/js/notification.js"></script>

</body>
</html>