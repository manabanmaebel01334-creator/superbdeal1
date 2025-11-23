<?php
/**
 * ===================================================================
 * BACKEND LOGIC (Combined from dashboard_backend.php)
 * ===================================================================
 *
 * This PHP block handles all AJAX requests for dashboard data.
 * It checks for an 'action' parameter in the URL.
 * - If 'action' is present, it fetches data, returns JSON, and exits.
 * - If 'action' is NOT present, it does nothing and allows the
 * HTML page below to render.
 */

// --- FIX: Robust Session Start ---
if (session_status() === PHP_SESSION_NONE && !headers_sent()) {
    session_start();
}

// Check if an AJAX action is requested via GET
if (!empty($_GET['action'])) {

    // Attempt to load the configuration
    if (file_exists(__DIR__ . '/../../config.php')) {
        require_once __DIR__ . '/../../config.php';
    } else {
        // If config is missing, send a JSON error and stop
        http_response_code(500);
        echo json_encode([
            'status' => 'error',
            'message' => 'Configuration file not found. Please check server setup.'
        ]);
        exit;
    }

    // Set header for JSON response
    header('Content-Type: application/json');

    /**
     * Sends a successful JSON response.
     * @param mixed $data The data to send
     */
    function json_response($data) {
        echo json_encode(['status' => 'success', 'data' => $data]);
        exit;
    }

    /**
     * Sends an error JSON response.
     * @param string $message The error message
     * @param int $code The HTTP response code
     */
    function json_error($message, $code = 400) {
        http_response_code($code);
        echo json_encode(['status' => 'error', 'message' => $message]);
        exit;
    }

    $action = $_GET['action'] ?? '';

    // Ensure $pdo is available after config load
    if (!isset($pdo)) {
         json_error('Database connection (PDO) is not available. Check config.php.', 500);
    }

    try {
        switch ($action) {
            
            // --- NEW: ACTION FOR PROFILE SYNC (Copied from staff.php logic) ---
            case 'get_profile':
                $user_id = $_SESSION['user_id'] ?? null;
                if (!$user_id) {
                    http_response_code(401);
                    echo json_encode(['error' => 'User not authenticated.']);
                    exit;
                }
                
                $stmt = $pdo->prepare("SELECT email, fullname, preferences FROM users WHERE id = ?");
                $stmt->execute([$user_id]);
                $user = $stmt->fetch(PDO::FETCH_ASSOC);
                
                if ($user) {
                    $user['preferences'] = json_decode($user['preferences'], true) ?? [];
                    // Force dark mode preference for consistency
                    $user['preferences']['isDarkMode'] = true; 
                    json_response($user);
                } else {
                    json_error('User not found.', 404);
                }
                break;
            // --- END NEW ACTION ---

            /**
             * Fetches the 4 main statistics cards
             */
            case 'stats':
                $stats = [];
                
                // 1. Total Revenue (This Month) - MODIFIED
                $stats['total_revenue'] = (float)$pdo->query("
                    SELECT IFNULL(SUM(amount), 0) 
                    FROM orders 
                    WHERE status = 'completed'
                    AND MONTH(appointment_date) = MONTH(CURDATE())
                    AND YEAR(appointment_date) = YEAR(CURDATE())
                ")->fetchColumn();

                // 2. New Work Orders (Today)
                $stats['new_orders'] = (int)$pdo->query("
                    SELECT COUNT(*) 
                    FROM orders 
                    WHERE DATE(created_at) = CURDATE()
                ")->fetchColumn();

                // 3. Total Tyre Stock
                $stats['total_stock'] = (int)$pdo->query("
                    SELECT IFNULL(SUM(stock), 0) 
                    FROM tyres
                ")->fetchColumn();

                // 4. Active Staff (Staff, Manager, Admin)
                $stats['active_staff'] = (int)$pdo->query("
                    SELECT COUNT(*) 
                    FROM users 
                    WHERE role IN ('staff', 'manager', 'admin')
                ")->fetchColumn();

                json_response($stats);
                break;

            /**
             * Fetches revenue data for the last 6 months (for line chart)
             */
            case 'revenue_chart':
                // 1. Initialize an array for the last 6 months with 0 revenue
                $months = [];
                for ($i = 5; $i >= 0; $i--) {
                    $date = new DateTime("first day of -$i months");
                    $month_key = $date->format('Y-m');
                    $months[$month_key] = 0; // '2025-06' => 0
                }

                // 2. Fetch actual revenue data from the DB
                // MODIFIED: Switched from 'appointment_date' to 'created_at'
                $sql = "SELECT 
                            DATE_FORMAT(created_at, '%Y-%m') AS month, 
                            SUM(amount) AS monthly_revenue 
                        FROM orders 
                        WHERE 
                            status = 'completed' AND 
                            created_at >= ?
                        GROUP BY month 
                        ORDER BY month ASC";
                
                $six_months_ago = (new DateTime("first day of -5 months"))->format('Y-m-d');
                $stmt = $pdo->prepare($sql);
                $stmt->execute([$six_months_ago]);
                $db_revenue = $stmt->fetchAll(PDO::FETCH_KEY_PAIR); // '2025-06' => 1200.50

                // 3. Merge db data into our 6-month array
                $months = array_merge($months, $db_revenue);

                // 4. Reformat for Chart.js
                $revenue_data = [];
                foreach ($months as $month => $revenue) {
                    $revenue_data[] = ['month' => $month, 'monthly_revenue' => (float)$revenue];
                }

                json_response($revenue_data);
                break;

            /**
             * Fetches counts for each order status (for doughnut chart)
             */
            case 'order_status_chart':
                // MODIFIED: Added 'WHERE draft = 0' to exclude draft orders from the count
                $sql = "SELECT status, COUNT(*) as status_count 
                        FROM orders 
                        WHERE draft = 0
                        GROUP BY status";
                $status_data = $pdo->query($sql)->fetchAll(PDO::FETCH_ASSOC);
                json_response($status_data);
                break;

            /**
             * Fetches the 4 most recent completed transactions
             */
            case 'recent_transactions':
                // MODIFIED: Added date range (last 7 days)
                $sql = "SELECT o.id, u.fullname as client, o.amount 
                        FROM orders o
                        LEFT JOIN users u ON o.user_id = u.id
                        WHERE o.status = 'completed'
                          AND o.created_at >= CURDATE() - INTERVAL 7 DAY
                        ORDER BY o.created_at DESC
                        LIMIT 4";
                $transactions = $pdo->query($sql)->fetchAll(PDO::FETCH_ASSOC);
                json_response($transactions);
                break;
                
            // REMOVED: The old 'notifications' action. This is now handled by notification.php.
            // Old notification code removed here
            
            default:
                json_error('Unknown action', 404);
                break;
        }

    } catch (\PDOException $e) {
        // Catch any database errors
        json_error('Database error: ' . $e->getMessage(), 500);
    } catch (\Exception $e) {
        // Catch any other general errors
        json_error('An unexpected error occurred: ' . $e->getMessage(), 500);
    }

    // Stop script execution if an action was handled
    exit;
}

// --- PHP Variable Injection for Absolute Path ---
// We assume the application base path might be needed for file requests
$notification_endpoint = './notification.php?action=get_notifications';
if (isset($_SERVER['REQUEST_URI'])) {
    $uri_parts = explode('/', trim($_SERVER['REQUEST_URI'], '/'));
    // If the last part is the filename, remove it to get the directory path
    if (end($uri_parts) === 'dashboard.php') {
        array_pop($uri_parts);
    }
    // Reconstruct the path and append the notification file name
    $base_dir = implode('/', $uri_parts);
    $notification_endpoint = '/' . trim($base_dir, '/') . '/notification.php?action=get_notifications';
}

/**
 * ===================================================================
 * FRONTEND HTML & JAVASCRIPT (Original dashboard.php)
 * ===================================================================
 */
?>
<!DOCTYPE html>
<html lang="en" class="dark">
<head>
<meta charset="utf-8"/>
<meta content="width=device-width, initial-scale=1.0" name="viewport"/>
<title>Manager Main Dashboard</title>
<link href="../../assets/css/global.css" rel="stylesheet"/>
<link href="https://fonts.googleapis.com/css2?family=Orbitron:wght@400;500;700&display=swap" rel="stylesheet"/>
<link href="https://fonts.googleapis.com/css2?family=Roboto:wght@400;700&display=swap" rel="stylesheet"/>
<link href="https://fonts.googleapis.com/icon?family=Material+Icons" rel="stylesheet"/>
<script src="https://cdn.tailwindcss.com?plugins=forms,typography"></script>
<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.0/dist/chart.umd.min.js"></script>
<script>
    // --- JAVASCRIPT PATH VARIABLE INJECTION ---
    const NOTIFICATION_ENDPOINT_URL = '<?php echo $notification_endpoint; ?>'; 
    // Example value: '/manager/notification.php?action=get_notifications'

    // --- EXACT Tailwind config copied from staff.php for theme consistency ---
    tailwind.config = {
        darkMode: "class",
        theme: {
            extend: {
                colors: {
                    'primary': '#00e5ff',
                    'success': '#10b981', // green-500
                    'warning': '#f59e0b', // amber-500
                    'danger': '#ef4444',  // red-500
                    'info': '#3b82f6', // blue-500 for info/messages
                },
                fontFamily: {
                    display: ['Orbitron', 'sans-serif'],
                    body: ['Roboto', 'sans-serif'],
                },
                boxShadow: {
                    'glow-primary': '0 0 10px 2px rgba(0, 229, 255, 0.5)',
                    'glow-primary-hover': '0 0 15px 5px rgba(0, 229, 255, 0.7)',
                    'glow-danger': '0 0 10px 2px rgba(239, 68, 68, 0.5)', 
                    'glow-danger-hover': '0 0 15px 5px rgba(239, 68, 68, 0.7)', 
                },
                borderColor: theme => ({
                    ...theme('colors'),
                    'border-color': 'rgba(0, 229, 255, 0.3)', // A subtle border color for dark mode
                    'danger-border-color': 'rgba(239, 68, 68, 0.3)', 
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
                    '.danger-button': {
                        backgroundColor: theme('colors.danger'),
                        color: theme('colors.white'),
                        fontWeight: theme('fontWeight.bold'),
                        padding: '0.75rem 1.5rem',
                        borderRadius: theme('borderRadius.full'),
                        transition: 'all 0.3s ease-in-out',
                        boxShadow: theme('boxShadow.glow-danger'),
                        '&:hover': {
                            boxShadow: theme('boxShadow.glow-danger-hover'),
                            backgroundColor: theme('colors.danger'),
                            transform: 'translateY(-2px)',
                        },
                        '&:active': {
                            transform: 'translateY(0)',
                        }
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
                        fontSize: '0.75rem',
                    },
                    '.icon-button': {
                        backgroundColor: theme('backgroundColor.bg-light'),
                        color: theme('textColor.primary'),
                        padding: '0.5rem',
                        borderRadius: theme('borderRadius.lg'),
                        transition: 'all 0.2s ease-in-out',
                        '&:hover': {
                            backgroundColor: theme('backgroundColor.bg-main'),
                            boxShadow: theme('boxShadow.glow-primary'),
                        }
                    },
                    '.icon-button-danger': {
                        backgroundColor: theme('backgroundColor.bg-light'),
                        color: theme('textColor.danger'),
                        padding: '0.5rem',
                        borderRadius: theme('borderRadius.lg'),
                        transition: 'all 0.2s ease-in-out',
                        '&:hover': {
                            backgroundColor: theme('backgroundColor.bg-main'),
                            boxShadow: theme('boxShadow.glow-danger'),
                        }
                    }
                });
            }
        ],
    };
</script>
<style>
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
    .data-card {
        padding: 1.5rem;
    }
    .data-card-title {
        font-family: 'Orbitron', sans-serif;
        color: var(--text-secondary);
        font-size: 0.875rem;
    }
    .data-card-value {
        font-family: 'Orbitron', sans-serif;
        color: var(--primary);
        font-size: 2.25rem;
        font-weight: 700;
        margin-top: 0.25rem;
        /* Added for loading state */
        min-height: 36px; 
    }
    .chart-container {
        position: relative;
        height: 350px;
        width: 100%;
    }
    #chart-modal .chart-container {
        height: 500px;
    }
    /* Simple skeleton loader for card text */
    .skeleton-text {
        background-color: var(--bg-light);
        color: transparent;
        border-radius: 4px;
        animation: pulse 1.5s cubic-bezier(0.4, 0, 0.6, 1) infinite;
    }
    @keyframes pulse {
        0%, 100% { opacity: 1; }
        50% { opacity: .5; }
    }
</style>
</head>
<body class="bg-bg-main font-body text-text-main antialiased dashboard-container">

<div class="flex">
    <aside class="w-64 fixed top-0 left-0 h-full bg-bg-card border-r border-border-color p-4 flex flex-col z-30">
        <div class="text-2xl font-display text-primary mb-8 border-b border-border-color pb-4">
            Manager Portal
        </div>
        <nav class="space-y-2 flex-grow">
            <a href="dashboard.php" class="flex items-center sidebar-link active p-3">
                <span class="material-icons mr-3 text-lg">dashboard</span>
                Dashboard
            </a>
            <a href="staff.php" class="flex items-center sidebar-link p-3">
                <span class="material-icons mr-3 text-lg">group</span>
                Staff
            </a>
            <a href="orders.php" class="flex items-center sidebar-link p-3">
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

    <div class="flex-1 ml-64 p-8">
        <!-- ================================================================= -->
        <!-- START: HEADER (Updated to match staff.php structure)              -->
        <!-- ================================================================= -->
        <header class="flex justify-between items-center pb-6 border-b border-border-color/50 mb-8">
            <div>
                <h1 class="text-3xl font-display text-primary">Management Overview</h1>
                <!-- Dynamic Welcome message and role -->
                <span id="dashboard-user-name" class="text-lg text-secondary font-body">Welcome...</span>
            </div>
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
                        
                        <!-- DYNAMIC LIST CONTAINER (Simple dashboard version) -->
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
            <div class="grid grid-cols-1 md:grid-cols-4 gap-6">
                <div class="card data-card">
                    <p class="data-card-title">Total Revenue (This Month)</p>
                    <p class="data-card-value skeleton-text" id="stat-total-revenue">₱0</p>
                    <div class="flex items-center text-success text-sm mt-2" id="stat-total-revenue-desc">
                        <span class="material-icons text-base mr-1">trending_up</span>
                        Completed orders this month
                    </div>
                </div>
                <div class="card data-card">
                    <p class="data-card-title">New Work Orders (Today)</p>
                    <p class="data-card-value skeleton-text" id="stat-new-orders">0</p>
                    <div class="flex items-center text-warning text-sm mt-2" id="stat-new-orders-desc">
                        <span class="material-icons text-base mr-1">schedule</span>
                        Loading...
                    </div>
                </div>
                <div class="card data-card">
                    <p class="data-card-title">Total Tyre Stock</p>
                    <p class="data-card-value skeleton-text" id="stat-total-stock">0</p>
                    <div class="flex items-center text-primary text-sm mt-2" id="stat-total-stock-desc">
                        <span class="material-icons text-base mr-1">inventory_2</span>
                        All tyre units
                    </div>
                </div>
                <div class="card data-card">
                    <p class="data-card-title">Active Staff</p>
                    <p class="data-card-value skeleton-text" id="stat-active-staff">0</p>
                    <div class="flex items-center text-success text-sm mt-2" id="stat-active-staff-desc">
                        <span class="material-icons text-base mr-1">person_add_alt_1</span>
                        Staff & Manager accounts
                    </div>
                </div>
            </div>

            <div class="mt-8">
                <div class="lg:w-2/3 mx-auto">
                    <div id="revenue-chart-trigger" class="cursor-pointer group">
                        <h2 class="text-xl font-display text-text-main mb-4 border-b border-border-color/50 pb-2 group-hover:text-primary transition duration-200">Revenue Trends (Last 6 Months)</h2>
                    </div>
                    <div class="card p-6 chart-container">
                        <canvas id="revenueChart"></canvas>
                    </div>
                </div>
            </div>

            <div class="mt-8 grid grid-cols-1 lg:grid-cols-2 gap-6">
                 <div>
                    <h2 class="text-xl font-display text-text-main mb-4 border-b border-border-color/50 pb-2">Work Order Status Breakdown</h2>
                    <div class="card p-6 chart-container max-w-lg mx-auto">
                        <canvas id="workOrderStatusChart"></canvas>
                    </div>
                </div>
                <div>
                    <h2 class="text-xl font-display text-text-main mb-4 border-b border-border-color/50 pb-2">Recent Transactions</h2>
                    <div class="card p-0 overflow-hidden">
                        <div class="max-h-[380px] overflow-y-auto">
                            <table class="min-w-full divide-y divide-border-color/50">
                                <thead>
                                    <tr>
                                        <th class="table-header text-left">WO ID</th>
                                        <th class="table-header text-left">Client</th>
                                        <th class="table-header text-right">Amount (₱)</th>
                                    </tr>
                                </thead>
                                <tbody id="transactions-table-body" class="divide-y divide-border-color/50">
                                    <tr>
                                        <td colspan="3" class="p-4 text-center text-secondary">
                                            <span class="material-icons animate-spin mr-2">refresh</span>
                                            Loading transactions...
                                        </td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                        <div class="p-4 bg-bg-light/50 text-center border-t border-border-color/50">
                            <a href="payments.php" class="text-primary hover:underline text-sm font-bold flex items-center justify-center">
                                <span class="material-icons text-base mr-1">trending_flat</span>
                                View All Transactions
                            </a>
                        </div>
                    </div>
                </div>
            </div>

            <div class="mt-8 text-center">
                <button id="refresh-data-button" class="primary-button flex items-center mx-auto">
                    <span class="material-icons mr-2">refresh</span>
                    Refresh Manager Data
                </button>
            </div>
        </main>
    </div>
</div>

<!-- Include the profile/settings modal (assumed to be one level up, parallel to the manager/ folder) -->
<?php include '../settings.php'; ?>

<div id="chart-modal" class="fixed inset-0 z-[100] hidden items-center justify-center p-4 bg-black/90 backdrop-blur-sm transition-opacity duration-300 opacity-0">
    </div>

<!-- Include settings-modal.js (Now the inline script from settings.php is included above) -->
<!-- The file is actually settings.php, which contains the script. -->
<!-- <script src="../../assets/js/settings-modal.js"></script> --> 

<script>
    // --- Chart.js Global Instances ---
    let revenueChartInstance = null;
    let workOrderStatusChartInstance = null;
    let modalRevenueChartInstance = null; // For the popup modal

    // --- Utility Functions (Currency, Loading, etc.) ---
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

    const formatCurrencyShort = (value) => {
        if (typeof value !== 'number') {
            value = parseFloat(value) || 0;
        }
        return new Intl.NumberFormat('en-PH', {
            style: 'currency',
            currency: 'PHP',
            minimumFractionDigits: 0,
            maximumFractionDigits: 0
        }).format(value);
    };

    function showLoading(button, message = "Loading...") {
        button.disabled = true;
        button.innerHTML = `<span class="material-icons animate-spin mr-2">refresh</span> ${message}`;
    }

    function showSuccess(button, message = "Data Refreshed", originalText) {
        button.disabled = true;
        button.innerHTML = `<span class="material-icons mr-2">check</span> ${message}`;
        setTimeout(() => hideLoading(button, originalText), 2000); 
    }
    
    function showError(button, message = "Refresh Failed", originalText) {
        button.disabled = true;
        button.innerHTML = `<span class="material-icons mr-2">error</span> ${message}`;
        
        // Also show error states in the dynamic sections
        const transactionsBody = document.getElementById('transactions-table-body');
        if(transactionsBody) {
            transactionsBody.innerHTML = `<tr><td colspan="3" class="p-4 text-center text-danger">${message}</td></tr>`;
        }
        
        setTimeout(() => hideLoading(button, originalText), 3000); 
    }

    function hideLoading(button, originalText) {
         button.disabled = false;
         button.innerHTML = `<span class="material-icons mr-2">refresh</span> ${originalText}`;
    }

    // --- UI Update Functions ---

    function updateStatCards(stats) {
        document.getElementById('stat-total-revenue').textContent = formatCurrencyShort(stats.total_revenue || 0);
        document.getElementById('stat-total-revenue').classList.remove('skeleton-text');
        
        document.getElementById('stat-new-orders').textContent = stats.new_orders || 0;
        document.getElementById('stat-new-orders').classList.remove('skeleton-text');
        
        document.getElementById('stat-total-stock').textContent = stats.total_stock || 0;
        document.getElementById('stat-total-stock').classList.remove('skeleton-text');
        
        document.getElementById('stat-active-staff').textContent = stats.active_staff || 0;
        document.getElementById('stat-active-staff').classList.remove('skeleton-text');

        // Update sub-text for new orders
        const newOrdersDesc = document.getElementById('stat-new-orders-desc');
        if (stats.new_orders > 0) {
             newOrdersDesc.innerHTML = `<span class="material-icons text-base mr-1">schedule</span> ${stats.new_orders} new today`;
             newOrdersDesc.className = "flex items-center text-danger text-sm mt-2"; // Use danger for urgent new orders
        } else {
             newOrdersDesc.innerHTML = `<span class="material-icons text-base mr-1">check_circle</span> No new orders today`;
             newOrdersDesc.className = "flex items-center text-success text-sm mt-2";
        }
    }

    function updateRevenueChart(chartData) {
        const ctx = document.getElementById('revenueChart').getContext('2d');
        const labels = chartData.map(d => new Date(d.month + '-02').toLocaleString('default', { month: 'short', year: '2-digit' }));
        const data = chartData.map(d => d.monthly_revenue);

        if (revenueChartInstance) {
            revenueChartInstance.destroy();
        }

        revenueChartInstance = new Chart(ctx, {
            type: 'line',
            data: {
                labels: labels,
                datasets: [{
                    label: 'Monthly Revenue (₱)',
                    data: data,
                    borderColor: '#00e5ff',
                    backgroundColor: 'rgba(0, 229, 255, 0.1)',
                    borderWidth: 2,
                    pointBackgroundColor: '#00e5ff',
                    tension: 0.4,
                    fill: true,
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: {
                    legend: { display: false },
                    tooltip: {
                        backgroundColor: 'rgba(26, 42, 68, 0.9)',
                        titleFont: { family: 'Orbitron, sans-serif' },
                        bodyFont: { family: 'Roboto, sans-serif' },
                        borderColor: '#00e5ff',
                        borderWidth: 1,
                        cornerRadius: 8,
                        callbacks: {
                            label: (context) => formatCurrency(context.raw),
                        }
                    }
                },
                scales: {
                    x: {
                        ticks: { color: '#8899a8' },
                        grid: { display: false }
                    },
                    y: {
                        ticks: {
                            color: '#8899a8',
                            callback: (value) => formatCurrencyShort(value)
                        },
                        grid: { color: 'rgba(0, 229, 255, 0.1)' }
                    }
                }
            }
        });
    }

    function updateOrderStatusChart(statusData) {
        const ctx = document.getElementById('workOrderStatusChart').getContext('2d');

        const labels = [];
        const data = [];
        const colors = [];

        // Updated color mapping to match status badges
        const colorMap = {
            'pending': '#ef4444',     // danger
            'in-progress': '#10b981', // success
            'completed': '#00e5ff',   // primary
            'complete': '#00e5ff',    // alias for completed
            'on-hold': '#f59e0b',    // warning
            'cancelled': '#8899a8'    // secondary
        };

        statusData.forEach(item => {
            const label = item.status.charAt(0).toUpperCase() + item.status.slice(1);
            labels.push(label);
            data.push(item.status_count);
            const statusKey = item.status.toLowerCase();
            colors.push(colorMap[statusKey] || '#c9d1d9');
        });

        if (workOrderStatusChartInstance) {
            workOrderStatusChartInstance.destroy();
        }

        workOrderStatusChartInstance = new Chart(ctx, {
            type: 'doughnut',
            data: {
                labels: labels,
                datasets: [{
                    data: data,
                    backgroundColor: colors,
                    borderColor: '#0a192f',
                    borderWidth: 2,
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                cutout: '70%',
                plugins: {
                    legend: {
                        position: 'bottom',
                        labels: {
                            color: '#c9d1d9',
                            font: { family: 'Roboto, sans-serif' }
                        }
                    },
                    tooltip: {
                        backgroundColor: 'rgba(26, 42, 68, 0.9)',
                        titleFont: { family: 'Orbitron, sans-serif' },
                        bodyFont: { family: 'Roboto, sans-serif' },
                        borderColor: '#00e5ff',
                        borderWidth: 1,
                        cornerRadius: 8,
                        callbacks: {
                            label: (context) => ` ${context.label}: ${context.raw} orders`,
                        }
                    }
                }
            }
        });
    }

    function updateTransactionsTable(transactions) {
        const tbody = document.getElementById('transactions-table-body');
        tbody.innerHTML = ''; // Clear loading state

        if (!transactions || transactions.length === 0) {
            tbody.innerHTML = `<tr><td colspan="3" class="p-4 text-center text-secondary">No recent transactions found.</td></tr>`;
            return;
        }

        transactions.forEach(tx => {
            const row = document.createElement('tr');
            row.className = 'hover:bg-bg-light/50 transition duration-150';
            row.innerHTML = `
                <td class="p-4 text-text-main font-bold">WO#${tx.id}</td>
                <td class="p-4 text-secondary">${tx.client || 'N/A'}</td>
                <td class="p-4 text-right text-success font-bold">${formatCurrency(tx.amount)}</td>
            `;
            tbody.appendChild(row);
        });
    }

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
     * New function to specifically fetch notifications from notification.php
     * FIX: Uses the NOTIFICATION_ENDPOINT_URL global variable for reliable path resolution.
     */
    async function fetchNotifications() {
        const countSpan = document.getElementById('notification-count');
        const list = document.getElementById('notification-dropdown-list');
        list.innerHTML = `<div class="px-4 py-3 text-sm text-secondary">Loading...</div>`;
        countSpan.classList.add('hidden');
        
        // Use the PHP-injected absolute path variable
        const notificationUrl = NOTIFICATION_ENDPOINT_URL;

        try {
            const res = await fetch(notificationUrl);
            
            if (!res.ok) {
                 const errorText = await res.text();
                 console.error('Notification Fetch Error - HTTP Status:', res.status, 'Response Body:', errorText.substring(0, 200));
                 
                 let errorMessage = `HTTP Error ${res.status} (${res.statusText || 'Not Found'}).`;
                 
                 try {
                     const errorJson = JSON.parse(errorText);
                     if (errorJson.message) {
                         errorMessage = `Error: ${errorJson.message}`;
                     }
                 } catch (e) {
                     // Response was not JSON, stick to HTTP error message
                 }

                 throw new Error(errorMessage);
            }
            
            const json = await res.json();
            
            if (json.status !== 'success') {
                 console.error('Notification Backend Error:', json.message || 'Unknown backend error.');
                 throw new Error(json.message || 'Notification backend returned an error');
            }
            
            updateNotifications(json.data);
            return true; // Indicate success
            
        } catch (error) {
            console.error('Failed to fetch notifications:', error.message);
            // Show error state in notification dropdown
            const countSpan = document.getElementById('notification-count');
            const list = document.getElementById('notification-dropdown-list');
            
            // Use the error message reported from the fetch catch block
            const displayError = error.message.replace('Notification backend returned an error', 'Server Error');
            
            list.innerHTML = `<div class="p-3 bg-danger/20 text-danger text-sm">
                                <span class="material-icons text-base align-bottom mr-1">error</span>
                                ${displayError}
                              </div>`;
            countSpan.textContent = '!';
            countSpan.classList.remove('hidden');
            countSpan.classList.add('flex');
            
            // Important: Re-throw the error so it can be caught by fetchDashboardData
            throw error; 
        }
    }


    // --- Main Data Fetching Function ---
    async function fetchDashboardData() {
        const refreshButton = document.getElementById('refresh-data-button');
        const originalButtonText = "Refresh Manager Data";
        showLoading(refreshButton);
        
        const backendURL = 'dashboard.php';
        let notificationSuccess = false;

        try {
            // Fetch notifications first (and handle its errors internally/display them)
            // Use await/catch here to allow the other parallel fetches to proceed even if notifications fail
            await fetchNotifications().then(() => {
                notificationSuccess = true;
            }).catch(e => {
                // Do not re-throw here, as fetchNotifications already logged/displayed the error
                console.warn('Notifications failed, proceeding with other dashboard data.');
            }); 
            
            // Fetch all other data in parallel
            const [statsRes, revenueRes, statusRes, transactionsRes] = await Promise.all([
                fetch(`${backendURL}?action=stats`),
                fetch(`${backendURL}?action=revenue_chart`),
                fetch(`${backendURL}?action=order_status_chart`),
                fetch(`${backendURL}?action=recent_transactions`),
            ]);

            const responses = [statsRes, revenueRes, statusRes, transactionsRes];
            for (const res of responses) {
                if (!res.ok) { 
                    throw new Error(`Network response was not ok (status: ${res.status}).`);
                }
            }

            const statsJson = await statsRes.json();
            const revenueJson = await revenueRes.json();
            const statusJson = await statusRes.json();
            const transactionsJson = await transactionsRes.json();

            const jsons = [statsJson, revenueJson, statusJson, transactionsJson];
            for (const json of jsons) {
                if (json.status !== 'success') {
                    throw new Error(json.message || 'Backend returned an error');
                }
            }

            // Update all UI components with new data
            updateStatCards(statsJson.data);
            updateRevenueChart(revenueJson.data);
            updateOrderStatusChart(statusJson.data);
            updateTransactionsTable(transactionsJson.data);
            // updateNotifications is now handled inside fetchNotifications()

            showSuccess(refreshButton, "Data Refreshed", originalButtonText);

        } catch (error) {
            console.error('Failed to fetch dashboard data:', error);
            showError(refreshButton, error.message || "Refresh Failed", originalButtonText);
            
            // Notification error handled in fetchNotifications()
        }
    }

    // --- START: PROFILE & DROPDOWN LOGIC (Copied from new staff.php) ---

    // Added: closeProfileDropdown function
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
            closeNotificationDropdown(); // Ensure only one dropdown is open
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
            // Note: Dashboard relies on fetchDashboardData on load/refresh for content
            dropdown.classList.remove('opacity-0', 'scale-95', 'pointer-events-none');
            dropdown.classList.add('opacity-100', 'scale-100', 'pointer-events-auto');
        }
    }

    /**
     * Loads profile data (name, avatar) into the dashboard header.
     * Copied from staff.php logic and adjusted paths.
     */
    async function loadDashboardProfileData() {
        try {
            // Fetch from dashboard.php?action=get_profile
            const res = await fetch('dashboard.php?action=get_profile'); 
            if (!res.ok) {
                const nameEl = document.getElementById('dashboard-user-name');
                if (nameEl) nameEl.textContent = 'Welcome, Guest';
                return;
            }
            const data = await res.json().then(j => j.data ? j.data : j); // Handle status:success wrapper
            if (data.error) {
                document.getElementById('dashboard-user-name').textContent = 'Welcome (Error)';
                return;
            }
            const nameEl = document.getElementById('dashboard-user-name');
            if (nameEl) {
                const displayName = data.fullname || data.email || 'Manager';
                // Update the display to show the name and role
                nameEl.innerHTML = `Welcome, <span class="font-bold">${displayName.split(' ')[0]}</span>`;
            }
            const avatarEl = document.getElementById('dashboard-user-avatar');
            if (avatarEl) {
                const defaultAvatar = 'https://placehold.co/32x32/0a192f/00e5ff?text=M';
                const profilePic = data.preferences && typeof data.preferences === 'object' ? data.preferences.profilePictureUrl : null;
                if (profilePic) {
                    // FIX: Path needs to be relative to the root, not the page. Assuming 'uploads/' is parallel to 'dashboard.php'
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
            const isDark = data.preferences && typeof data.preferences === 'object' ? data.preferences.isDarkMode === true : true;
            document.documentElement.classList.toggle('dark', isDark);
        } catch (e) {
            console.error('Error loading profile data:', e);
            const nameEl = document.getElementById('dashboard-user-name');
            if (nameEl) { nameEl.textContent = 'Welcome (Error)'; }
        }
    }
    window.loadDashboardProfileData = loadDashboardProfileData; // Expose globally for settings.php sync

    // --- END: PROFILE & DROPDOWN LOGIC ---

    function setActiveLink() {
        const currentPath = window.location.pathname.split('/').pop();
        const links = document.querySelectorAll('.sidebar-link');
        links.forEach(link => {
            const href = link.getAttribute('href').split('/').pop();
            // Check for both explicit filename and default dashboard load
            if (href === currentPath || (currentPath === '' && href === 'dashboard.php') || (currentPath === 'dashboard.php' && href === 'dashboard.php')) {
                link.classList.add('active');
            } else {
                link.classList.remove('active');
            }
        });
    }

    // --- Page Initialization ---
    window.onload = function() {
        setActiveLink();
        
        // Load Profile Data into header
        loadDashboardProfileData();

        // Fetch dashboard data (which now includes fetching notifications from notification.php)
        fetchDashboardData(); 

        // Attach global listeners for dropdown closing
        document.addEventListener('click', (event) => {
            const profileDropdown = document.getElementById('profile-dropdown');
            const profileButton = document.getElementById('profile-icon-button');
            const notificationDropdown = document.getElementById('notification-dropdown');
            const notificationButton = document.getElementById('notification-icon-button');

            // Close profile dropdown
            if (profileDropdown && profileButton && !profileDropdown.contains(event.target) && !profileButton.contains(event.target)) {
                closeProfileDropdown();
            }

            // Close notification dropdown
            if (notificationDropdown && notificationButton && !notificationDropdown.contains(event.target) && !notificationButton.contains(event.target)) {
                closeNotificationDropdown();
            }
        });

        // Attach listener for the refresh button
        document.getElementById('refresh-data-button').addEventListener('click', fetchDashboardData);
    };
</script>

</body>
</html>