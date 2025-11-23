<?php
// --- START BACKEND LOGIC ---

// Check if this is an AJAX request for data
if (isset($_GET['action']) || isset($_POST['action'])) {
    
    // Set headers for JSON response
    header('Content-Type: application/json');
    ini_set('display_errors', 0); // Keep errors off for JSON output
    
    // Include the database configuration
    require_once __DIR__ . '/../../config.php'; 

    // --- FIX: Robust Session Start ---
    if (session_status() === PHP_SESSION_NONE && !headers_sent()) {
        session_start();
    }
    
    $response = ['status' => 'error', 'message' => 'Invalid request'];

    try {
        $action = $_REQUEST['action']; // Use REQUEST to catch GET and POST

        // --- NEW: ACTION FOR PROFILE SYNC (Copied from staff.php) ---
        if ($action == 'get_profile') {
            $user_id = $_SESSION['user_id'] ?? null;
            if (!$user_id) {
                http_response_code(401);
                echo json_encode(['status' => 'error', 'message' => 'User not authenticated.']);
                exit;
            }
            
            $stmt = $pdo->prepare("SELECT email, fullname, preferences FROM users WHERE id = ?");
            $stmt->execute([$user_id]);
            $user = $stmt->fetch(PDO::FETCH_ASSOC);
            
            if ($user) {
                $user['preferences'] = json_decode($user['preferences'], true) ?? [];
                $user['preferences']['isDarkMode'] = true; // Force dark mode preference for consistency
                echo json_encode(['status' => 'success', 'data' => $user]);
            } else {
                http_response_code(404);
                echo json_encode(['status' => 'error', 'message' => 'User not found.']);
            }
            exit;
        }
        // --- END NEW ACTION ---

        
        if ($action == 'get_orders') {
            // --- 1. Get All Orders ---
            // Joining with 'users' table to get the client's name
            $stmt = $pdo->query("
                SELECT 
                    o.id, 
                    o.user_id, 
                    u.fullname AS client_name,
                    o.is_tyre,
                    o.item_id,
                    o.amount,
                    o.appointment_date,
                    o.status,
                    o.created_at,
                    o.notes,
                    o.vehicle_type,
                    o.car_model,
                    o.plate_number,
                    o.service,
                    o.assigned_staff_id,
                    s.fullname AS assigned_staff_name
                FROM orders o
                JOIN users u ON o.user_id = u.id
                LEFT JOIN users s ON o.assigned_staff_id = s.id
                WHERE MONTH(o.created_at) = MONTH(CURRENT_DATE())
                  AND YEAR(o.created_at) = YEAR(CURRENT_DATE())
                ORDER BY o.created_at DESC
            ");
            
            $orders = $stmt->fetchAll(PDO::FETCH_ASSOC);
            
            // We also need to get the item/service title
            $orders_with_details = [];
            foreach ($orders as $order) {
                
                // *** UPDATED: Improved logic to check item_id, then fallback to service column ***
                if (!empty($order['item_id'])) { // Check if item_id is not null, 0, or empty
                    if ($order['is_tyre']) {
                        $stmt_tyre = $pdo->prepare("SELECT title, brand FROM tyres WHERE id = ?");
                        $stmt_tyre->execute([$order['item_id']]);
                        $item = $stmt_tyre->fetch(PDO::FETCH_ASSOC);
                        $order['service_type'] = $item ? $item['brand'] . ' ' . $item['title'] : 'Unknown Tyre';
                    } else {
                        $stmt_service = $pdo->prepare("SELECT title FROM services WHERE id = ?");
                        $stmt_service->execute([$order['item_id']]);
                        $item = $stmt_service->fetch(PDO::FETCH_ASSOC);
                        $order['service_type'] = $item ? $item['title'] : 'Unknown Service';
                    }
                } elseif (!empty($order['service'])) { // Fallback to the 'service' text column
                     $order['service_type'] = $order['service'];
                } else { // If both are empty
                     $order['service_type'] = 'N/A';
                }
                
                $orders_with_details[] = $order;
            }

            $response = [
                'status' => 'success',
                'data' => $orders_with_details
            ];
        } 
        
        elseif ($action == 'get_staff') {
            // --- 2. Get all staff members (users with role 'staff') ---
            $stmt = $pdo->query("
                SELECT 
                    id, 
                    fullname,
                    email
                FROM users 
                WHERE role = 'staff'
                ORDER BY fullname ASC
            ");
            
            $staff = $stmt->fetchAll(PDO::FETCH_ASSOC);

            $response = [
                'status' => 'success',
                'data' => $staff
            ];
        } 
        
        elseif ($action == 'assign_staff') {
            // --- 3. Assign Staff to Order ---
            $orderId = $_POST['order_id'] ?? null;
            $staffId = $_POST['staff_id'] ?? null;
            $startDate = $_POST['start_date'] ?? null;
            $startTime = $_POST['start_time'] ?? null;

            if ($orderId && $staffId && $startDate && $startTime) {
                $appointmentDateTime = $startDate . ' ' . $startTime . ':00'; // Combine date and time

                $stmt = $pdo->prepare("
                    UPDATE orders 
                    SET 
                        assigned_staff_id = ?, 
                        appointment_date = ?, 
                        status = 'in-progress'
                    WHERE id = ?
                ");

                if ($stmt->execute([$staffId, $appointmentDateTime, $orderId])) {
                    $response = [
                        'status' => 'success',
                        'message' => "Order WO#{$orderId} assigned and marked 'In Progress'."
                    ];
                } else {
                    $response['message'] = 'Failed to execute database update.';
                }

            } else {
                $response['message'] = 'Missing required parameters for assignment.';
            }
        }
        // Add other actions (e.g., 'update_order_status') here...

    } catch (PDOException $e) {
        $response['message'] = 'Database error: ' . $e->getMessage();
    }

    // Echo the JSON response and stop script execution
    echo json_encode($response);
    die; // or exit; - This is crucial to prevent the HTML below from being sent
}

// --- END BACKEND LOGIC ---
// If it's not an action request, the script continues and renders the HTML page.

// --- PHP Variable Injection for Absolute Path (Copied from staff.php/dashboard.php) ---
$notification_endpoint = './notification.php?action=get_notifications';
if (isset($_SERVER['REQUEST_URI'])) {
    $uri_parts = explode('/', trim($_SERVER['REQUEST_URI'], '/'));
    // If the last part is the filename, remove it to get the directory path
    if (end($uri_parts) === 'orders.php') {
        array_pop($uri_parts);
    }
    // Reconstruct the path and append the notification file name
    $base_dir = implode('/', $uri_parts);
    // Assuming notification.php is in the same directory as orders.php
    $notification_endpoint = '/' . trim($base_dir, '/') . '/notification.php?action=get_notifications';
}
?>
<!DOCTYPE html>
<html lang="en" class="dark">
<head>
<meta charset="utf-8"/>
<meta content="width=device-width, initial-scale=1.0" name="viewport"/>
<title>Manager Work Orders Dashboard</title>
<link href="../../assets/css/global.css" rel="stylesheet"/>
<link href="https://fonts.googleapis.com/css2?family=Orbitron:wght@400;500;700&display=swap" rel="stylesheet"/>
<link href="https://fonts.googleapis.com/icon?family=Material+Icons" rel="stylesheet"/>
<script src="https://cdn.tailwindcss.com?plugins=forms,typography"></script>
<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.0/dist/chart.umd.min.js"></script>
<script>
    // --- JAVASCRIPT PATH VARIABLE INJECTION ---
    const NOTIFICATION_ENDPOINT_URL = '<?php echo $notification_endpoint; ?>'; 

    // Minimal Tailwind config from staff dashboard - MUST BE INCLUDED
    tailwind.config = {
        darkMode: "class",
        theme: {
            extend: {
                colors: {
                    'primary': '#00e5ff',
                    'success': '#10b981',
                    'danger': '#ef4444',
                    'warning': '#f59e0b',
                    'info': '#3b82f6', // Added for notifications
                },
                fontFamily: {
                    display: ['Orbitron', 'sans-serif'],
                    body: ['Roboto', 'sans-serif'],
                },
                boxShadow: {
                    'glow-primary': '0 0 10px 2px rgba(0, 229, 255, 0.5)',
                    'glow-primary-hover': '0 0 15px 5px rgba(0, 229, 255, 0.7)',
                    'glow-danger': '0 0 10px 2px rgba(239, 68, 68, 0.5)', // Added for notification badge
                    'glow-danger-hover': '0 0 15px 5px rgba(239, 68, 68, 0.7)', // Added for notification badge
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
                    '.table-header': {
                        padding: theme('spacing.4'),
                        fontWeight: theme('fontWeight.bold'),
                        textTransform: 'uppercase',
                        letterSpacing: theme('letterSpacing.wider'),
                        color: theme('textColor.primary'),
                        borderBottom: `2px solid ${theme('borderColor.border-color')}`,
                        fontSize: '0.75rem', /* text-xs */
                    }
                });
            }
        ],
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
    .status-badge {
        display: inline-block;
        padding: 0.25rem 0.75rem;
        border-radius: 9999px; /* full */
        font-size: 0.75rem; /* text-xs */
        font-weight: 700; /* font-bold */
        text-transform: uppercase;
        letter-spacing: 0.05em; /* tracking-wider */
    }
    .status-badge.complete {
        background-color: rgba(0, 229, 255, 0.1); /* primary/10 */
        color: #00e5ff; /* primary */
        border: 1px solid rgba(0, 229, 255, 0.5);
    }
    .status-badge.pending {
        background-color: rgba(239, 68, 68, 0.1); /* danger/10 */
        color: #ef4444; /* danger */
        border: 1px solid rgba(239, 68, 68, 0.5);
    }
    .status-badge.in-progress {
        background-color: rgba(16, 185, 129, 0.1); /* success/10 */
        color: #10b981; /* success */
        border: 1px solid rgba(16, 185, 129, 0.5);
    }
    .status-badge.on-hold {
        background-color: rgba(245, 158, 11, 0.1); /* warning/10 */
        color: #f59e0b; /* warning */
        border: 1px solid rgba(245, 158, 11, 0.5);
    }
    /* New style for CANCELLED status */
    .status-badge.cancelled {
        background-color: rgba(140, 140, 140, 0.1); /* Light Gray/10 */
        color: #8899a8; /* secondary text color for subtle finality */
        border: 1px solid rgba(140, 140, 140, 0.5);
    }
    /* Animation for custom messages (from staff.php) */
    @keyframes slide-in {
        from { transform: translateY(100%); opacity: 0; }
        to { transform: translateY(0); opacity: 1; }
    }
    @keyframes slide-out {
        from { transform: translateY(0); opacity: 1; }
        to { transform: translateY(100%); opacity: 0; }
    }
    .animate-slide-in {
        animation: slide-in 0.3s forwards;
    }
    .animate-slide-out {
        animation: slide-out 0.3s forwards;
    }
</style>
</head>
<body class="bg-bg-main font-body text-text-main antialiased dashboard-container">

<div id="custom-message-container" class="fixed bottom-4 right-4 z-[9999] space-y-2">
</div>

<div class="flex">
    <!-- Sidebar -->
    <aside class="w-64 fixed top-0 left-0 h-full bg-bg-card border-r border-border-color p-4 flex flex-col z-30">
        <div class="text-2xl font-display text-primary mb-8 border-b border-border-color pb-4">
            Manager Portal
        </div>
        <nav class="space-y-2 flex-grow">
            <a href="dashboard.php" class="flex items-center sidebar-link p-3">
                <span class="material-icons mr-3 text-lg">dashboard</span>
                Dashboard
            </a>
            <a href="staff.php" class="flex items-center sidebar-link p-3">
                <span class="material-icons mr-3 text-lg">group</span>
                Staff
            </a>
            <a href="orders.php" class="flex items-center sidebar-link active p-3">
                <span class="material-icons mr-3 text-lg">build</span>
                Orders
            </a>
            <a href="inventory.php" class="flex items-center sidebar-link p-3">
                <span class="material-icons mr-3 text-lg">inventory_2</span>
                Inventory
            </a>
            <a href="payments.php" class="flex items-center sidebar-link p-3">
                <span class="material-icons mr-3 text-lg">payments</span>
                Payments
            </a>
            <a href="reports.php" class="flex items-center sidebar-link p-3">
                <span class="material-icons mr-3 text-lg">analytics</span>
                Reports
            </a>
        </nav>
        
        <div class="mt-8 text-center border-t border-border-color pt-4">
            <p class="text-sm text-secondary">V 1.2.0</p>
        </div>
    </aside>

    <!-- Main Content -->
    <div class="flex-1 ml-64 p-8">
        <!-- ================================================================= -->
        <!-- START: HEADER (Copied from staff.php/dashboard.php)               -->
        <!-- ================================================================= -->
        <header class="flex justify-between items-center pb-6 border-b border-border-color/50 mb-8">
            <h1 class="text-3xl font-display text-primary">Work Order Management</h1>
            <div class="flex items-center space-x-4">
                <div class="relative">
                    <button id="notification-icon-button" onclick="toggleNotificationDropdown(event)" class="relative p-2 rounded-full bg-bg-light hover:bg-bg-light/75 transition duration-150 text-text-main hover:text-primary">
                        <span class="material-icons">notifications</span>
                        <!-- Notification Count (Updated by JS) -->
                        <span id="notification-count" class="absolute top-0 right-0 inline-flex items-center justify-center w-5 h-5 text-xs font-bold leading-none text-gray-900 transform translate-x-1/2 -translate-y-1/2 bg-danger rounded-full ring-2 ring-bg-main hidden">...</span>
                    </button>
                    <!-- Notification Dropdown -->
                    <div id="notification-dropdown" class="absolute right-0 mt-2 w-72 bg-bg-main border border-border-color rounded-lg shadow-xl py-2 z-50 transform origin-top-right transition-all duration-200 opacity-0 scale-95 pointer-events-none">
                        <div id="notification-dropdown-header" class="px-4 py-2 text-sm font-semibold text-primary border-b border-border-color/50">Notifications (...)</div>
                        
                        <!-- DYNAMIC LIST CONTAINER -->
                        <div id="notification-dropdown-list">
                            <div class="px-4 py-3 text-sm text-secondary">Loading...</div>
                        </div>
                        
                        <a href="orders.php" class="block text-center text-xs text-primary py-2 hover:underline">View All Orders & Inventory</a>
                    </div>
                </div>
                <div class="relative">
                    <button id="profile-icon-button" onclick="toggleProfileDropdown(event)" class="flex items-center p-2 rounded-full bg-bg-light hover:bg-bg-light/75 transition duration-150">
                        <img id="dashboard-user-avatar" 
                             src="https://placehold.co/32x32/0a192f/00e5ff?text=M" 
                             onerror="this.onerror=null; this.src='https://placehold.co/32x32/0a192f/00e5ff?text=M';" 
                             alt="Manager Profile" 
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
        <!-- ================================================================= -->
        <!-- END: HEADER                                                       -->
        <!-- ================================================================= -->

        <main>
            <!-- Card Summary Section (Implementing the two-card layout) -->
            <div class="grid grid-cols-1 lg:grid-cols-2 gap-6 mb-8">
                <!-- Card 1: New Orders (Unassigned) - Reusing 'card' class for styling -->
                <div class="card p-6">
                    <div class="flex items-center justify-between mb-4">
                        <h3 class="text-xl font-bold text-text-main">New Orders</h3>
                        <!-- Initial count placeholder -->
                        <span id="new-orders-count" class="text-3xl font-display text-danger">...</span> 
                    </div>
                    <p class="text-sm text-secondary mb-4">Orders that have been booked but are currently unassigned.</p>
                    <button id="view-new-orders-button" onclick="openNewOrdersModal()" class="w-full text-primary border border-primary font-bold py-2 px-4 rounded-xl flex items-center justify-center gap-2 hover:bg-bg-light/50 transition-colors shadow-glow-primary">
                        <span class="material-icons text-lg">add_task</span>
                        View New Orders
                    </button>
                </div>

                <!-- Card 2: Orders Awaiting Assignment / In Progress -->
                <div class="card p-6">
                    <div class="flex items-center justify-between mb-4">
                        <h3 class="text-xl font-bold text-text-main">Orders In Progress</h3>
                        <!-- Hardcoded value removed, using ID for dynamic update -->
                        <span id="in-progress-count" class="text-3xl font-display text-primary">...</span>
                    </div>
                    <p class="text-sm text-secondary mb-4">Orders that are actively being worked on or are on hold.</p>
                    <button onclick="openWorkflowModal()" class="primary-button w-full flex items-center justify-center gap-2">
                        <span class="material-icons text-lg">tune</span>
                        Monitor Work Flow
                    </button>
                </div>
            </div>

            <!-- Filter/Search Bar & Table Container (Implementing the new filter/search layout) -->
            <div class="card p-0 overflow-hidden">
                <div class="p-4 flex flex-wrap items-center justify-between gap-4 border-b border-border-color/50">
                    <div class="flex items-center space-x-4">
                        <!-- Search Input: Reusing existing ID and styles -->
                        <input type="text" id="order-search" placeholder="Search by WO ID, Client, or Service..." class="w-72 p-3 rounded-xl bg-bg-light/50 border border-border-color text-text-main focus:ring-primary focus:border-primary transition duration-150"/>

                        <!-- Status Filter Dropdown: Reusing existing ID and styles -->
                        <select id="status-filter" class="w-48 p-3 rounded-xl bg-bg-light/50 border border-border-color text-text-main focus:ring-primary focus:border-primary transition duration-150">
                            <option value="all">All Statuses</option>
                            <option value="pending">Pending</option>
                            <option value="in-progress">In Progress</option>
                            <option value="on-hold">On Hold</option>
                            <option value="complete">Complete</option>
                            <option value="cancelled">Cancelled</option>
                        </select>
                    </div>
                </div>

                <div class="max-h-[70vh] overflow-y-auto">
                    <table class="min-w-full divide-y divide-border-color/50">
                        <thead>
                            <tr>
                                <!-- Headers matching existing JS expectations -->
                                <th class="table-header text-left">WO ID</th>
                                <th class="table-header text-left">Client Name</th>
                                <th class="table-header text-left">Service Type</th>
                                <th class="table-header text-right">Estimate (₱)</th>
                                <th class="table-header text-left">Date Created</th>
                                <th class="table-header text-left">Status</th>
                                <th class="table-header text-center">Details</th>
                            </tr>
                        </thead>
                        <!-- Dynamic body placeholder - ID must remain 'orders-table-body' -->
                        <tbody class="divide-y divide-border-color/50" id="orders-table-body">
                            <!-- Dynamic content will be loaded by JavaScript -->
                            <tr>
                                <td colspan="7" class="p-4 text-center text-secondary">
                                    <span class="material-icons animate-spin">sync</span>
                                    Loading work orders...
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
                
                <!-- Pagination/Load More -->
                <div class="p-4 bg-bg-light/50 text-center border-t border-border-color/50">
                    <a href="#" class="text-primary hover:underline text-sm font-bold flex items-center justify-center">
                        <span class="material-icons text-base mr-1">trending_flat</span>
                        Load More Work Orders
                    </a>
                </div>
            </div>
            
            <!-- Refresh Button -->
            <div class="mt-8 text-center">
                <button id="refresh-orders-button" class="primary-button flex items-center mx-auto">
                    <span class="material-icons mr-2">refresh</span>
                    Refresh Work Order Data
                </button>
            </div>
        </main>
    </div>
</div>

<!-- START: Order Details Modal (Existing Modal) -->
<div id="order-details-modal" class="fixed inset-0 bg-black/70 flex items-center justify-center p-4 z-50 hidden transition-opacity duration-300 opacity-0" onclick="closeOrderModal()">
    <div class="card w-full max-w-2xl transform transition-transform duration-300 scale-95" onclick="event.stopPropagation();">
        <div class="flex justify-between items-center p-4 border-b border-border-color">
            <h2 class="text-2xl font-display text-primary">Work Order Details</h2>
            <button onclick="closeOrderModal()" class="text-secondary hover:text-primary material-icons">close</button>
        </div>
        <div class="p-6 max-h-[70vh] overflow-y-auto space-y-4">
            <!-- Content will be populated by JS -->
            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                <div>
                    <label class="text-xs text-secondary uppercase">WO ID</label>
                    <p id="modal-order-id" class="text-lg font-bold text-text-main"></p>
                </div>
                <div>
                    <label class="text-xs text-secondary uppercase">Status</label>
                    <p id="modal-order-status" class="text-lg font-bold"></p>
                </div>
                <div>
                    <label class="text-xs text-secondary uppercase">Client Name</label>
                    <p id="modal-client-name" class="text-lg text-text-main"></p>
                </div>
                <div>
                    <label class="text-xs text-secondary uppercase">Service / Item</label>
                    <p id="modal-service-type" class="text-lg text-text-main"></p>
                </div>
            </div>
            <div class="border-t border-border-color/50 pt-4 grid grid-cols-1 md:grid-cols-2 gap-4">
                 <div>
                    <label class="text-xs text-secondary uppercase">Vehicle Type</label>
                    <p id="modal-vehicle-type" class="text-lg text-text-main"></p>
                </div>
                <div>
                    <label class="text-xs text-secondary uppercase">Car Model</label>
                    <p id="modal-car-model" class="text-lg text-text-main"></p>
                </div>
                <div>
                    <label class="text-xs text-secondary uppercase">Plate Number</label>
                    <p id="modal-plate-number" class="text-lg text-text-main font-mono"></p>
                </div>
                <div>
                    <label class="text-xs text-secondary uppercase">Appointment Date</label>
                    <p id="modal-appointment-date" class="text-lg text-text-main"></p>
                </div>
            </div>
             <div class="border-t border-border-color/50 pt-4">
                <label class="text-xs text-secondary uppercase">Notes</label>
                <p id="modal-notes" class="text-base text-text-main bg-bg-light p-3 rounded-lg min-h-[50px]"></p>
            </div>
             <div class="border-t border-border-color/50 pt-4 text-right">
                <label class="text-xs text-secondary uppercase">Total Amount</label>
                <p id="modal-amount" class="text-3xl font-bold text-success"></p>
            </div>
        </div>
        <div class="p-4 bg-bg-light/50 border-t border-border-color flex justify-end space-x-3">
            <button onclick="closeOrderModal()" class="primary-button bg-bg-light text-text-main hover:bg-bg-light/70 shadow-none hover:shadow-none">Close</button>
        </div>
    </div>
</div>
<!-- END: Order Details Modal (Existing Modal) -->

<!-- START: NEW ORDERS Modal (Dedicated Modal) -->
<div id="new-orders-modal" class="fixed inset-0 bg-black/70 flex items-center justify-center p-4 z-50 hidden transition-opacity duration-300 opacity-0" onclick="closeNewOrdersModal()">
    <div class="card w-full max-w-4xl transform transition-transform duration-300 scale-95" onclick="event.stopPropagation();">
        <div class="flex justify-between items-center p-4 border-b border-border-color">
            <h2 class="text-2xl font-display text-danger">New & Unassigned Work Orders</h2>
            <button onclick="closeNewOrdersModal()" class="text-secondary hover:text-danger material-icons">close</button>
        </div>
        <div class="p-6 max-h-[75vh] overflow-y-auto">
            <p class="text-sm text-secondary mb-4">These orders require immediate attention and staff assignment.</p>
            
            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-border-color/50">
                    <thead>
                        <tr>
                            <th class="table-header text-left">WO ID</th>
                            <th class="table-header text-left">Client Name</th>
                            <th class="table-header text-left">Service Type</th>
                            <th class="table-header text-left">Date Created</th>
                            <th class="table-header text-right">Estimate (₱)</th>
                            <th class="table-header text-center">Action</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-border-color/50" id="new-orders-table-body">
                        <!-- Dynamic content will be injected here -->
                    </tbody>
                </table>
            </div>
        </div>
        <div class="p-4 bg-bg-light/50 border-t border-border-color flex justify-end space-x-3">
            <button onclick="closeNewOrdersModal()" class="primary-button bg-bg-light text-text-main hover:bg-bg-light/70 shadow-none hover:shadow-none">Close</button>
        </div>
    </div>
</div>
<!-- END: NEW ORDERS Modal -->

<!-- START: STAFF ASSIGNMENT Modal (New Modal) -->
<div id="assignment-modal" class="fixed inset-0 bg-black/70 flex items-center justify-center p-4 z-50 hidden transition-opacity duration-300 opacity-0" onclick="closeAssignmentModal()">
    <div class="card w-full max-w-lg transform transition-transform duration-300 scale-95" onclick="event.stopPropagation();">
        <div class="flex justify-between items-center p-4 border-b border-border-color">
            <h2 class="text-2xl font-display text-success">Assign Staff to Work Order <span id="assign-modal-wo-id" class="text-primary"></span></h2>
            <button onclick="closeAssignmentModal()" class="text-secondary hover:text-danger material-icons">close</button>
        </div>
        <div class="p-6 space-y-6">
            <div class="space-y-2">
                <label for="staff-select" class="text-sm text-secondary block">Select Staff Member</label>
                <select id="staff-select" class="w-full p-3 rounded-xl bg-bg-light/50 border border-border-color text-text-main focus:ring-primary focus:border-primary transition duration-150">
                    <option value="" disabled selected>-- Choose Staff --</option>
                    <!-- Dynamic Staff List will be injected here -->
                </select>
            </div>
            <div class="grid grid-cols-2 gap-4">
                <div class="space-y-2">
                    <label for="start-date" class="text-sm text-secondary block">Start Date</label>
                    <input type="date" id="start-date" class="w-full p-3 rounded-xl bg-bg-light/50 border border-border-color text-text-main focus:ring-primary focus:border-primary transition duration-150"/>
                </div>
                <div class="space-y-2">
                    <label for="start-time" class="text-sm text-secondary block">Start Time</label>
                    <input type="time" id="start-time" class="w-full p-3 rounded-xl bg-bg-light/50 border border-border-color text-text-main focus:ring-primary focus:border-primary transition duration-150"/>
                </div>
            </div>
             <p class="text-sm text-warning italic">Note: Assignment will update the order status to **In Progress**.</p>
        </div>
        <div class="p-4 bg-bg-light/50 border-t border-border-color flex justify-end space-x-3">
            <button onclick="closeAssignmentModal()" class="primary-button bg-bg-light text-text-main hover:bg-bg-light/70 shadow-none hover:shadow-none">Cancel</button>
            <button onclick="confirmAssignment()" class="primary-button flex items-center gap-2">
                <span class="material-icons text-lg">check</span>
                Confirm Assignment
            </button>
        </div>
    </div>
</div>
<!-- END: STAFF ASSIGNMENT Modal -->

<!-- START: WORKFLOW MONITOR Modal (New Modal) -->
<div id="workflow-modal" class="fixed inset-0 bg-black/70 flex items-center justify-center p-4 z-50 hidden transition-opacity duration-300 opacity-0" onclick="closeWorkflowModal()">
    <div class="card w-full max-w-4xl transform transition-transform duration-300 scale-95" onclick="event.stopPropagation();">
        <div class="flex justify-between items-center p-4 border-b border-border-color">
            <h2 class="text-2xl font-display text-primary">Active Work Flow Monitor</h2>
            <button onclick="closeWorkflowModal()" class="text-secondary hover:text-danger material-icons">close</button>
        </div>
        <div class="p-6 max-h-[75vh] overflow-y-auto">
            <p class="text-sm text-secondary mb-4">Viewing all orders currently **In Progress** or **On Hold**.</p>
            
            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-border-color/50">
                    <thead>
                        <tr>
                            <th class="table-header text-left">WO ID</th>
                            <th class="table-header text-left">Client</th>
                            <th class="table-header text-left">Service Type</th>
                            <th class="table-header text-left">Status</th>
                            <th class="table-header text-right">Estimate (₱)</th>
                            <th class="table-header text-center">Details</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-border-color/50" id="workflow-table-body">
                        <!-- Dynamic content will be injected here -->
                    </tbody>
                </table>
            </div>
        </div>
        <div class="p-4 bg-bg-light/50 border-t border-border-color flex justify-end space-x-3">
            <button onclick="closeWorkflowModal()" class="primary-button bg-bg-light text-text-main hover:bg-bg-light/70 shadow-none hover:shadow-none">Close</button>
        </div>
    </div>
</div>
<!-- END: WORKFLOW MONITOR Modal -->


<!-- Include the profile/settings modal (assumed to be one level up, parallel to the manager/ folder) -->
<?php include '../settings.php'; ?>

<!-- REMOVED: <script src="../../assets/js/settings-modal.js"></script> -->
<!-- REMOVED: <script src="../../assets/js/manager/notifications.js"></script> -->

<!-- New JavaScript for Real-time Filtering and Data Fetching -->
<script>
    // --- Global variable to store all fetched orders and staff ---
    let allOrders = [];
    let allStaff = [];
    let currentOrderIdToAssign = null; // Store ID of the order being assigned

    // --- DOM Elements ---
    const statusFilter = document.getElementById('status-filter');
    const searchInput = document.getElementById('order-search');
    const tableBody = document.getElementById('orders-table-body');
    const refreshButton = document.getElementById('refresh-orders-button');
    
    // NEW DOM Elements
    const newOrdersCountEl = document.getElementById('new-orders-count');
    const inProgressCountEl = document.getElementById('in-progress-count'); 
    
    // New Modal Elements
    const newOrdersModal = document.getElementById('new-orders-modal');
    const newOrdersTableBody = document.getElementById('new-orders-table-body');
    const assignmentModal = document.getElementById('assignment-modal');
    const assignModalWoId = document.getElementById('assign-modal-wo-id');
    const staffSelect = document.getElementById('staff-select');
    const startDateInput = document.getElementById('start-date');
    const startTimeInput = document.getElementById('start-time');
    const workflowModal = document.getElementById('workflow-modal');
    const workflowTableBody = document.getElementById('workflow-table-body');

    // --- SETTINGS MODAL ELEMENTS (Integrated from settings-modal.js) ---
    const settingsModal = document.getElementById('settings-modal');
    const settingsModalContent = document.getElementById('settings-modal-content');
    const settingsForm = document.getElementById('settings-form');
    const settingsMessage = document.getElementById('settings-message');
    const settingsSaveButton = document.getElementById('settings-save-button');
    const profilePicInput = document.getElementById('profile-picture-upload');
    const profilePicPreview = document.getElementById('profile-picture-preview');

    // --- Button Loading State Helpers ---
    function showLoading(button, message = "Loading...") {
        button.disabled = true;
        button.innerHTML = `<span class="material-icons animate-spin mr-2">refresh</span> ${message}`;
    }
    function showSuccess(button, message = "Data Refreshed", originalText) {
        button.disabled = true;
        button.innerHTML = `<span class="material-icons mr-2">check</span> ${message}`;
        setTimeout(() => hideLoading(button, originalText), 2000); // Reset after 2s
    }
    function showError(button, message = "Refresh Failed", originalText) {
        button.disabled = true;
        button.innerHTML = `<span class="material-icons mr-2">error</span> ${message}`;
        setTimeout(() => hideLoading(button, originalText), 3000); // Reset after 3s
    }
    function hideLoading(button, originalText) {
         button.disabled = false;
         button.innerHTML = `<span class="material-icons mr-2">refresh</span> ${originalText}`;
    }
    
    // --- Helper Functions ---
    const formatCurrency = (value) => {
        if (typeof value !== 'number') {
            value = parseFloat(value) || 0;
        }
        return new Intl.NumberFormat('en-PH', {
            style: 'currency',
            currency: 'PHP',
            minimumFractionDigits: 2,
            maximumFractionDigits: 2
        }).format(value);
    };

    const formatDate = (dateString) => {
        if (!dateString) return 'N/A';
        // Use 'en-CA' for YYYY-MM-DD format
        const datePart = dateString.split(' ')[0]; // Extract only the date part if time is included
        return new Date(datePart).toLocaleDateString('en-CA');
    };

    const getStatusInfo = (status) => {
        const s = (status || 'pending').toLowerCase();
        switch (s) {
            case 'pending':
                return { text: 'Pending', cssClass: 'pending' };
            case 'in-progress':
                return { text: 'In Progress', cssClass: 'in-progress' };
            case 'complete':
            case 'completed': // ADDED: Also catch "completed"
                return { text: 'Complete', cssClass: 'complete' };
            case 'on-hold':
                return { text: 'On Hold', cssClass: 'on-hold' };
            case 'cancelled':
                return { text: 'Cancelled', cssClass: 'cancelled' };
            default:
                return { text: s.charAt(0).toUpperCase() + s.slice(1), cssClass: 'pending' };
        }
    };
    
    /**
     * Mock Alert function (simple console log + custom toast)
     */
    function alertUser(title, message, type) {
        // In a real application, this would display a visible toast or notification.
        console.log(`[ALERT: ${type.toUpperCase()}] ${title}: ${message}`);
        showCustomMessage(title, message, type);
    }
    
    // --- Custom Toast/Notification Function (Copied from staff.php) ---
    function showCustomMessage(title, message, type = 'success') {
        const container = document.getElementById('custom-message-container');
        const id = 'toast-' + Math.random().toString(36).substr(2, 9);
        
        let bgColor, textColor, icon, iconColor;
        switch (type) {
            case 'danger':
            case 'error': // Added error case
                bgColor = 'bg-danger/20';
                textColor = 'text-danger';
                icon = 'error';
                iconColor = 'text-danger';
                break;
            case 'warning':
                bgColor = 'bg-warning/20';
                textColor = 'text-warning';
                icon = 'warning';
                iconColor = 'text-warning';
                break;
            default:
                bgColor = 'bg-success/20';
                textColor = 'text-success';
                icon = 'check_circle';
                iconColor = 'text-success';
        }

        const messageEl = document.createElement('div');
        messageEl.id = id;
        messageEl.className = `card ${bgColor} ${textColor} p-4 w-80 shadow-glow-primary animate-slide-in flex items-start space-x-3`;
        messageEl.innerHTML = `
            <span class="material-icons ${iconColor} text-xl">${icon}</span>
            <div>
                <p class="font-bold text-lg">${title}</p>
                <p class="text-sm">${message}</p>
            </div>
        `;
        
        container.appendChild(messageEl);
        
        setTimeout(() => {
            messageEl.classList.add('animate-slide-out');
            messageEl.addEventListener('animationend', () => {
                messageEl.remove();
            });
        }, 5000); // Remove after 5 seconds
    }


    // --- START: Modal Functions (Order Details) ---
    const orderDetailsModal = document.getElementById('order-details-modal');

    function openOrderModal(order) {
        if (!order) return;

        // Populate static fields
        document.getElementById('modal-order-id').textContent = `WO#${order.id}`;
        document.getElementById('modal-client-name').textContent = order.client_name || 'N/A';
        document.getElementById('modal-service-type').textContent = order.service_type || 'N/A';
        document.getElementById('modal-vehicle-type').textContent = order.vehicle_type || 'N/A';
        document.getElementById('modal-car-model').textContent = order.car_model || 'N/A';
        document.getElementById('modal-plate-number').textContent = order.plate_number || 'N/A';
        
        // Handle potential null dates
        const displayDate = order.appointment_date ? order.appointment_date : order.created_at;
        document.getElementById('modal-appointment-date').textContent = formatDate(displayDate);
        
        document.getElementById('modal-notes').textContent = order.notes || 'No notes provided.';
        document.getElementById('modal-amount').textContent = formatCurrency(order.amount);

        // Populate status with badge
        const statusInfo = getStatusInfo(order.status);
        const statusEl = document.getElementById('modal-order-status');
        statusEl.innerHTML = `<span class="status-badge ${statusInfo.cssClass}">${statusInfo.text}</span>`;
        
        // Show the modal
        orderDetailsModal.classList.remove('hidden');
        setTimeout(() => { // Trigger transition
            orderDetailsModal.classList.remove('opacity-0');
            orderDetailsModal.querySelector('.card').classList.remove('scale-95');
        }, 10);
    }

    function closeOrderModal() {
        orderDetailsModal.classList.add('opacity-0');
        orderDetailsModal.querySelector('.card').classList.add('scale-95');
        setTimeout(() => { // Wait for transition
            orderDetailsModal.classList.add('hidden');
        }, 300);
    }
    // --- END: Modal Functions (Order Details) ---
    
    // --- START: Modal Functions (New Orders) ---

    function filterNewOrders() {
        // "New Orders" are defined as those with 'pending' status.
        return allOrders.filter(order => order.status && order.status.toLowerCase() === 'pending');
    }

    function handleAssignStaff(orderId) {
        currentOrderIdToAssign = orderId;
        assignModalWoId.textContent = `WO#${orderId}`;
        
        // Reset inputs and open modal
        staffSelect.value = '';
        startDateInput.value = '';
        startTimeInput.value = '';

        closeNewOrdersModal(); // Close the new orders list modal first
        openAssignmentModal();  // Open the new assignment modal
    }
    window.handleAssignStaff = handleAssignStaff;


    function openNewOrdersModal() {
        const newOrders = filterNewOrders();
        
        newOrdersCountEl.textContent = newOrders.length; // Update the count in the card

        if (newOrders.length === 0) {
            newOrdersTableBody.innerHTML = `
                <tr>
                    <td colspan="6" class="p-4 text-center text-secondary">
                        Great! There are no new orders requiring assignment.
                    </td>
                </tr>`;
        } else {
            newOrdersTableBody.innerHTML = newOrders.map(order => {
                return `
                    <tr class="hover:bg-bg-light/50 transition duration-150">
                        <td class="p-4 text-text-main font-bold font-mono">WO#${order.id}</td>
                        <td class="p-4 text-secondary">${order.client_name || 'N/A'}</td>
                        <td class="p-4 text-text-main">${order.service_type || 'N/A'}</td>
                        <td class="p-4 text-secondary">${formatDate(order.created_at)}</td>
                        <td class="p-4 text-right text-danger font-bold">${formatCurrency(order.amount)}</td>
                        <td class="p-4 text-center">
                            <button onclick="openOrderModal(allOrders.find(o => o.id == ${order.id})); closeNewOrdersModal();" class="text-primary hover:text-primary/70 material-icons text-lg" title="View Details">visibility</button>
                            <button onclick="handleAssignStaff(${order.id})" class="text-success hover:text-success/70 material-icons text-lg ml-2" title="Assign Staff">assignment_ind</button>
                        </td>
                    </tr>
                `;
            }).join('');
        }
        
        // Show the modal
        newOrdersModal.classList.remove('hidden');
        setTimeout(() => { // Trigger transition
            newOrdersModal.classList.remove('opacity-0');
            newOrdersModal.querySelector('.card').classList.remove('scale-95');
        }, 10);
    }

    function closeNewOrdersModal() {
        newOrdersModal.classList.add('opacity-0');
        newOrdersModal.querySelector('.card').classList.add('scale-95');
        setTimeout(() => { // Wait for transition
            newOrdersModal.classList.add('hidden');
        }, 300);
    }

    // --- END: Modal Functions (New Orders) ---

    // --- START: Modal Functions (Assignment) ---

    function populateStaffDropdown() {
        // Clear existing options, keeping the default disabled one
        staffSelect.innerHTML = '<option value="" disabled selected>-- Choose Staff --</option>';

        if (allStaff.length === 0) {
            staffSelect.innerHTML += '<option value="" disabled>No staff members found.</option>';
            return;
        }

        allStaff.forEach(staff => {
            const option = document.createElement('option');
            option.value = staff.id;
            option.textContent = staff.fullname;
            staffSelect.appendChild(option);
        });
    }

    function openAssignmentModal() {
        // Ensure staff dropdown is populated before opening
        populateStaffDropdown();

        assignmentModal.classList.remove('hidden');
        setTimeout(() => {
            assignmentModal.classList.remove('opacity-0');
            assignmentModal.querySelector('.card').classList.remove('scale-95');
        }, 10);
    }

    function closeAssignmentModal() {
        assignmentModal.classList.add('opacity-0');
        assignmentModal.querySelector('.card').classList.add('scale-95');
        setTimeout(() => {
            assignmentModal.classList.add('hidden');
            currentOrderIdToAssign = null;
        }, 300);
    }
    window.closeAssignmentModal = closeAssignmentModal;

    async function confirmAssignment() {
        const staffId = staffSelect.value;
        const startDate = startDateInput.value;
        const startTime = startTimeInput.value;
        
        if (!staffId || !startDate || !startTime) {
            console.error("Assignment failed: Please select a staff member, start date, and time.");
            alertUser("Assignment Failed", "Please select a staff member, start date, and time.", 'error');
            return;
        }

        const originalButtonText = "Confirm Assignment";
        const confirmButton = document.querySelector('#assignment-modal .primary-button:last-child');
        showLoading(confirmButton, "Assigning...");

        const formData = new FormData();
        formData.append('order_id', currentOrderIdToAssign);
        formData.append('staff_id', staffId);
        formData.append('start_date', startDate);
        formData.append('start_time', startTime);
        formData.append('action', 'assign_staff'); // Must include action for POST requests

        try {
            const response = await fetch('orders.php', {
                method: 'POST',
                body: formData
            });

            if (!response.ok) {
                throw new Error(`HTTP error! status: ${response.status}`);
            }

            const result = await response.json();

            if (result.status === 'success') {
                alertUser("Assignment Confirmed!", result.message, 'success');
                closeAssignmentModal();
                // Refetch data to update the main table and counts
                await fetchOrders(); 
            } else {
                alertUser("Assignment Failed", result.message || 'Unknown error during assignment.', 'error');
            }
        } catch (error) {
            console.error('Error assigning staff:', error);
            alertUser("Network Error", `Could not connect to the server: ${error.message}`, 'error');
        } finally {
            hideLoading(confirmButton, originalButtonText);
        }
    }
    window.confirmAssignment = confirmAssignment; // Expose globally for button click

    // --- END: Modal Functions (Assignment) ---

    // --- START: Modal Functions (Workflow Monitor) ---

    function filterInProgressOrders() {
        // Orders In Progress are defined as those with 'in-progress' or 'on-hold' status.
        return allOrders.filter(order => {
            const status = order.status ? order.status.toLowerCase() : '';
            return status === 'in-progress' || status === 'on-hold';
        });
    }

    function updateInProgressCount() {
        const inProgressOrders = filterInProgressOrders();
        inProgressCountEl.textContent = inProgressOrders.length;
    }

    function openWorkflowModal() {
        const workflowOrders = filterInProgressOrders();

        if (workflowOrders.length === 0) {
            workflowTableBody.innerHTML = `
                <tr>
                    <td colspan="6" class="p-4 text-center text-secondary">
                        No orders are currently in progress or on hold. Great job!
                    </td>
                </tr>`;
        } else {
            workflowTableBody.innerHTML = workflowOrders.map(order => {
                const statusInfo = getStatusInfo(order.status);
                return `
                    <tr class="hover:bg-bg-light/50 transition duration-150">
                        <td class="p-4 text-text-main font-bold font-mono">WO#${order.id}</td>
                        <td class="p-4 text-secondary">${order.client_name || 'N/A'}</td>
                        <td class="p-4 text-text-main">${order.service_type || 'N/A'}</td>
                        <td class="p-4"><span class="status-badge ${statusInfo.cssClass}">${statusInfo.text}</span></td>
                        <td class="p-4 text-right text-success font-bold">${formatCurrency(order.amount)}</td>
                        <td class="p-4 text-center">
                            <button onclick="openOrderModal(allOrders.find(o => o.id == ${order.id})); closeWorkflowModal();" class="text-primary hover:text-primary/70 material-icons text-lg" title="View Details">visibility</button>
                        </td>
                    </tr>
                `;
            }).join('');
        }

        // Show the modal
        workflowModal.classList.remove('hidden');
        setTimeout(() => { // Trigger transition
            workflowModal.classList.remove('opacity-0');
            workflowModal.querySelector('.card').classList.remove('scale-95');
        }, 10);
    }
    window.openWorkflowModal = openWorkflowModal;

    function closeWorkflowModal() {
        workflowModal.classList.add('opacity-0');
        workflowModal.querySelector('.card').classList.add('scale-95');
        setTimeout(() => { // Wait for transition
            workflowModal.classList.add('hidden');
        }, 300);
    }
    window.closeWorkflowModal = closeWorkflowModal;

    // --- END: Modal Functions (Workflow Monitor) ---


    /**
     * Renders the provided list of orders into the table body.
     * @param {Array} ordersToRender - The array of order objects to display.
     */
    function renderOrdersTable(ordersToRender) {
        if (ordersToRender.length === 0) {
            tableBody.innerHTML = `
                <tr>
                    <!-- Updated: colspan="7" -->
                    <td colspan="7" class="p-4 text-center text-secondary">
                        No work orders found matching your criteria.
                    </td>
                </tr>`;
            return;
        }

        tableBody.innerHTML = ordersToRender.map(order => {
            const statusInfo = getStatusInfo(order.status);
            // Note: 'Assigned To' column has been removed to match JS logic
            return `
                <tr class="hover:bg-bg-light/50 transition duration-150">
                    <td class="p-4 text-text-main font-bold font-mono">WO#${order.id}</td>
                    <td class="p-4 text-secondary">${order.client_name || 'N/A'}</td>
                    <td class="p-4 text-text-main">${order.service_type || 'N/A'}</td>
                    <td class="p-4 text-right text-success font-bold">${formatCurrency(order.amount)}</td>
                    <td class="p-4 text-secondary">${formatDate(order.created_at)}</td>
                    <td class="p-4"><span class="status-badge ${statusInfo.cssClass}">${statusInfo.text}</span></td>
                    <td class="p-4 text-center">
                        <button data-order-id="${order.id}" class="view-details-btn text-primary hover:text-primary/70 material-icons text-lg" title="View Details">visibility</button>
                    </td>
                </tr>
            `;
        }).join('');
    }

    /**
     * Filters the `allOrders` array based on current inputs and re-renders the table.
     */
    function filterAndRenderTable() {
        const selectedStatus = statusFilter.value;
        const searchTerm = searchInput.value.toLowerCase().trim();

        const filteredOrders = allOrders.filter(order => {
            const statusMatch = selectedStatus === 'all' || (order.status && order.status.toLowerCase() === selectedStatus);
            
            const searchMatch = searchTerm === '' ||
                `wo#${order.id}`.toLowerCase().includes(searchTerm) ||
                (order.client_name && order.client_name.toLowerCase().includes(searchTerm)) ||
                (order.service_type && order.service_type.toLowerCase().includes(searchTerm));

            return statusMatch && searchMatch;
        });

        renderOrdersTable(filteredOrders);
        updateNewOrdersCount();
        updateInProgressCount();
    }
    
    /**
     * Updates the 'New Orders' count on the summary card.
     */
    function updateNewOrdersCount() {
        const newOrders = filterNewOrders();
        newOrdersCountEl.textContent = newOrders.length;
    }

    /**
     * Fetches the list of staff members from the backend.
     */
    async function fetchStaff() {
        try {
            const response = await fetch('orders.php?action=get_staff');
            if (!response.ok) {
                throw new Error(`HTTP error! status: ${response.status}`);
            }
            const result = await response.json();
            if (result.status === 'success') {
                allStaff = result.data;
            } else {
                console.error('Failed to load staff list:', result.message);
                allStaff = [];
            }
        } catch (error) {
            console.error('Error fetching staff list:', error);
            allStaff = [];
        }
    }


    /**
     * Fetches all work orders from the backend.
     */
    async function fetchOrders() {
        const originalButtonText = "Refresh Work Order Data";
        showLoading(refreshButton);
        tableBody.innerHTML = `
            <tr>
                <!-- Updated: colspan="7" -->
                <td colspan="7" class="p-4 text-center text-secondary">
                    <span class="material-icons animate-spin">sync</span>
                    Loading work orders...
                </td>
            </tr>`;
        
        try {
            const response = await fetch('orders.php?action=get_orders');

            if (!response.ok) {
                throw new Error(`HTTP error! status: ${response.status}`);
            }

            const result = await response.json();

            if (result.status === 'success') {
                allOrders = result.data; // Store the fetched data globally
                filterAndRenderTable(); // Render the table with the new data and update counts
                showSuccess(refreshButton, "Orders Refreshed", originalButtonText);
            } else {
                throw new Error(result.message || 'Failed to load data');
            }
        } catch (error) {
            console.error('Error fetching orders:', error);
            tableBody.innerHTML = `
                <tr>
                    <!-- Updated: colspan="7" -->
                    <td colspan="7" class="p-4 text-center text-danger">
                        <span class="material-icons mr-2">error</span>
                        Failed to load work orders. ${error.message}
                    </td>
                </tr>`;
            showError(refreshButton, "Refresh Failed", originalButtonText);
        }
    }
    
    // --- START: PROFILE & DROPDOWN LOGIC (Integrated from staff.php) ---

    /**
     * Closes the profile dropdown.
     */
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

    /**
     * Closes the notification dropdown.
     */
    function closeNotificationDropdown() {
        const dropdown = document.getElementById('notification-dropdown');
        if (dropdown && dropdown.classList.contains('opacity-100')) {
            dropdown.classList.remove('opacity-100', 'scale-100', 'pointer-events-auto');
            dropdown.classList.add('opacity-0', 'scale-95', 'pointer-events-none');
        }
    }

    /**
     * Toggles the profile dropdown visibility.
     */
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

    /**
     * Toggles the notification dropdown visibility.
     */
    function toggleNotificationDropdown(event) {
        event.stopPropagation();
        const dropdown = document.getElementById('notification-dropdown');
        const isVisible = dropdown.classList.contains('opacity-100');

        if (isVisible) {
            closeNotificationDropdown();
        } else {
            closeProfileDropdown(); 
            dropdown.classList.remove('opacity-0', 'scale-95', 'pointer-events-none');
            dropdown.classList.add('opacity-100', 'scale-100', 'pointer-events-auto');
            // Fetch notifications when opening
            fetchNotifications();
        }
    }

    /**
     * Loads profile data (avatar) into the header.
     */
    async function loadDashboardProfileData() {
        try {
            // Fetch from orders.php?action=get_profile
            const res = await fetch('orders.php?action=get_profile'); 
            if (!res.ok) {
                console.warn('Profile fetch failed:', res.status);
                return;
            }
            const data = await res.json().then(j => j.data ? j.data : j); 
            if (data.error) {
                console.error('Profile fetch error:', data.error);
                return;
            }
            
            const avatarEl = document.getElementById('dashboard-user-avatar');
            if (avatarEl) {
                const defaultAvatar = 'https://placehold.co/32x32/0a192f/00e5ff?text=M';
                const profilePic = data.preferences && typeof data.preferences === 'object' ? data.preferences.profilePictureUrl : null;
                if (profilePic) {
                    // Assuming 'uploads/' is parallel to 'manager/' or one level up
                    avatarEl.src = '../' + profilePic;
                } else {
                    const initials = (data.fullname || 'M').charAt(0).toUpperCase();
                    avatarEl.src = `https://placehold.co/32x32/0a192f/00e5ff?text=${initials}`;
                }
                avatarEl.onerror = () => {
                    avatarEl.src = defaultAvatar;
                    avatarEl.onerror = null;
                };
            }
            // Sync Dark Mode preference
            const isDark = data.preferences && typeof data.preferences === 'object' ? data.preferences.isDarkMode === true : true;
            document.documentElement.classList.toggle('dark', isDark);

        } catch (e) {
            console.error('Error loading profile data:', e);
        }
    }
    window.loadDashboardProfileData = loadDashboardProfileData; // Expose globally for settings.php sync

    // --- END: PROFILE & DROPDOWN LOGIC ---
    
    // --- NOTIFICATION LOGIC (Integrated from notifications.js) ---

    /**
     * Updates the notification icon and dropdown by fetching data from 
     * the new dedicated notification.php endpoint.
     * @param {object} notifications - Data from backend
     */
    function updateNotifications(notifications) {
        const countSpan = document.getElementById('notification-count');
        const header = document.getElementById('notification-dropdown-header');
        const list = document.getElementById('notification-dropdown-list');
        const totalCount = notifications.total || 0;

        list.innerHTML = ''; // Clear loading state

        // --- Badge Color Logic ---
        if (totalCount > 0) {
            countSpan.textContent = totalCount;
            countSpan.classList.remove('hidden');
            countSpan.classList.add('flex');
            header.textContent = `Notifications (${totalCount} Actionable)`;
            
            // Set badge color: Danger (red) for high counts (>= 10), Primary (blue) otherwise.
            if (totalCount >= 10) {
                countSpan.classList.remove('bg-primary', 'text-gray-900');
                countSpan.classList.add('bg-danger');
            } else {
                countSpan.classList.remove('bg-danger');
                // Use primary color for low/normal counts
                countSpan.classList.add('bg-primary', 'text-gray-900'); 
            }
            
            // --- Notifications Breakdown ---
            
            if (notifications.new_pending_orders > 0) {
                const item = document.createElement('a');
                item.href = 'orders.php';
                item.className = 'flex items-center px-4 py-2 text-sm text-text-main hover:bg-bg-light hover:text-primary border-b border-border-color/50';
                item.innerHTML = `
                    <span class="material-icons mr-2 text-danger">schedule</span>
                    <div>
                        <p class="font-bold text-danger">${notifications.new_pending_orders} New Order(s) Awaiting</p>
                        <p class="text-xs text-secondary">Needs assignment or confirmation.</p>
                    </div>
                `;
                list.appendChild(item);
            }
            
            if (notifications.payment_followup > 0) {
                const item = document.createElement('a');
                item.href = 'payments.php';
                item.className = 'flex items-center px-4 py-2 text-sm text-text-main hover:bg-bg-light hover:text-primary border-b border-border-color/50';
                item.innerHTML = `
                    <span class="material-icons mr-2 text-warning">payments</span>
                    <div>
                        <p class="font-bold text-warning">${notifications.payment_followup} Payment(s) Need Follow-Up</p>
                        <p class="text-xs text-secondary">Partial payments or failed transactions.</p>
                    </div>
                `;
                list.appendChild(item);
            }

            if (notifications.low_stock_items > 0) {
                const item = document.createElement('a');
                item.href = 'inventory.php';
                item.className = 'flex items-center px-4 py-2 text-sm text-text-main hover:bg-bg-light hover:text-primary border-b border-border-color/50';
                item.innerHTML = `
                    <span class="material-icons mr-2 text-danger">inventory_2</span>
                    <div>
                        <p class="font-bold text-danger">${notifications.low_stock_items} Inventory Alert!</p>
                        <p class="text-xs text-secondary">Stock is below 5 units. Re-order immediately.</p>
                    </div>
                `;
                list.appendChild(item);
            }
            
            if (notifications.new_inquiries > 0) {
                const item = document.createElement('a');
                item.href = 'contact_messages.php'; // Assuming a contact messages page exists
                item.className = 'flex items-center px-4 py-2 text-sm text-text-main hover:bg-bg-light hover:text-primary border-b border-border-color/50';
                item.innerHTML = `
                    <span class="material-icons mr-2 text-info">email</span>
                    <div>
                        <p class="font-bold text-info">${notifications.new_inquiries} New Customer Inquiry(s)</p>
                        <p class="text-xs text-secondary">New contact form submissions (last 7 days).</p>
                    </div>
                `;
                list.appendChild(item);
            }
            
            // Clean up list if last item has bottom border
            if (list.lastElementChild) {
                list.lastElementChild.classList.remove('border-b', 'border-border-color/50');
            }

        } else {
            countSpan.classList.add('hidden');
            countSpan.classList.remove('flex');
            header.textContent = 'No Actionable Notifications';
            list.innerHTML = `<p class="p-4 text-sm text-center text-secondary">You're all caught up!</p>`;
        }
    }

    /**
     * Fetches notifications from the dedicated endpoint.
     */
    async function fetchNotifications() {
        const countSpan = document.getElementById('notification-count');
        const list = document.getElementById('notification-dropdown-list');
        const header = document.getElementById('notification-dropdown-header');
        
        // Initial loading state
        list.innerHTML = `<div class="px-4 py-3 text-sm text-secondary">Loading...</div>`;
        countSpan.classList.add('hidden');
        header.textContent = 'Notifications (Loading...)';

        try {
            const res = await fetch(NOTIFICATION_ENDPOINT_URL);
            
            if (!res.ok) {
                // Simplified error handling for client side
                 throw new Error(`HTTP Error ${res.status}`);
            }
            
            const json = await res.json();
            
            if (json.status !== 'success') {
                 throw new Error(json.message || 'Notification backend error');
            }
            
            updateNotifications(json.data);
            return true; // Indicate success
            
        } catch (error) {
            console.error('Failed to fetch notifications:', error.message);
            // Show error state in notification dropdown
            const displayError = error.message.includes("HTTP Error") ? error.message : 'Server Error';
            
            list.innerHTML = `<div class="p-3 bg-danger/20 text-danger text-sm">
                                <span class="material-icons text-base align-bottom mr-1">error</span>
                                ${displayError}
                              </div>`;
            header.textContent = 'Notifications (Error)';
            countSpan.textContent = '!';
            countSpan.classList.remove('hidden');
            countSpan.classList.add('flex');
            
            return false; // Indicate failure
        }
    }

    /**
     * Sets up initial fetch for notification icon.
     */
    function setupNotificationDropdown() {
        fetchNotifications(); 
    }

    // --- END NOTIFICATION LOGIC ---
    
    // --- START: SETTINGS MODAL LOGIC (Integrated from staff.php) ---

    /**
     * Global function to open the settings modal.
     * This is called from the profile dropdown button.
     */
    window.openSettingsModal = function(event) {
        if (event) event.preventDefault();
        
        if (!settingsModal) {
            console.error("Settings modal element not found. Is settings.php included correctly?");
            return;
        }

        settingsModal.classList.remove('opacity-0', 'pointer-events-none');
        settingsModal.classList.add('opacity-100');
        settingsModalContent.classList.remove('scale-95');
        settingsModalContent.classList.add('scale-100');
        settingsMessage.classList.add('hidden');
        
        loadSettingsData();
    };

    /**
     * Global function to close the settings modal.
     */
    window.closeSettingsModal = function() {
        if (!settingsModal) return;
        settingsModal.classList.remove('opacity-100');
        settingsModal.classList.add('opacity-0', 'pointer-events-none');
        settingsModalContent.classList.remove('scale-100');
        settingsModalContent.classList.add('scale-95');
        settingsMessage.classList.add('hidden');
        
        if (profilePicInput) profilePicInput.value = '';
    };

    // Close modal when clicking outside
    if (settingsModal) {
        settingsModal.addEventListener('click', (event) => {
            if (event.target === settingsModal) {
                closeSettingsModal();
            }
        });
    }

    /**
     * Handles the display of the selected file.
     */
    if (profilePicInput) {
        profilePicInput.addEventListener('change', function(event) {
            const file = event.target.files[0];
            if (file) {
                const reader = new FileReader();
                reader.onload = function(e) {
                    profilePicPreview.src = e.target.result;
                };
                reader.readAsDataURL(file);
            } else {
                loadDashboardProfileData();
            }
        });
    }

    /**
     * Displays a status message in the modal.
     */
    function displaySettingsStatus(message, type = 'success') {
        settingsMessage.textContent = message;
        settingsMessage.className = `p-3 rounded-lg text-sm mb-4 ${type === 'success' ? 'bg-success/20 text-success' : 'bg-danger/20 text-danger'}`;
        settingsMessage.classList.remove('hidden');
    }

    /**
     * Loads current user data (profile and settings) into the modal form.
     */
    async function loadSettingsData() {
        try {
            // Fetch from orders.php?action=get_profile
            const res = await fetch('orders.php?action=get_profile'); 
            if (!res.ok) throw new Error("Failed to fetch profile data for settings.");
            
            const json = await res.json();
            const data = json.data || {};
            const preferences = data.preferences || {};
            
            document.getElementById('profile-name').value = data.fullname || '';
            document.getElementById('profile-email').value = data.email || '';
            
            // Load Avatar/Picture
            const defaultAvatar = 'https://placehold.co/100x100/0a192f/00e5ff?text=M';
            const profilePic = preferences.profilePictureUrl;
            const initials = (data.fullname || 'M').charAt(0).toUpperCase();

            if (profilePic) {
                profilePicPreview.src = '../' + profilePic;
            } else {
                profilePicPreview.src = `https://placehold.co/100x100/0a192f/00e5ff?text=${initials}`;
            }
            profilePicPreview.onerror = () => {
                 profilePicPreview.src = defaultAvatar;
                 profilePicPreview.onerror = null;
            };

            // Load Dark Mode Preference
            const darkModeToggle = document.getElementById('dark-mode-toggle');
            if (darkModeToggle) {
                darkModeToggle.checked = preferences.isDarkMode !== undefined ? preferences.isDarkMode : true;
            }

        } catch (e) {
            console.error('Error loading settings data:', e);
            displaySettingsStatus("Could not load current settings data.", 'danger');
        }
    }

    /**
     * Handles the submission of the settings form (Simulated).
     */
    if (settingsForm) {
        settingsForm.addEventListener('submit', async function(event) {
            event.preventDefault();
            
            settingsSaveButton.disabled = true;
            settingsSaveButton.innerHTML = `<span class="material-icons animate-spin mr-2">sync</span> Saving...`;
            settingsMessage.classList.add('hidden');

            const formData = new FormData(this);
            formData.append('action', 'update_profile');
            
            // --- SIMULATION ONLY ---
            await new Promise(resolve => setTimeout(resolve, 1500)); 
            
            const simulationResult = { status: 'success', message: 'Profile updated successfully.' };

            if (profilePicInput && profilePicInput.files.length > 0) {
                simulationResult.message += ' (Picture upload simulated)';
            }

            // --- END SIMULATION ---
            
            if (simulationResult.status === 'success') {
                displaySettingsStatus(simulationResult.message);
                loadDashboardProfileData();
                setTimeout(() => {
                    settingsSaveButton.disabled = false;
                    settingsSaveButton.innerHTML = `<span class="material-icons mr-2">save</span> Save Changes`;
                }, 1000);
                
            } else {
                displaySettingsStatus(simulationResult.message || 'Update failed.', 'danger');
                settingsSaveButton.disabled = false;
                settingsSaveButton.innerHTML = `<span class="material-icons mr-2">save</span> Save Changes`;
            }

        });
    }
    // --- END: SETTINGS MODAL LOGIC ---

    // --- Page Initialization ---
    document.addEventListener('DOMContentLoaded', () => {
        
        // 1. Setup profile and notifications
        setupNotificationDropdown();
        loadDashboardProfileData();
        
        // 2. Attach main order listeners
        statusFilter.addEventListener('change', filterAndRenderTable);
        searchInput.addEventListener('input', filterAndRenderTable);
        refreshButton.addEventListener('click', fetchOrders);

        // 3. Attach delegated event listener for details buttons on the main table
        tableBody.addEventListener('click', (event) => {
            const button = event.target.closest('.view-details-btn');
            if (button) {
                const orderId = button.dataset.orderId;
                const order = allOrders.find(o => o.id == orderId); 
                if (order) {
                    openOrderModal(order);
                } else {
                    console.error('Could not find order with ID:', orderId);
                }
            }
        });
        
        // 4. Initial data fetch: Staff first, then Orders
        fetchStaff().then(() => {
            fetchOrders();
        });
    });
    
    // Export new modal functions globally for button clicks and other scripts
    window.openNewOrdersModal = openNewOrdersModal;
    window.closeNewOrdersModal = closeNewOrdersModal;

</script>

</body>
</html>