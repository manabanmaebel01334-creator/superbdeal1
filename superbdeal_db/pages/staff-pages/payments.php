<?php
// Note: payments.php
// This file now contains all frontend, backend, and JavaScript logic,
// and has been updated to include staff utility functions and the dynamic
// notification/profile header elements from history.php.

// Start session
session_start();

// Include the database configuration
// Adjusted path assuming payments.php is 2 levels down from root config.php
require_once __DIR__ . '/../../config.php';

// --- STAFF UTILITIES ---
// This file provides get_logged_in_user(), json_response(), and handle_notification_actions()
// Assuming staff-utils.php is in the same directory as payments.php
require_once __DIR__ . '/staff-utils.php'; 

// --- GLOBAL ACTION ROUTER (For Notifications) ---
// First, check for global actions handled by staff-utils (e.g., notifications)
// handle_notification_actions($pdo) will call json_response and exit if it handles the action.
if (isset($_GET['action'])) {
    handle_notification_actions($pdo);
    // If the action wasn't a notification action, the script continues here
}

// --- PHP Backend Logic for Payment Actions ---
// Check if an action is specified for an API call
if (isset($_GET['action'])) {
    
    // Note: Database configuration and staff-utils are now loaded above session_start()
    // but the API calls below still need $pdo and staff-utils uses it.

    $action = $_GET['action'] ?? '';
    header('Content-Type: application/json');

    try {
        switch ($action) {
            case 'list':
                // Get all payment transactions, optionally filter by search and months
                $search = trim($_GET['search'] ?? '');
                $months = $_GET['months'] ?? 'all'; // Get the month filter value

                $sql = "SELECT o.id AS transaction_id, u.fullname AS client_name, 
                        COALESCE(t.title, s.title) AS service, o.amount, o.status, o.appointment_date, o.purchase_type, o.buy_subtype,
                        o.shipping_fee, o.delivery_address, o.contact_phone, o.notes
                        FROM orders o
                        LEFT JOIN users u ON o.user_id = u.id
                        LEFT JOIN services s ON o.item_id = s.id AND o.is_tyre = 0
                        LEFT JOIN tyres t ON o.item_id = t.id AND o.is_tyre = 1
                        WHERE o.amount > 0";
                
                $params = [];

                // Add month filter
                if ($months === '7days') {
                    $sql .= " AND o.appointment_date >= DATE_SUB(NOW(), INTERVAL 7 DAY)";
                    // No param needed for this case
                } else if (is_numeric($months) && $months > 0) {
                    $sql .= " AND o.appointment_date >= DATE_SUB(NOW(), INTERVAL :months MONTH)";
                    $params['months'] = (int)$months;
                }
                
                // Add search filter
                if (!empty($search)) {
                    // Use CAST(o.id AS CHAR) to safely perform LIKE on the numeric ID
                    // Use unique named parameters (:search1, :search2, :search3) to fix "Invalid parameter number" error
                    $sql .= " AND (u.fullname LIKE :search1 OR COALESCE(t.title, s.title) LIKE :search2 OR CAST(o.id AS CHAR) LIKE :search3)";
                    $params['search1'] = "%$search%";
                    $params['search2'] = "%$search%";
                    $params['search3'] = "%$search%";
                }
                
                $sql .= " ORDER BY o.appointment_date DESC LIMIT 100";
                $stmt = $pdo->prepare($sql);
                $stmt->execute($params);
                
                $transactions = $stmt->fetchAll(PDO::FETCH_ASSOC);
                echo json_encode($transactions);
                break;

            case 'details':
                // Transaction details
                $tid = intval($_GET['transaction_id'] ?? 0);
                if ($tid <= 0) {
                    http_response_code(400);
                    echo json_encode(['error' => 'Invalid Transaction ID']);
                    break;
                }
                
                $stmt = $pdo->prepare("SELECT o.id AS transaction_id, u.fullname AS client_name, 
                        COALESCE(t.title, s.title) AS service, o.amount, o.status, o.appointment_date, o.purchase_type, o.buy_subtype,
                        o.shipping_fee, o.delivery_address, o.contact_phone, o.notes
                        FROM orders o
                        LEFT JOIN users u ON o.user_id = u.id
                        LEFT JOIN services s ON s.id = o.item_id AND o.is_tyre = 0
                        LEFT JOIN tyres t ON t.id = o.item_id AND o.is_tyre = 1
                        WHERE o.id = :id");
                $stmt->execute(['id' => $tid]);
                $transaction = $stmt->fetch(PDO::FETCH_ASSOC);
                
                if ($transaction) {
                    echo json_encode($transaction);
                } else {
                    http_response_code(404);
                    echo json_encode(['error' => 'Transaction not found']);
                }
                break;

            case 'mark_paid':
                // Mark transaction as paid
                // Use php://input to read raw POST data
                $input_data = file_get_contents("php://input");
                parse_str($input_data, $post_vars);
                $tid = intval($post_vars['transaction_id'] ?? 0);

                if ($tid <= 0) {
                    http_response_code(400);
                    echo json_encode(['error' => 'Invalid Transaction ID']);
                    break;
                }

                $stmt = $pdo->prepare("UPDATE orders SET status='paid' WHERE id = :id AND status != 'paid'");
                $stmt->execute(['id' => $tid]);
                
                if ($stmt->rowCount() > 0) {
                    echo json_encode(['success' => true, 'message' => 'Transaction marked as paid.']);
                } else {
                    // Either not found or already paid
                    $stmt_check = $pdo->prepare("SELECT status FROM orders WHERE id = :id");
                    $stmt_check->execute(['id' => $tid]);
                    $current_status = $stmt_check->fetchColumn();
                    
                    if ($current_status === 'paid') {
                        echo json_encode(['success' => false, 'message' => 'Transaction is already paid.']);
                    } else {
                        http_response_code(404);
                        echo json_encode(['success' => false, 'message' => 'Transaction not found or could not be updated.']);
                    }
                }
                break;

            case 'get_profile':
                $user = get_logged_in_user($pdo);
                if (!$user) {
                    http_response_code(401);
                    json_response(['error' => 'Not authenticated']);
                }
                unset($user['password']);
        
                if (isset($user['preferences']) && is_string($user['preferences'])) {
                    $user['preferences'] = json_decode($user['preferences'], true);
                    if (json_last_error() !== JSON_ERROR_NONE) {
                        $user['preferences'] = []; 
                    }
                } else if (!isset($user['preferences'])) {
                     $user['preferences'] = [];
                }
        
                json_response($user);
                break;
            
            default:
                // Check if it's a notification action (already handled above), if not, return unknown
                if ($action !== 'notifications' && $action !== 'mark_read' && $action !== 'mark_all_read') {
                    http_response_code(404);
                    echo json_encode(['error' => 'Unknown action']);
                }
                break;
        }
    } catch (PDOException $e) {
        http_response_code(500);
        // Do not echo detailed errors in production
        echo json_encode(['error' => 'Database error occurred.', 'message' => $e->getMessage()]);
    } catch (Exception $e) {
        http_response_code(500);
        echo json_encode(['error' => 'An unexpected error occurred.', 'message' => $e->getMessage()]);
    }

    // Stop script execution after sending JSON response
    exit;
}
// --- END BACKEND LOGIC ---
?>
<!DOCTYPE html>
<html lang="en" class="dark">
<head>
<meta charset="utf-8"/>
<meta content="width=device-width, initial-scale=1.0" name="viewport"/>
<title>Staff Payments Dashboard</title>
<link href="../../assets/css/global.css" rel="stylesheet"/>
<link href="https://fonts.googleapis.com/css2?family=Orbitron:wght@400;500;700&display=swap" rel="stylesheet"/>
<link href="https://fonts.googleapis.com/icon?family=Material+Icons" rel="stylesheet"/>
<script src="https://cdn.tailwindcss.com?plugins=forms,typography"></script>
<script>
    // --- START: Tailwind config (Copied from history.php) ---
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
                        '&:hover': {
                            boxShadow: theme('boxShadow.glow-primary-hover'),
                        },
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
                    '.secondary-button': {
                        backgroundColor: 'transparent',
                        color: theme('textColor.primary'),
                        border: `1px solid ${theme('borderColor.border-color')}`,
                        padding: '0.75rem 1.5rem',
                        borderRadius: theme('borderRadius.full'),
                        transition: 'all 0.3s ease-in-out',
                        '&:hover': {
                            backgroundColor: theme('backgroundColor.bg-light'),
                            boxShadow: theme('boxShadow.glow-primary'),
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
    // --- END: Tailwind config ---

    // --- START: Dropdown/Sidebar Logic (Copied from history.php) ---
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
            // Close notification dropdown if it's open (function defined in notification.js)
            if (typeof closeNotificationDropdown === 'function') {
                 closeNotificationDropdown(); 
            }
            dropdown.classList.remove('opacity-0', 'scale-95', 'pointer-events-none');
            dropdown.classList.add('opacity-100', 'scale-100', 'pointer-events-auto');
            if (arrow) arrow.classList.add('rotate-180');
        }
    }
    
    // Placeholder functions for notification dropdown (actual implementation is in notification.js)
    function closeNotificationDropdown() {
        const dropdown = document.getElementById('notification-dropdown');
        if (dropdown && dropdown.classList.contains('opacity-100')) {
            dropdown.classList.remove('opacity-100', 'scale-100', 'pointer-events-auto');
            dropdown.classList.add('opacity-0', 'scale-95', 'pointer-events-none');
        }
    }

    // --- NEW: Mark All As Read Function ---
    async function markAllAsRead() {
        const button = document.getElementById('mark-all-read-button');
        const originalText = button.textContent;
        button.disabled = true;
        button.textContent = 'Marking...';
        
        try {
            const res = await fetch('payments.php?action=mark_all_read', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({})
            });

            if (res.ok) {
                // Rely on fetchNotifications (defined below) to update UI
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

    async function fetchNotifications() {
        try {
            const res = await fetch('payments.php?action=notifications'); 
            const dropdown = document.getElementById('notification-dropdown');
            const countBadge = document.getElementById('notification-count');
            const listContainer = document.getElementById('notification-list-container');
            const headerText = dropdown.querySelector('.font-semibold');
            const markAllButton = document.getElementById('mark-all-read-button'); // Get the button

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
                    
                    fetch('payments.php?action=mark_read', {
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
            // Fetch content when opening
            fetchNotifications(); 
            dropdown.classList.remove('opacity-0', 'scale-95', 'pointer-events-none');
            dropdown.classList.add('opacity-100', 'scale-100', 'pointer-events-auto');
        }
    }
    // --- END Notification Logic ---
    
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

    function setActiveLink() {
        const currentPath = window.location.pathname.split('/').pop();
        const links = document.querySelectorAll('.sidebar-link');
        const clientSubMenu = document.getElementById('client-sub-menu');
        const clientParentLink = document.getElementById('clients-parent-link');
        const clientToggleIcon = document.getElementById('client-toggle-icon');
        
        // Handling the multi-link group (Clients/History)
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
        
        // This is necessary because payments.php only shows a single "Clients" link,
        // but to match the functionality of history.php, we need the logic.
        if (clientSubMenu && clientParentLink && clientToggleIcon) {
            if (isActiveClientGroup) {
                clientSubMenu.classList.remove('hidden');
                clientToggleIcon.textContent = 'keyboard_arrow_down';
                clientParentLink.classList.remove('active');
                clientParentLink.classList.add('bg-bg-light'); 
            } else {
                clientSubMenu.classList.add('hidden');
                clientToggleIcon.textContent = 'keyboard_arrow_right';
                clientParentLink.classList.remove('bg-bg-light');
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
    // --- END: Dropdown/Sidebar Logic ---
    
    // --- START: Payment/Modal Logic (Kept from original payments.php) ---
    function formatCurrency(amount) {
        const numAmount = parseFloat(amount);
        if (isNaN(numAmount)) {
            return 'N/A';
        }
        // Assuming USD format as placeholder for general currency display
        return new Intl.NumberFormat('en-US', {
            style: 'currency',
            currency: 'USD',
            minimumFractionDigits: 2
        }).format(numAmount);
    }

    function formatDate(dateString) {
        if (!dateString) return 'N/A';
        const options = { year: 'numeric', month: 'short', day: 'numeric', hour: 'numeric', minute: 'numeric' };
        try {
            const date = new Date(dateString);
            if (isNaN(date.getTime())) return 'Invalid Date';
            return date.toLocaleDateString(undefined, options);
        } catch (e) {
            return dateString; // Fallback
        }
    }

    let searchTimeout;
    function searchPaymentsDebounced() {
        clearTimeout(searchTimeout);
        searchTimeout = setTimeout(filterPayments, 300); // 300ms delay
    }

    async function filterPayments() {
        const searchInput = document.getElementById('paymentSearchInput');
        const searchTerm = searchInput ? searchInput.value.trim() : '';
        await loadTransactions(searchTerm);
    }

    function closeDetailsModal(event, backdropClick = false) {
        if (backdropClick && event && event.target.id !== 'paymentDetailsModal') return;
        
        const modal = document.getElementById('paymentDetailsModal');
        if (modal) {
            modal.classList.add('opacity-0', 'scale-90');
            modal.classList.remove('opacity-100', 'scale-100');
            setTimeout(() => {
                modal.classList.add('hidden');
                modal.classList.remove('flex');
            }, 300);
        }
    }

    async function openPaymentModal(transactionId) {
        if (!transactionId) {
            console.error('Invalid transactionId passed to openPaymentModal');
            return;
        }

        const modal = document.getElementById('paymentDetailsModal');
        if (!modal) {
            console.error('Modal element not found!');
            return;
        }

        // Set initial loading state while fetching
        document.getElementById('modal-id').textContent = 'Loading...';
        document.getElementById('modal-client').textContent = 'Loading...';
        document.getElementById('modal-service').textContent = 'Loading...';
        document.getElementById('modal-amount').textContent = 'Loading...';
        document.getElementById('modal-description').textContent = 'Loading...';
        document.getElementById('modal-due-date').textContent = 'Loading...';
        
        // Show modal
        modal.classList.remove('hidden');
        modal.classList.add('flex');
        setTimeout(() => {
            modal.classList.remove('opacity-0', 'scale-90');
            modal.classList.add('opacity-100', 'scale-100');
        }, 10);

        const modalStatus = document.getElementById('modal-status');
        const modalPaymentMethod = document.getElementById('modal-payment-method');
        const payNowButton = document.getElementById('payNowButton');
        
        // --- FIX HERE: Reset classes and apply base badge class correctly ---
        modalStatus.className = ''; 
        modalStatus.classList.add('status-badge'); // Ensures base styling is applied
        // -------------------------------------------------------------------


        try {
            const response = await fetch(`payments.php?action=details&transaction_id=${transactionId}`);
            if (!response.ok) {
                throw new Error(`Failed to fetch details: ${response.statusText}`);
            }
            
            const tx = await response.json();
            if (tx.error) {
                throw new Error(tx.error);
            }

            document.getElementById('modal-id').textContent = tx.transaction_id || 'N/A';
            document.getElementById('modal-client').textContent = tx.client_name || 'N/A';
            document.getElementById('modal-service').textContent = tx.service || 'N/A';
            document.getElementById('modal-amount').textContent = formatCurrency(tx.amount);
            document.getElementById('modal-description').textContent = tx.notes || 'No description provided.';
            document.getElementById('modal-due-date').textContent = formatDate(tx.appointment_date);

            // Determine status and clean up text for display
            const rawStatus = tx.status || 'unknown';
            const status = rawStatus.toLowerCase();
            const displayText = rawStatus.replace(/_/g, ' '); // Remove underscores for display

            modalStatus.textContent = displayText;
            
            // Map status to classes based on the image provided
            if (status === 'paid' || status === 'completed') {
                modalStatus.classList.add('status-completed');
                modalPaymentMethod.textContent = tx.purchase_type || 'Processed'; 
                payNowButton.classList.add('hidden');
            } else if (status === 'pending') {
                modalStatus.classList.add('status-pending');
                modalPaymentMethod.textContent = 'Pending';
                payNowButton.classList.remove('hidden');
            } else if (status === 'in_progress' || status === 'in progress') {
                 modalStatus.classList.add('status-in-progress');
                 modalPaymentMethod.textContent = 'In Progress';
                 payNowButton.classList.add('hidden');
            } else if (status === 'canceled') {
                 modalStatus.classList.add('status-canceled');
                 modalPaymentMethod.textContent = 'Canceled';
                 payNowButton.classList.add('hidden');
            } else {
                 modalStatus.classList.add('status-other');
                 modalPaymentMethod.textContent = 'N/A';
                 payNowButton.classList.add('hidden');
            }

            payNowButton.dataset.transactionId = tx.transaction_id;

        } catch (error) {
            console.error('Error opening payment modal:', error);
            // Fallback for errors
            document.getElementById('modal-id').textContent = 'Error';
            document.getElementById('modal-client').textContent = 'Error';
            document.getElementById('modal-service').textContent = 'Error';
            document.getElementById('modal-amount').textContent = 'Error';
            document.getElementById('modal-description').textContent = 'Error';
            document.getElementById('modal-due-date').textContent = 'Error';

            const payNowButton = document.getElementById('payNowButton');
            if(payNowButton) payNowButton.classList.add('hidden');
            
            modalStatus.textContent = 'Error';
            modalStatus.classList.add('status-other');
            modalPaymentMethod.textContent = 'Error';
        }
    }

    async function handlePayment(transactionId) {
        if (!transactionId) {
            console.error('Invalid transactionId for handlePayment');
            return;
        }

        const payButton = document.getElementById('payNowButton');
        if (!payButton) return;

        const originalText = payButton.innerHTML;

        payButton.disabled = true;
        payButton.innerHTML = `<span class="material-icons animate-spin mr-2 text-lg">loop</span> Processing...`;

        try {
            const response = await fetch('payments.php?action=mark_paid', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/x-www-form-urlencoded',
                },
                body: `transaction_id=${transactionId}`
            });

            const result = await response.json();

            if (!response.ok || result.success === false) {
                throw new Error(result.message || 'Payment failed to process.');
            }
            
            console.log(`Transaction ${transactionId} marked as Paid.`);

            await filterPayments(); // Reload table with current filters
            await openPaymentModal(transactionId);
            
        } catch (error) {
            console.error('Error handling payment:', error);
            // Use an alternative to alert if possible, but keeping this for now
            alert(`Error: ${error.message}`); 
        } finally {
            payButton.disabled = false;
            payButton.innerHTML = originalText;
        }
    }

    function renderTransactionsTable(transactions) {
        const tableBody = document.getElementById('transactionTableBody');
        if (!tableBody) return;

        tableBody.innerHTML = '';

        if (!transactions || transactions.length === 0) {
            tableBody.innerHTML = `<tr><td class="p-4 text-center text-secondary" colspan="7">No transactions found.</td></tr>`;
            return;
        }

        transactions.forEach(tx => {
            const rawStatus = tx.status || 'unknown';
            const status = rawStatus.toLowerCase();
            let statusClass = 'status-other'; // Default
            
            if (status === 'paid' || status === 'completed') {
                statusClass = 'status-completed'; // Green
            } else if (status === 'pending') {
                statusClass = 'status-pending'; // Amber
            } else if (status === 'in_progress' || status === 'in progress') {
                statusClass = 'status-in-progress'; // Primary/Blue
            } else if (status === 'canceled') {
                statusClass = 'status-canceled'; // Red
            }
            
            // Display status without underscores
            const displayText = rawStatus.replace(/_/g, ' ');

            const row = document.createElement('tr');
            row.className = 'border-b border-border-color/30 hover:bg-bg-light/50 transition-colors';

            row.innerHTML = `
                <td class="p-4 font-mono">${tx.transaction_id}</td>
                <td class="p-4">${tx.client_name || 'N/A'}</td>
                <td class="p-4">${tx.service || 'N/A'}</td>
                <td class="p-4 text-right">${formatCurrency(tx.amount)}</td>
                <td class="p-4 text-center">
                    <span class="status-badge ${statusClass}">
                        ${displayText}
                    </span>
                </td>
                <td class="p-4">${formatDate(tx.appointment_date)}</td>
                <td class="p-4 text-center">
                    <button class="text-primary hover:text-primary/70 transition duration-150" onclick="openPaymentModal('${tx.transaction_id}')">
                        <span class="material-icons text-lg">visibility</span>
                    </button>
                </td>
            `;
            tableBody.appendChild(row);
        });
    }

    async function loadTransactions(searchTerm = "") {
        console.log(`Fetching transactions... (Search: "${searchTerm}")`);
        const tableBody = document.getElementById('transactionTableBody');
        const monthFilter = document.getElementById('monthFilterInput').value; // Get month filter

        if (tableBody) {
            tableBody.innerHTML = `<tr><td class="p-4 text-center text-secondary animate-pulse" colspan="7">Fetching transaction data...</td></tr>`;
        }

        try {
            let fetchUrl = `payments.php?action=list&months=${monthFilter}`; // Add month filter to URL
            if (searchTerm) {
                fetchUrl += `&search=${encodeURIComponent(searchTerm)}`;
            }

            const response = await fetch(fetchUrl);

            // Try to parse the body even if response is not ok, to get error details
            if (!response.ok) {
                let errorJson = {};
                try {
                    // Try to get specific error from PHP's JSON response
                    errorJson = await response.json();
                } catch (e) {
                    // Could not parse JSON, just use status text
                }
                
                if (errorJson.message) {
                    // Use the detailed message from PHP's catch block
                    throw new Error(`Server error: ${errorJson.message}`);
                }
                
                // Fallback to generic HTTP error
                throw new Error(`HTTP error! status: ${response.status} ${response.statusText}`);
            }
            
            const transactions = await response.json();

            if (transactions.error) {
                 throw new Error(transactions.error);
            }

            // Sorting is now handled by the SQL query (ORDER BY)
            // const sortedTransactions = [...transactions].sort((a, b) => {
            //     return new Date(b.appointment_date) - new Date(a.appointment_date);
            // });

            renderTransactionsTable(transactions);
            console.log('Transactions loaded and rendered.');

        } catch (error) {
            console.error('Failed to load transactions:', error);
            if (tableBody) {
                tableBody.innerHTML = `<tr><td class="p-4 text-center text-red-400" colspan="7">Error loading data: ${error.message}</td></tr>`;
            }
        }
    }
    // --- END: Payment/Modal Logic ---

    // --- INITIALIZATION ---
    document.addEventListener('DOMContentLoaded', () => {
        // Run active link setting (from history.php logic)
        setActiveLink(); 
        // Load payment data using the new filter function
        filterPayments();
        // Initial fetch for notifications
        fetchNotifications();
    });

    // Expose functions globally for HTML onclick attributes
    window.openPaymentModal = openPaymentModal;
    window.handlePayment = handlePayment;
    window.filterPayments = filterPayments; // New combined filter function
    window.searchPaymentsDebounced = searchPaymentsDebounced;
    window.closeDetailsModal = closeDetailsModal;
    window.openSettingsModal = openSettingsModal; // Expose settings modal opener
    window.markAllAsRead = markAllAsRead; // Expose new mark all as read function
    
    // Add global event listener for closing dropdowns when clicking outside
    document.addEventListener('DOMContentLoaded', () => {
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
    });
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
    /* Custom styling for status badges */
    .status-badge {
        font-size: 0.75rem;
        padding: 0.25rem 0.6rem;
        border-radius: 9999px; /* rounded-full */
        font-weight: 600; /* font-semibold */
        text-transform: capitalize;
    }
    
    /* --- UPDATED STATUS MAPPING --- */
    
    /* Status 'completed' or 'paid' */
    .status-completed { 
        background-color: rgba(16, 185, 129, 0.2); /* success green bg */
        color: #10b981; /* success green text */
    }
    /* Status 'pending' */
    .status-pending { 
        background-color: rgba(245, 158, 11, 0.2); /* warning amber bg */
        color: #f59e0b; /* warning amber text */
    }
    /* Status 'in_progress' or 'in progress' */
    .status-in-progress { 
        background-color: rgba(0, 229, 255, 0.2); /* primary blue bg */
        color: #00e5ff; /* primary blue text */
    }
    /* Status 'canceled' */
    .status-canceled { 
        background-color: rgba(239, 68, 68, 0.2); /* danger red bg */
        color: #ef4444; /* danger red text */
    }
    /* Other statuses */
    .status-other { 
        background-color: rgba(107, 114, 128, 0.2); 
        color: #9ca3af; 
    }
    /* --- END UPDATED STATUS MAPPING --- */

    .collapse-transition {
        transition: height 300ms ease-in-out, opacity 300ms ease-in-out;
        overflow: hidden;
    }
    /* Style for the new select dropdown */
    .filter-select {
        background-color: var(--bg-card);
        border: 1px solid var(--border-color);
        color: var(--text-main);
        border-radius: 0.5rem; /* rounded-lg */
        padding: 0.5rem 2.5rem 0.5rem 0.75rem; /* p-2 pl-3 pr-10 */
        -webkit-appearance: none;
        -moz-appearance: none;
        appearance: none;
        background-image: url("data:image/svg+xml,%3csvg xmlns='http://www.w3.org/2000/svg' fill='none' viewBox='0 0 20 20'%3e%3cpath stroke='%2300e5ff' stroke-linecap='round' stroke-linejoin='round' stroke-width='1.5' d='M6 8l4 4 4-4'/%3e%3c/svg%3e");
        background-position: right 0.5rem center;
        background-repeat: no-repeat;
        background-size: 1.5em 1.5em;
    }
    .filter-select:focus {
        outline: 2px solid transparent;
        outline-offset: 2px;
        border-color: var(--primary);
        box-shadow: 0 0 0 2px var(--bg-main), 0 0 0 4px var(--primary);
    }
</style>
</head>
<body class="bg-bg-main font-body text-text-main antialiased dashboard-container">

<div class="flex">
    <!-- Sidebar (Updated classes to include the collapsible menu structure) -->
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
            
            <!-- START: Clients Dropdown Menu (Copied from history.php) -->
            <div>
                <a href="#" id="clients-parent-link" onclick="toggleClientSubMenu(event)" class="flex items-center p-3 sidebar-link">
                    <span class="material-icons mr-3 text-lg">people</span>
                    Clients
                    <span id="client-toggle-icon" class="material-icons ml-auto text-sm transition-transform duration-300">
                        <!-- Content set by JS/PHP -->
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
            <!-- END: Clients Dropdown Menu -->
            
            <a href="payments.php" class="flex items-center sidebar-link p-3 active">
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

    <div class="flex-1 ml-64 p-8">
        <!-- START: Header with Dynamic Dropdowns (Copied from history.php) -->
        <header class="relative z-20 flex justify-between items-center pb-6 border-b border-border-color/50 mb-8">
            <h1 class="text-3xl font-display text-primary">Payments Overview</h1>
            
            <div class="flex items-center space-x-4">
                
                <!-- Dynamic Notification Dropdown -->
                <div class="relative">
                    <button id="notification-icon-button" onclick="toggleNotificationDropdown(event)" class="relative p-2 rounded-full bg-bg-light hover:bg-bg-light/75 transition duration-150 text-text-main hover:text-primary">
                        <span class="material-icons">notifications</span>
                        <!-- notification.js will populate this count/badge -->
                        <span id="notification-count" class="hidden absolute top-0 right-0 inline-flex items-center justify-center w-5 h-5 text-xs font-bold leading-none text-gray-900 transform translate-x-1/2 -translate-y-1/2 bg-primary rounded-full ring-2 ring-bg-main">0</span>
                    </button>

                    <div id="notification-dropdown" class="absolute right-0 mt-2 w-72 bg-bg-main border border-border-color rounded-lg shadow-xl py-2 z-50 transform origin-top-right transition-all duration-200 opacity-0 scale-95 pointer-events-none">
                         <!-- Header Text -->
                        <div class="px-4 py-2 text-sm font-semibold text-primary border-b border-border-color/50">Notifications (...)</div>
                        
                        <!-- DYNAMIC LIST CONTAINER -->
                        <div id="notification-list-container">
                            <!-- Loading state on initial load -->
                            <div class="px-4 py-3 text-sm text-secondary">Loading...</div>
                        </div>
                        
                        <!-- NEW: Mark All As Read Button -->
                        <button id="mark-all-read-button" onclick="markAllAsRead()" class="block w-full text-center text-xs text-primary py-2 hover:bg-bg-light/50 transition duration-100 border-t border-border-color/50 mt-1 pt-2 hidden">
                             <span class="material-icons text-sm align-middle mr-1">done_all</span>
                             Mark all as read
                        </button>
                    </div>
                </div>
                
                <!-- Profile Dropdown -->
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
                <!-- END of Profile Dropdown -->
                
            </div>
        </header>
        <!-- END: Header with Dynamic Dropdowns -->

        <main class="relative z-10">
            <!-- Filter Bar -->
            <div class="flex flex-col sm:flex-row justify-between items-center mb-6 gap-4">
                <!-- Month Filter Dropdown -->
                <div>
                    <label for="monthFilterInput" class="text-sm text-secondary mr-2">Filter by Date:</label>
                    <select id="monthFilterInput" onchange="filterPayments()" class="filter-select text-sm">
                        <option value="all">All Time</option>
                        <option value="7days">Recently (7 days)</option>
                        <option value="1">Past 1 Month</option>
                        <option value="2">Past 2 Months</option>
                        <option value="3">Past 3 Months</option>
                        <option value="4">Past 4 Months</option>
                        <option value="5">Past 5 Months</option>
                        <option value="6">Past 6 Months</option>
                    </select>
                </div>

                <!-- Search Input -->
                <div class="relative w-full sm:w-auto sm:max-w-lg">
                    <input type="text" id="paymentSearchInput" onkeyup="searchPaymentsDebounced()" placeholder="Search payments..." class="w-full p-2 pl-10 bg-bg-card border border-border-color rounded-lg focus:ring-primary focus:border-primary text-sm">
                    <span class="material-icons absolute left-3 top-1/2 transform -translate-y-1/2 text-secondary text-lg">search</span>
                </div>
            </div>

            <div class="card p-6">
                <div class="table-container">
                    <table class="w-full text-left">
                        <thead>
                            <tr>
                                <th class="table-header">Transaction ID</th>
                                <th class="table-header">Client Name</th>
                                <th class="table-header">Service</th> 
                                <th class="table-header text-right">Amount</th>
                                <th class="table-header text-center">Status</th>
                                <th class="table-header">Date</th>
                                <th class="table-header text-center">Actions</th>
                            </tr>
                        </thead>
                        <tbody id="transactionTableBody">
                            <!-- Rows will be injected by JavaScript -->
                        </tbody>
                    </table>
                </div>
            </div>
        </main>
    </div>
</div>

<!-- Details Modal (Kept unchanged) -->
<div id="paymentDetailsModal" class="fixed inset-0 bg-black/75 z-[100] hidden items-center justify-center transition-opacity duration-300 opacity-0" onclick="closeDetailsModal(event, true)">
    <div class="card w-full max-w-lg mx-4 p-6 transform transition-all duration-300 scale-90" onclick="event.stopPropagation()">
        <div class="flex justify-between items-center border-b border-border-color pb-3 mb-4">
            <h3 class="text-xl font-display text-primary">Transaction Details</h3>
            <button onclick="closeDetailsModal(event)" class="text-text-main hover:text-red-400">
                <span class="material-icons">close</span>
            </button>
        </div>
        
        <div id="modal-content" class="space-y-4 text-text-main">
            <div class="grid grid-cols-2 gap-y-2 text-sm">
                <p class="text-secondary font-semibold">Transaction ID:</p><p class="text-text-main font-mono" id="modal-id">N/A</p>
                <p class="text-secondary font-semibold">Client:</p><p class="text-text-main" id="modal-client">N/A</p>
                <p class="text-secondary font-semibold">Service:</p><p class="text-text-main" id="modal-service">N/A</p>
                <p class="text-secondary font-semibold">Amount:</p><p class="text-text-main font-semibold" id="modal-amount">N/A</p>
                <p class="text-secondary font-semibold">Appointment Date:</p><p class="text-text-main" id="modal-due-date">N/A</p>
                <p class="text-secondary font-semibold">Payment Method:</p><p class="text-text-main" id="modal-payment-method">N/A</p>
            </div>
            
            <div class="mt-4 border-t border-border-color/50 pt-3">
                <p class="text-secondary font-semibold mb-1">Description / Notes:</p>
                <p class="text-text-main text-sm" id="modal-description">N/A</p>
            </div>
        </div>

        <div class="flex justify-between items-center pt-4 border-t border-border-color mt-4">
            <div class="flex items-center space-x-2">
                <p class="text-secondary font-display">Status:</p>
                <span id="modal-status" class="inline-block px-3 py-1 text-xs font-semibold rounded-full">Pending</span>
            </div>
            
            <button id="payNowButton" 
                    class="primary-button text-sm flex items-center bg-primary text-gray-900"
                    onclick="handlePayment(this.dataset.transactionId)">
                <span class="material-icons mr-2">payments</span>
                Mark as Paid
            </button>
        </div>
    </div>
</div>

<!-- 
==================================================================
SCRIPT LOADING
==================================================================
-->

<!-- 1. Include the settings modal (profile settings) -->
<?php include '../settings.php'; ?>

<!-- 2. Notification handling script (REQUIRED for the dynamic dropdown) -->
<script src="../../assets/js/notification.js"></script>

</body>
</html>