<?php
// --- START BACKEND LOGIC ---

// --- FIX: Start session early for staff-utils.php ---
session_start();

// --- Check for action parameter ---
if (!empty($_GET['action'])) {
    
    // --- Load Database Config ---
    require_once __DIR__ . '/../../config.php';

    // --- STAFF UTILITIES (REQUIRED for handling notifications) ---
    require_once __DIR__ . '/staff-utils.php'; 

    // --- GLOBAL ACTION ROUTER (For Notifications) ---
    // handle_notification_actions($pdo) will call json_response and exit if it handles the action.
    handle_notification_actions($pdo);
    // If the action wasn't a notification, the script continues here

    // ---------- Helper: Parse Timeframe params ----------
    function get_timeframe() {
        // --- UPDATE: Default to last 1 month if not specified. 'range' is now in months. ---
        $range_months = isset($_GET['range']) ? intval($_GET['range']) : 1;
        $start = $_GET['start'] ?? '';
        $end = $_GET['end'] ?? '';

        if ($start && $end) {
            // Custom Range
            return [
                'start' => date('Y-m-d', strtotime($start)),
                'end' => date('Y-m-d', strtotime($end))
            ];
        }
        // --- UPDATE: Predefined Range (by months) ---
        $endDate = date('Y-m-d');
        $startDate = date('Y-m-d', strtotime("-{$range_months} months", strtotime($endDate)));
        return [
            'start' => $startDate,
            'end' => $endDate
        ];
    }

    $action = $_GET['action'] ?? '';
    header('Content-Type: application/json');

    switch ($action) {
        case 'metrics':
            // Key metrics, timeframe support
            $tf = get_timeframe();
            $start = $tf['start'];
            $end = $tf['end'];

            // --- UPDATE: Define datetime range vars for clarity ---
            $start_datetime = $start . ' 00:00:00';
            $end_datetime = $end . ' 23:59:59';
            $params_datetime = ['start' => $start_datetime, 'end' => $end_datetime];

            // --- UPDATE: Combined query for revenue and bookings to improve performance ---
            $sql_orders = "SELECT
                                IFNULL(SUM(amount), 0) AS total_revenue,
                                COUNT(*) AS total_bookings
                           FROM orders
                           WHERE appointment_date BETWEEN :start AND :end";
            
            $stmt_orders = $pdo->prepare($sql_orders);
            $stmt_orders->execute($params_datetime);
            $order_metrics = $stmt_orders->fetch(PDO::FETCH_ASSOC);
            
            $total_revenue = (float)($order_metrics['total_revenue'] ?? 0);
            $total_bookings = (int)($order_metrics['total_bookings'] ?? 0);
            // --- END UPDATE ---

            $avg_booking_value = $total_bookings ? round($total_revenue / $total_bookings, 2) : 0;

            // Query for new clients (from users table)
            $stmt3 = $pdo->prepare("SELECT COUNT(*) FROM users WHERE created_at BETWEEN :start AND :end");
            // --- UPDATE: Use clear datetime vars ---
            $stmt3->execute($params_datetime);
            $new_clients = (int)$stmt3->fetchColumn();

            echo json_encode([
                "total_revenue" => $total_revenue,
                "total_bookings" => $total_bookings,
                "avg_booking_value" => $avg_booking_value,
                "new_clients" => $new_clients,
                "start" => $start,
                "end" => $end
            ]);
            break;

        case 'charts':
            // Chart data, timeframe support
            $tf = get_timeframe();
            $start = $tf['start'];
            $end = $tf['end'];

            // --- UPDATE: Define datetime range vars for clarity ---
            $start_datetime = $start . ' 00:00:00';
            $end_datetime = $end . ' 23:59:59';
            $params_datetime = ['start' => $start_datetime, 'end' => $end_datetime];

            // -- Bar chart: Monthly Revenue --
            $barSql = "SELECT DATE_FORMAT(appointment_date,'%b %Y') AS month, SUM(amount) AS revenue
                       FROM orders
                       WHERE appointment_date BETWEEN :start AND :end
                       GROUP BY DATE_FORMAT(appointment_date,'%Y-%m')
                       ORDER BY MIN(appointment_date)";
            $stmtBar = $pdo->prepare($barSql);
            // --- UPDATE: Use clear datetime vars ---
            $stmtBar->execute($params_datetime);
            $barData = $stmtBar->fetchAll(PDO::FETCH_ASSOC);

            // -- Line chart: New Clients by week --
            $lineSql = "SELECT WEEK(appointment_date) AS week, YEAR(appointment_date) AS year, COUNT(DISTINCT user_id) AS new_clients
                        FROM orders
                        WHERE appointment_date BETWEEN :start AND :end
                        GROUP BY year, week
                        ORDER BY year, week";
            
            $stmtLine = $pdo->prepare($lineSql);
            // --- UPDATE: Use clear datetime vars ---
            $stmtLine->execute($params_datetime);
            $lineData = $stmtLine->fetchAll(PDO::FETCH_ASSOC);

            $doughnutData = []; // Send empty array

            echo json_encode([
                "bar" => $barData,
                "line" => $lineData,
                "doughnut" => $doughnutData,
                "start" => $start,
                "end" => $end
            ]);
            break;
        
        // --- ADDED: Fallthrough for notifications handled by staff-utils ---
        case 'notifications':
        case 'mark_read':
        case 'mark_all_read': // Ensure this is not missed by PHP's handle_notification_actions()
            // These actions are handled by handle_notification_actions() above.
            break; 
            
        default:
            http_response_code(404);
            echo json_encode(['error' => 'Unknown action']);
            break;
    }
    
    // --- Stop script execution after sending JSON response ---
    exit;
}
// --- END BACKEND LOGIC ---

// --- START FRONTEND HTML ---
?>
<!DOCTYPE html>
<html lang="en" class="dark">
<head>
<meta charset="utf-8"/>
<meta content="width=device-width, initial-scale=1.0" name="viewport"/>
<title>Staff Reports Dashboard</title>
<link href="https://fonts.googleapis.com/css2?family=Orbitron:wght@400;500;700&display=swap" rel="stylesheet"/>
<link href="https://fonts.googleapis.com/icon?family=Material+Icons" rel="stylesheet"/>
<script src="https://cdn.tailwindcss.com?plugins=forms,typography"></script>
<script src="https://cdn.jsdelivr.net/npm/chart.js"></script>

<script src="https://cdnjs.cloudflare.com/ajax/libs/jspdf/2.5.1/jspdf.umd.min.js"></script> 
<script src="https://cdnjs.cloudflare.com/ajax/libs/jspdf-autotable/3.5.25/jspdf.plugin.autotable.min.js"></script>

<script>
    // --- 1. Hardcoded Tailwind Configuration ---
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
                    'border-color': 'rgba(0, 229, 255, 0.3)',
                }),
                backgroundColor: theme => ({
                    ...theme('colors'),
                    'bg-main': '#0a192f',
                    'bg-card': '#1a2a44',
                    'bg-light': '#2a3a54',
                }),
                textColor: theme => ({
                    ...theme('colors'),
                    'text-main': '#c9d1d9',
                    'primary': '#00e5ff',
                    'secondary': '#8899a8',
                })
            },
        },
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

    /* --- Modal & Dropdown Logic (Copied from history.php/payments.php) --- */
    function closeProfileDropdown() {
        const dropdown = document.getElementById('profile-dropdown');
        const arrow = document.getElementById('profile-arrow');
        if (dropdown && dropdown.classList.contains('opacity-100')) {
            dropdown.classList.remove('opacity-100', 'scale-100', 'pointer-events-auto');
            dropdown.classList.add('opacity-0', 'scale-95', 'pointer-events-none');
            if (arrow) arrow.classList.remove('rotate-180');
        }
    }
    
    function closeNotificationDropdown() {
        const dropdown = document.getElementById('notification-dropdown');
        if (dropdown && dropdown.classList.contains('opacity-100')) {
            dropdown.classList.remove('opacity-100', 'scale-100', 'pointer-events-auto');
            dropdown.classList.add('opacity-0', 'scale-95', 'pointer-events-none');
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
            closeNotificationDropdown(); 
            dropdown.classList.remove('opacity-0', 'scale-95', 'pointer-events-none');
            dropdown.classList.add('opacity-100', 'scale-100', 'pointer-events-auto');
            if (arrow) arrow.classList.add('rotate-180');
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
            // Load content when opening
            fetchNotifications(); 
            dropdown.classList.remove('opacity-0', 'scale-95', 'pointer-events-none');
            dropdown.classList.add('opacity-100', 'scale-100', 'pointer-events-auto');
        }
    }
    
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

    document.addEventListener('click', function(event) {
        const profileDropdown = document.getElementById('profile-dropdown');
        const profileButton = document.getElementById('profile-icon-button');
        const notificationDropdown = document.getElementById('notification-dropdown');
        const notificationButton = document.getElementById('notification-icon-button');

        if (profileDropdown && profileButton && !profileDropdown.contains(event.target) && !profileButton.contains(event.target)) {
            closeProfileDropdown();
        }
        if (notificationDropdown && notificationButton && !notificationDropdown.contains(event.target) && !notificationButton.contains(event.target)) {
            closeNotificationDropdown();
        }
    });

    // --- Sidebar/Menu Logic (Copied from history.php) ---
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
            if (href === currentPath || (href === 'reports.php' && currentPath === 'reports.php')) {
                link.classList.add('active');
            } else {
                link.classList.remove('active');
            }
        });
        
        // Handle the collapsible client menu state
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
    
    document.addEventListener('DOMContentLoaded', setActiveLink);


    /* --- Export Functionality (Reads from DOM) --- */
    
    function showMessageBox(title, content) {
        document.getElementById('message-box-title').textContent = title;
        document.getElementById('message-box-content').innerHTML = `<p>${content}</p>`;
        const modal = document.getElementById('messageBoxModal');
        modal.classList.remove('hidden'); 
        modal.classList.remove('opacity-0'); 
        modal.classList.add('flex'); 
        setTimeout(() => {
            modal.classList.add('opacity-100');
        }, 10);
    }

    function closeMessageBox() {
        const modal = document.getElementById('messageBoxModal');
        modal.classList.remove('opacity-100');
        modal.classList.add('opacity-0');
        setTimeout(() => modal.classList.add('hidden'), 300);
    }
    
    function generateCsvData() {
        const cleanValue = (id) => {
            const text = document.getElementById(id)?.textContent || 'N/A';
            // Remove currency symbol (₱), trim, and remove thousands separators (,)
            return text.replace(/[₱,]/g, '').trim();
        };

        const metrics = [
            ["Metric", "Value"],
            ["Total Revenue", cleanValue('key-total-revenue')],
            ["Total Bookings", cleanValue('key-total-bookings')],
            ["Avg Booking Value", cleanValue('key-avg-booking-value')],
            ["New Clients", cleanValue('key-new-clients')]
        ];
        let csvContent = "";
        metrics.forEach(row => {
            csvContent += row.join(",") + "\n";
        });
        return csvContent;
    }

    function generatePdfData(filename) {
        const { jsPDF } = window.jspdf;
        const doc = new jsPDF('p', 'mm', 'a4'); 
        const darkBg = [26, 42, 68]; 
        const primaryColor = [0, 229, 255]; 
        const textColorMain = [201, 209, 217]; 
        const textColorSecondary = [136, 153, 168]; 
        
        doc.setFillColor(darkBg[0], darkBg[1], darkBg[2]); 
        doc.rect(0, 0, 210, 30, 'F'); 
        doc.setFillColor(primaryColor[0], primaryColor[1], primaryColor[2]); 
        doc.rect(10, 10, 10, 10, 'F'); 
        doc.setFont('helvetica', 'bold');
        doc.setFontSize(18);
        doc.setTextColor(textColorMain[0], textColorMain[1], textColorMain[2]);
        doc.text("STAFF PORTAL - PERFORMANCE REPORT", 25, 17);
        doc.setFontSize(10);
        doc.setTextColor(textColorSecondary[0], textColorSecondary[1], textColorSecondary[2]);
        const rangeSelect = document.getElementById('report-range');
        const reportPeriod = rangeSelect ? rangeSelect.options[rangeSelect.selectedIndex].text : 'Selected Period';
        doc.text(`Report Period: ${reportPeriod}`, 25, 24);
        doc.setFontSize(14);
        doc.setTextColor(10, 25, 47); 
        doc.setFont('helvetica', 'bold');
        doc.text("Key Metrics Summary", 14, 45);
        doc.setFont('helvetica', 'normal');

        const cleanValue = (id) => {
            const text = document.getElementById(id)?.textContent || 'N/A';
            return text.replace(/[₱,]/g, '').trim();
        };

        const revenue = cleanValue('key-total-revenue');
        const bookings = cleanValue('key-total-bookings');
        const avgValue = cleanValue('key-avg-booking-value');
        const newClients = cleanValue('key-new-clients');
        
        const data = [
            ["Metric", "Value"],
            ["Total Revenue", `PHP ${revenue}`],
            ["Total Bookings", bookings],
            ["Avg. Booking Value", `PHP ${avgValue}`],
            ["New Clients", newClients]
        ];

        doc.autoTable({
            startY: 50,
            head: [data[0]],
            body: data.slice(1),
            theme: 'grid', 
            styles: { fontSize: 10, cellPadding: 3, textColor: [50, 50, 50] }, 
            headStyles: { 
                fillColor: primaryColor, 
                textColor: [0, 0, 0], 
                fontStyle: 'bold' 
            },
            bodyStyles: { 
                fillColor: [245, 245, 245], 
            },
            alternateRowStyles: { 
                fillColor: [255, 255, 255] 
            }
        });

        doc.setFontSize(8);
        doc.setTextColor(textColorSecondary[0], textColorSecondary[1], textColorSecondary[2]);
        doc.text(`Generated by Staff Portal on ${new Date().toLocaleString()}`, 10, 290, { align: 'left' });
        doc.save(filename);
    }

    function exportReport(format) {
        showMessageBox(
            'Exporting Report',
            `Initiating export to **${format.toUpperCase()}**. Please wait, generating file...` + 
            `<div class="mt-4 flex justify-center"><div class="animate-spin rounded-full h-8 w-8 border-b-2 border-primary"></div></div>`
        );

        setTimeout(() => {
            const filename = `staff_report_${new Date().toISOString().slice(0, 10).replace(/-/g, '')}.${format}`;
            try {
                if (format === 'csv') {
                    const csvContent = generateCsvData();
                    const blob = new Blob([csvContent], { type: 'text/csv;charset=utf-8;' });
                    const url = URL.createObjectURL(blob);
                    const link = document.createElement("a");
                    link.setAttribute("href", url);
                    link.setAttribute("download", filename);
                    document.body.appendChild(link);
                    link.click();
                    document.body.removeChild(link);
                } else if (format === 'pdf') {
                    generatePdfData(filename); 
                }
                closeMessageBox();
                showMessageBox(
                    'Export Complete',
                    `Your report has been successfully generated as a **${format.toUpperCase()}** file. Download started for <code>${filename}</code>.`
                );
            } catch (e) {
                closeMessageBox();
                showMessageBox(
                    'Export Error',
                    `Could not generate ${format.toUpperCase()}. Please check console for details.`,
                    'danger'
                );
                console.error(`Export Error for ${format.toUpperCase()}:`, e);
            }
        }, 1500);
    }

    // --- MODAL FUNCTIONS FOR CUSTOM RANGE ---
    
    function openCustomRangeModal(event) {
        if (event) event.preventDefault();
        
        const modal = document.getElementById('customRangeModal');
        if(window.customStart) {
            document.getElementById('custom-start-date').value = window.customStart;
        }
        if(window.customEnd) {
            document.getElementById('custom-end-date').value = window.customEnd;
        }
        
        modal.classList.remove('hidden');
        modal.classList.add('flex', 'opacity-0'); 
        setTimeout(() => {
            modal.classList.remove('opacity-0'); 
            modal.classList.add('opacity-100');
        }, 10);
    }

    function closeCustomRangeModal() {
        const modal = document.getElementById('customRangeModal');
        modal.classList.remove('opacity-100');
        modal.classList.add('opacity-0');
        setTimeout(() => modal.classList.add('hidden'), 300);
    }

    function applyCustomRange() {
        const startDate = document.getElementById('custom-start-date').value;
        const endDate = document.getElementById('custom-end-date').value;

        if (!startDate || !endDate) {
            showMessageBox('Input Error', 'Please select both a start and end date.');
            return;
        }
        if (new Date(startDate) > new Date(endDate)) {
            showMessageBox('Input Error', 'Start date cannot be after the end date.');
            return;
        }

        window.customStart = startDate;
        window.customEnd = endDate;

        const select = document.getElementById('report-range');
        const customOption = document.getElementById('custom-range-option');
        customOption.textContent = `${startDate} to ${endDate}`;
        customOption.style.display = 'block'; 
        select.value = 'custom'; 

        if (typeof fetchAndRefreshReports === 'function') {
            fetchAndRefreshReports();
        } else {
            console.error('fetchAndRefreshReports function not found.');
        }

        closeCustomRangeModal();
    }
    
    // --- NOTIFICATION LOGIC (NEW: Adapted from clients.php) ---
    async function markAllAsRead() {
        const button = document.getElementById('mark-all-read-button');
        const originalText = button.textContent;
        button.disabled = true;
        button.textContent = 'Marking...';
        
        try {
            // Use this page's PHP file path
            const res = await fetch('reports.php?action=mark_all_read', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({})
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
            button.textContent = originalText;
            button.disabled = false;
        }
    }

    async function fetchNotifications() {
        try {
            const res = await fetch('reports.php?action=notifications'); 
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
                    
                    fetch('reports.php?action=mark_read', {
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
    
    // --- END NOTIFICATION LOGIC ---


</script>

<!-- START MERGED reports.js CONTENT -->
<script defer>
// File: assets/js/staff/reports.js (Merged into reports.php)

function getSelectedTimeframe() {
    const select = document.getElementById('report-range');
    let params = {};
    if (!select) {
        // --- UPDATE: Default to 1 month ---
        params.range = 1;
        return params;
    }
    
    const selectedValue = select.value;

    if (selectedValue === 'custom') {
        if (window.customStart && window.customEnd) {
            params.start = window.customStart;
            params.end = window.customEnd;
        } else {
            // --- UPDATE: Default to 1 month ---
            params.range = 1; 
        }
    } else {
        // --- UPDATE: Change to month-based values ---
        switch (selectedValue) {
            case 'Last 3 Months': 
                params.range = 3; 
                break;
            case 'Last 6 Months': 
                params.range = 6; 
                break;
            case 'Last 1 Month': 
            default: 
                params.range = 1;
        }
    }
    
    return params;
}

async function updateKeyMetrics() {
    const params = getSelectedTimeframe();
    const query = new URLSearchParams({action:'metrics', ...params});
    
    if (!params.range && !(params.start && params.end)) {
        console.warn("Skipping key metrics fetch: No valid timeframe.");
        return;
    }
    
    try {
        const res = await fetch(`reports.php?${query.toString()}`);
        if (!res.ok) {
            throw new Error(`Network response was not ok: ${res.statusText}`);
        }
        const data = await res.json();
        
        document.getElementById('key-total-revenue').textContent = '₱' + data.total_revenue.toLocaleString(undefined, {minimumFractionDigits: 2, maximumFractionDigits: 2});
        document.getElementById('key-total-bookings').textContent = data.total_bookings;
        document.getElementById('key-avg-booking-value').textContent = '₱' + data.avg_booking_value.toLocaleString(undefined, {minimumFractionDigits: 2, maximumFractionDigits: 2});
        document.getElementById('key-new-clients').textContent = data.new_clients;

    } catch (error) {
        console.error('Failed to fetch key metrics:', error);
        document.getElementById('key-total-revenue').textContent = 'Error';
        document.getElementById('key-total-bookings').textContent = 'Error';
        document.getElementById('key-avg-booking-value').textContent = 'Error';
        document.getElementById('key-new-clients').textContent = 'Error';
    }
}

function renderChart(canvasId, chartType, chartData, chartOptions) {
    const ctx = document.getElementById(canvasId)?.getContext('2d');
    if (!ctx) {
        console.error(`Canvas context not found for ${canvasId}`);
        return;
    }
    
    if (window.reportCharts === undefined) window.reportCharts = {};

    if (window.reportCharts[canvasId]) {
        window.reportCharts[canvasId].destroy();
    }
    
    window.reportCharts[canvasId] = new Chart(ctx, {
        type: chartType, 
        data: chartData, 
        options: {
            ...chartOptions,
            plugins: {
                ...chartOptions.plugins,
                legend: {
                    ...chartOptions.plugins?.legend,
                    labels: {
                        color: '#8899a8' // text-secondary
                    }
                }
            }
        }
    });
}

async function updateCharts() {
    const params = getSelectedTimeframe();
    const query = new URLSearchParams({action:'charts', ...params});

    if (!params.range && !(params.start && params.end)) {
        console.warn("Skipping charts fetch: No valid timeframe.");
        return;
    }
    
    try {
        const res = await fetch(`reports.php?${query.toString()}`);
        if (!res.ok) {
            throw new Error(`Network response was not ok: ${res.statusText}`);
        }
        const data = await res.json();

        // --- Bar chart - Monthly Revenue ---
        const barData = {
            labels: data.bar.map(row => row.month),
            datasets: [{
                label: 'Revenue (₱)',
                data: data.bar.map(row => row.revenue),
                backgroundColor: '#00e5ff',
                borderColor: '#00e5ff'
            }]
        };
        renderChart('monthlyRevenueChart', 'bar', barData, {
            responsive:true, maintainAspectRatio:false,
            scales: {
                x: {ticks:{color:'#8899a8'}, grid: {color:'rgba(0,229,255,0.3)'}},
                y: {ticks:{color:'#8899a8'}, grid: {color:'rgba(0,229,255,0.3)'}, beginAtZero:true}
            }
        });

        // --- Line chart - New Clients ---
        let lineLabels = data.line.map(row => `W${row.week} ${row.year}`);
        let lineValues = data.line.map(row => row.new_clients);
        let lineLabel = "New Clients (Weekly)";
        
        const lineData = {
            labels: lineLabels,
            datasets: [{
                label: lineLabel,
                data: lineValues,
                borderColor: '#00e5ff',
                backgroundColor: 'rgba(0,229,255,0.1)',
                tension:0.3,
                fill: true
            }]
        };
        renderChart('clientGrowthChart', 'line', lineData, {
            responsive:true, maintainAspectRatio:false,
            scales: {
                x: {ticks:{color:'#8899a8'}, grid: {color:'rgba(0,229,255,0.3)'}},
                y: {ticks:{color:'#8899a8'}, grid: {color:'rgba(0,229,255,0.3)'}, beginAtZero:true}
            }
        });

    } catch (error) {
        console.error('Failed to fetch chart data:', error);
    }
}

function fetchAndRefreshReports() {
    console.log("Refreshing reports...");
    const params = getSelectedTimeframe(); 
            
    if (params.range || (params.start && params.end)) {
        updateKeyMetrics();
        updateCharts();
    } else {
        console.log("Skipping refresh: No valid timeframe selected.");
    }
}

function handleTimeframeChange() {
    const select = document.getElementById('report-range');
    const customOption = document.getElementById('custom-range-option');

    if (select.value !== 'custom') {
        window.customStart = undefined;
        window.customEnd = undefined;
        customOption.style.display = 'none';
        customOption.textContent = 'Custom Range';
    }
    
    fetchAndRefreshReports();
}

document.addEventListener('DOMContentLoaded', function() {
    fetchAndRefreshReports();
    fetchNotifications(); // Initial fetch for notifications
    
    const rangeSelect = document.getElementById('report-range');
    if (rangeSelect) {
        rangeSelect.addEventListener('change', handleTimeframeChange);
    } else {
        console.error('Report range select not found');
    }
});
</script>
<!-- END MERGED reports.js CONTENT -->


<style>
    /* CSS Variables */
    .dark {
        --bg-main: #0a192f;
        --bg-card: #1a2a44;
        --border-color: rgba(0, 229, 255, 0.3);
        --text-main: #c9d1d9;
        --text-secondary: #8899a8;
        --primary: #00e5ff;
        --success: #10b981; 
        --warning: #f59e0b; 
        --danger: #ef4444; 
    }
    .dashboard-container {
        height: 100vh;
        overflow-y: auto;
    }
    .chart-container {
        height: 300px; 
    }
    
    /* Fix for date picker icon */
    input[type="date"]::-webkit-calendar-picker-indicator {
        filter: invert(1);
    }
    .collapse-transition {
        transition: height 300ms ease-in-out, opacity 300ms ease-in-out;
        overflow: hidden;
    }
</style>
</head>
<body class="bg-bg-main font-body text-text-main antialiased dashboard-container">

<div class="flex">
    <aside class="w-64 fixed top-0 left-0 h-full bg-bg-card border-r border-border-color p-4 flex flex-col z-30">
        <div class="text-2xl font-display text-primary mb-8 border-b border-border-color pb-4">
            Staff Portal
        </div>
        <nav class="space-y-2 flex-grow">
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
            
            <a href="payments.php" class="flex items-center sidebar-link p-3">
                <span class="material-icons mr-3 text-lg">payments</span>
                Payments
            </a>
            <a href="reports.php" class="flex items-center sidebar-link active p-3">
                <span class="material-icons mr-3 text-lg">assessment</span>
                Reports
            </a>
        </nav>
        
        <div class="mt-8 text-center border-t border-border-color pt-4">
            <p class="text-sm text-secondary">V 1.2.0</p>
        </div>
    </aside>

    <div class="flex-1 ml-64 p-8">
        <header class="flex justify-between items-center pb-6 border-b border-border-color/50 mb-8">
            <h1 class="text-3xl font-display text-primary">Performance Reports</h1>
            
            <div class="flex items-center space-x-4">
                
                <!-- Dynamic Notification Dropdown (Now relies on staff-utils and notification.js) -->
                <div class="relative">
                    <button id="notification-icon-button" onclick="toggleNotificationDropdown(event)" class="relative p-2 rounded-full bg-bg-light hover:bg-bg-light/75 transition duration-150 text-text-main hover:text-primary">
                        <span class="material-icons">notifications</span>
                        <!-- notification.js will populate this count/badge -->
                        <span id="notification-count" class="hidden absolute top-0 right-0 inline-flex items-center justify-center w-5 h-5 text-xs font-bold leading-none text-gray-900 transform translate-x-1/2 -translate-y-1/2 bg-primary rounded-full ring-2 ring-bg-main">0</span>
                    </button>

                    <div id="notification-dropdown" class="absolute right-0 mt-2 w-72 bg-bg-main border border-border-color rounded-lg shadow-xl py-2 z-50 transform origin-top-right transition-all duration-200 opacity-0 scale-95 pointer-events-none">
                        <!-- Header Text (Updated by JS) -->
                        <div class="px-4 py-2 text-sm font-semibold text-primary border-b border-border-color/50">Notifications (...)</div>
                        
                        <!-- DYNAMIC LIST CONTAINER -->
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

                <!-- Profile Dropdown -->
                <div class="relative">
                    <button id="profile-icon-button" onclick="toggleProfileDropdown(event)" class="flex items-center p-2 rounded-full bg-bg-light hover:bg-bg-light/75 transition duration-1G0">
                        <img src="https://placehold.co/32x32/0a192f/00e5ff?text=S" onerror="this.onerror=null; this.src='https://placehold.co/32x32/0a192f/00e5ff?text=S';" alt="Staff Profile" class="w-8 h-8 rounded-full border-2 border-primary">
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

        <main>
            <div class="flex justify-between items-center mb-6 card p-4">
                <div class="flex items-center space-x-4">
                    <label for="report-range" class="text-secondary font-display">Timeframe:</label>
                    <select id="report-range" onchange="handleTimeframeChange()" class="p-2 bg-bg-light border border-border-color rounded-lg focus:ring-primary focus:border-primary">
                        <!-- --- UPDATE: Month-based options --- -->
                        <option selected>Last 1 Month</option>
                        <option>Last 3 Months</option>
                        <option>Last 6 Months</option>
                        <option value="custom" id="custom-range-option" style="display: none;" disabled>Custom Range</option>
                    </select>
                    <button onclick="openCustomRangeModal(event)" class="secondary-button text-sm py-2 px-3 flex items-center">
                        <span class="material-icons mr-1 text-sm">date_range</span>
                        Custom
                    </button>
                </div>
                <div class="flex space-x-3">
                    <button id="exportPdfButton" class="secondary-button text-sm flex items-center" onclick="exportReport('pdf')">
                        <span class="material-icons mr-2">picture_as_pdf</span>
                        Export to PDF
                    </button>
                    <button id="exportCsvButton" class="secondary-button text-sm flex items-center" onclick="exportReport('csv')">
                        <span class="material-icons mr-2">download</span>
                        Export to CSV
                    </button>
                </div>
            </div>
            
            <div class="grid grid-cols-1 lg:grid-cols-2 xl:grid-cols-2 gap-6">
                <!-- Monthly Revenue Chart -->
                <div class="card p-6">
                    <div class="chart-container">
                        <canvas id="monthlyRevenueChart"></canvas>
                    </div>
                </div>

                <!-- Client Growth Chart -->
                <div class="card p-6">
                    <div class="chart-container">
                        <canvas id="clientGrowthChart"></canvas>
                    </div>
                </div>
            </div>

            <div class="mt-8">
                <h2 class="text-xl font-display text-text-main mb-4 border-b border-border-color/50 pb-2">Key Metrics Summary</h2>
                <div class="card p-6">
                    <div class="grid grid-cols-2 md:grid-cols-4 gap-6 text-center">
                        <div class="border-r border-border-color/50 pr-6">
                            <p class="text-secondary text-sm mb-1">Total Revenue</p>
                            <p id="key-total-revenue" class="text-primary text-2xl font-display font-bold">...</p>
                        </div>
                        <div class="border-r border-border-color/50 pr-6">
                            <p class="text-secondary text-sm mb-1">Total Bookings</p>
                            <p id="key-total-bookings" class="text-primary text-2xl font-display font-bold">...</p>
                        </div>
                        <div class="border-r border-border-color/50 pr-6">
                            <p class="text-secondary text-sm mb-1">Avg. Booking Value</p>
                            <p id="key-avg-booking-value" class="text-primary text-2xl font-display font-bold">...</p>
                        </div>
                        <div>
                            <p class="text-secondary text-sm mb-1">New Clients</p>
                            <p id="key-new-clients" class="text-primary text-2xl font-display font-bold">...</p>
                        </div>
                    </div>
                </div>
            </div>
            
        </main>
    </div>
</div>

<!-- This modal is for page-specific messages (like export status) -->
<div id="messageBoxModal" class="fixed inset-0 bg-black/75 z-[110] hidden items-center justify-center transition-opacity duration-300 opacity-0" onclick="closeMessageBox()">
    <div class="card w-full max-w-sm mx-4 p-6 transform transition-all duration-300 scale-90" onclick="event.stopPropagation()">
        <div class="flex justify-between items-center border-b border-border-color pb-3 mb-4">
            <h3 class="text-xl font-display text-primary" id="message-box-title">Message</h3>
            <button onclick="closeMessageBox()" class="text-text-main hover:text-red-400">
                <span class="material-icons">close</span>
            </button>
        </div>
        <div id="message-box-content" class="space-y-4 text-text-main">
            <p>This is a custom message.</p>
        </div>
        <div class="mt-6 text-right">
            <button onclick="closeMessageBox()" class="secondary-button">Close</button>
        </div>
    </div>
</div>

<!-- This modal is for the custom date range picker -->
<div id="customRangeModal" class="fixed inset-0 bg-black/75 z-[100] hidden items-center justify-center transition-opacity duration-300 opacity-0" onclick="closeCustomRangeModal()">
    <div class="card w-full max-w-md mx-4 p-6 transform transition-all duration-300 scale-90" onclick="event.stopPropagation()">
        <div class="flex justify-between items-center border-b border-border-color pb-3 mb-4">
            <h3 class="text-xl font-display text-primary">Select Custom Date Range</h3>
            <button onclick="closeCustomRangeModal()" class="text-text-main hover:text-red-400">
                <span class="material-icons">close</span>
            </button>
        </div>
        
        <div class="space-y-4">
            <div>
                <label for="custom-start-date" class="block text-secondary text-sm mb-2">Start Date</label>
                <input type="date" id="custom-start-date" name="custom-start-date" class="w-full p-2 bg-bg-main border border-border-color rounded-lg focus:ring-primary focus:border-primary text-text-main" style="color-scheme: dark;">
            </div>
            <div>
                <label for="custom-end-date" class="block text-secondary text-sm mb-2">End Date</label>
                <input type="date" id="custom-end-date" name="custom-end-date" class="w-full p-2 bg-bg-main border border-border-color rounded-lg focus:ring-primary focus:border-primary text-text-main" style="color-scheme: dark;">
            </div>
        </div>

        <div class="mt-6 flex justify-end space-x-3">
            <button onclick="closeCustomRangeModal()" class="secondary-button">Cancel</button>
            <button onclick="applyCustomRange()" class="primary-button">Apply Range</button>
        </div>
    </div>
</div>

<!-- 
==================================================================
SCRIPT LOADING
==================================================================
-->

<!-- 1. The global settings modal is included here. -->
<?php include '../settings.php'; ?>

<!-- 2. Notification handling script (REQUIRED for the dynamic dropdown) -->
<script src="../../assets/js/notification.js"></script>

</body>
</html>