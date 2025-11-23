<?php
// PHP BLOCK: Handle AJAX data requests
// This block runs if the script is called with ?action=get_data or any other action
if (isset($_REQUEST['action'])) {
    
    // --- FIX: Robust Session Start ---
    if (session_status() === PHP_SESSION_NONE && !headers_sent()) {
        session_start();
    }
    
    header('Content-Type: application/json');
    ini_set('display_errors', 0); // Hide errors for API response

    // IMPORTANT: Assuming config.php contains database connection ($pdo) setup.
    require_once __DIR__ .  '/../../config.php';

    $response = ['status' => 'error', 'message' => 'Failed to process request.'];

    try {
        $action = $_REQUEST['action']; 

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

        // Check if the original action is requested (only uses GET)
        if ($action === 'get_data') {
            // Determine the transaction log range from the request, default to 7 days
            $range = $_GET['range'] ?? '7_days';
            $interval = match ($range) {
                '6_months' => '6 MONTH',
                '5_months' => '5 MONTH',
                '4_months' => '4 MONTH',
                '3_months' => '3 MONTH',
                '2_months' => '2 MONTH',
                '1_month' => '1 MONTH',
                default => '7 DAY',
            };
            
            // --- 1. Get Payment Stats (FIXED BACKEND LOGIC) ---
            
            // Total Revenue (Current Month)
            $stmt_revenue = $pdo->query("
                SELECT SUM(amount) 
                FROM orders 
                WHERE payment_status IN ('paid', 'partial_paid', 'complete') 
                  AND MONTH(created_at) = MONTH(CURDATE()) AND YEAR(created_at) = YEAR(CURDATE())
            ");
            $revenue_month = $stmt_revenue->fetchColumn() ?? 0;
            
            // Pending Payments (Count) - Orders with 'pending' status
            $stmt_pending_count = $pdo->query("SELECT COUNT(id) FROM orders WHERE payment_status = 'pending'");
            $pending_count = $stmt_pending_count->fetchColumn() ?? 0;

            // Pending Payments (Total Remaining Amount)
            $stmt_pending_total = $pdo->query("SELECT SUM(remaining_amount) FROM orders WHERE payment_status IN ('pending', 'partial_paid')");
            $pending_total = $stmt_pending_total->fetchColumn() ?? 0;
            
            // --- 2. Get Recent Transactions Log (UPDATED to use dynamic range) ---
            $stmt_transactions = $pdo->query("
                SELECT 
                    o.id, 
                    u.fullname AS client_name,
                    o.amount,
                    o.payment_status AS status,
                    o.created_at
                FROM orders o
                JOIN users u ON o.user_id = u.id
                WHERE o.created_at >= DATE_SUB(CURDATE(), INTERVAL $interval)
                ORDER BY o.created_at DESC
                LIMIT 10
            ");
            $transactions = $stmt_transactions->fetchAll(PDO::FETCH_ASSOC);

            // --- 3. Get Monthly Revenue Chart Data (CHANGED to Last 6 Months) ---
            $stmt_chart = $pdo->query("
                SELECT 
                    DATE_FORMAT(created_at, '%Y-%m') AS month,
                    SUM(amount) AS monthly_revenue
                FROM orders
                WHERE payment_status IN ('paid', 'partial_paid', 'complete')
                  AND created_at >= DATE_SUB(NOW(), INTERVAL 6 MONTH)
                GROUP BY month
                ORDER BY month ASC
            ");
            $revenue_chart_data = $stmt_chart->fetchAll(PDO::FETCH_ASSOC);
            
            $response = [
                'status' => 'success',
                'data' => [
                    'stats' => [
                        'revenue_month' => $revenue_month,
                        'pending_count' => $pending_count,
                        'pending_total' => $pending_total
                    ],
                    'transactions' => $transactions,
                    'revenue_chart' => $revenue_chart_data
                ]
            ];
        } else {
             $response['message'] = 'Unknown action requested.';
        }

    } catch (PDOException $e) {
        error_log('Database error in payments_backend: ' . $e->getMessage());
        $response['message'] = 'A server error occurred while fetching data.';
    }

    echo json_encode($response);
    exit; // Stop execution after serving the JSON response
}
// END PHP BLOCK

// --- PHP Variable Injection for Absolute Path (Copied from staff.php) ---
$notification_endpoint = './notification.php?action=get_notifications';
if (isset($_SERVER['REQUEST_URI'])) {
    $uri_parts = explode('/', trim($_SERVER['REQUEST_URI'], '/'));
    if (end($uri_parts) === 'payments.php') {
        array_pop($uri_parts);
    }
    $base_dir = implode('/', $uri_parts);
    $notification_endpoint = '/' . trim($base_dir, '/') . '/notification.php?action=get_notifications';
}
?>
<!DOCTYPE html>
<html lang="en" class="dark">
<head>
<meta charset="utf-8"/>
<meta content="width=device-width, initial-scale=1.0" name="viewport"/>
<title>Manager Payments Dashboard</title>
<link href="../../assets/css/global.css" rel="stylesheet"/>
<link href="https://fonts.googleapis.com/css2?family=Orbitron:wght@400;500;700&display=swap" rel="stylesheet"/>
<link href="https://fonts.googleapis.com/icon?family=Material+Icons" rel="stylesheet"/>
<script src="https://cdn.tailwindcss.com?plugins=forms,typography"></script>
<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.0/dist/chart.umd.min.js"></script>
<script>
    // --- JAVASCRIPT PATH VARIABLE INJECTION ---
    const NOTIFICATION_ENDPOINT_URL = '<?php echo $notification_endpoint; ?>'; 
    const API_ENDPOINT = 'payments.php';
    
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
                    'glow-danger': '0 0 10px 2px rgba(239, 68, 68, 0.5)',
                    'glow-danger-hover': '0 0 15px 5px rgba(239, 68, 68, 0.7)',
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
    .data-card-value {
        font-family: 'Orbitron', sans-serif;
        color: var(--primary);
        font-size: 2.25rem;
        font-weight: 700;
        margin-top: 0.25rem;
        min-height: 36px; /* For loading */
    }
    .data-card-title {
        font-family: 'Orbitron', sans-serif;
        color: var(--text-secondary);
        font-size: 0.875rem;
    }
    .payment-status-badge {
        display: inline-block;
        padding: 0.25rem 0.75rem;
        border-radius: 9999px;
        font-size: 0.75rem;
        font-weight: 700;
        text-transform: uppercase;
        letter-spacing: 0.05em;
    }
    /* Updated to include 'partial_paid' */
    .payment-status-badge.paid, .payment-status-badge.complete, .payment-status-badge.partial_paid {
        background-color: rgba(16, 185, 129, 0.1);
        color: #10b981;
        border: 1px solid rgba(16, 185, 129, 0.5);
    }
    .payment-status-badge.pending {
        background-color: rgba(239, 68, 68, 0.1); /* danger */
        color: #ef4444; /* danger */
        border: 1px solid rgba(239, 68, 68, 0.5);
    }
    .payment-status-badge.in-progress {
        background-color: rgba(0, 229, 255, 0.1); /* primary */
        color: #00e5ff; /* primary */
        border: 1px solid rgba(0, 229, 255, 0.5);
    }
    .payment-status-badge.on-hold {
        background-color: rgba(245, 158, 11, 0.1); /* warning */
        color: #f59e0b; /* warning */
        border: 1px solid rgba(245, 158, 11, 0.5);
    }
    .payment-status-badge.failed, .payment-status-badge.cancelled {
        background-color: rgba(140, 140, 140, 0.1);
        color: #8899a8;
        border: 1px solid rgba(140, 140, 140, 0.5);
    }
    /* Skeleton loader from dashboard */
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
    /* --- NEW CSS TO HIDE SCROLLBAR --- */
    .hide-scrollbar {
        -ms-overflow-style: none;  /* IE and Edge */
        scrollbar-width: none;  /* Firefox */
    }
    .hide-scrollbar::-webkit-scrollbar {
        display: none;  /* Chrome, Safari and Opera */
    }
    /* Custom style for range dropdown to match aesthetic */
    #transaction-range-select {
        background-color: var(--bg-card);
        border: 1px solid var(--border-color);
        color: var(--text-main);
        padding: 0.4rem 0.8rem;
        border-radius: 0.5rem;
        font-size: 0.875rem;
        outline: none;
        transition: border-color 0.2s;
        appearance: none; /* Hide default arrow */
        background-image: url('data:image/svg+xml;utf8,<svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="rgb(0, 229, 255)"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"></path></svg>');
        background-repeat: no-repeat;
        background-position: right 0.5rem center;
        background-size: 1em;
        cursor: pointer;
    }
    #transaction-range-select:focus {
        border-color: var(--primary);
        box-shadow: 0 0 0 2px rgba(0, 229, 255, 0.5);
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
            <a href="orders.php" class="flex items-center sidebar-link p-3">
                <span class="material-icons mr-3 text-lg">build</span>
                Orders
            </a>
            <a href="inventory.php" class="flex items-center sidebar-link p-3">
                <span class="material-icons mr-3 text-lg">inventory_2</span>
                Inventory
            </a>
            <a href="payments.php" class="flex items-center sidebar-link active p-3">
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
        <!-- START: HEADER (Copied from staff.php)                             -->
        <!-- ================================================================= -->
        <header class="flex justify-between items-center pb-6 border-b border-border-color/50 mb-8">
            <h1 class="text-3xl font-display text-primary">Payments Overview</h1>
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
            <!-- Stat Cards -->
            <div class="grid grid-cols-1 md:grid-cols-2 gap-6 mb-8">
                <div class="card p-6">
                    <p class="data-card-title">Total Revenue (Month)</p>
                    <p class="data-card-value skeleton-text" id="stat-revenue-month">₱0</p>
                    <div class="flex items-center text-success text-sm mt-2">
                        <span class="material-icons text-base mr-1">trending_up</span>
                        Current Month
                    </div>
                </div>
                <div class="card p-6">
                    <p class="data-card-title">Pending Payments</p>
                    <p class="data-card-value skeleton-text" id="stat-pending-count">0</p>
                    <div class="flex items-center text-warning text-sm mt-2">
                        <span class="material-icons text-base mr-1">receipt</span>
                        Total Pending: <span id="stat-pending-total">₱0</span>
                    </div>
                </div>
            </div>

            <!-- Charts -->
            <div class="grid grid-cols-1 gap-6">
                <div>
                    <div id="revenue-chart-trigger" class="cursor-pointer group">
                        <!-- UPDATED CHART TITLE -->
                        <h2 class="text-xl font-display text-text-main mb-4 border-b border-border-color/50 pb-2 group-hover:text-primary transition duration-200" onclick="openChartModal(event)">Monthly Revenue Trend (Last 6 Months) <span class="material-icons text-sm align-middle ml-1 text-secondary group-hover:text-primary">zoom_out_map</span></h2>
                    </div>
                    <div class="card p-6 h-[400px] relative">
                        <canvas id="monthlyRevenueChart"></canvas>
                        <div id="revenue-chart-loader" class="absolute inset-0 flex items-center justify-center bg-bg-card/50">
                            <span class="material-icons text-primary text-3xl animate-spin">sync</span>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Transactions Log -->
            <div class="mt-8">
                <!-- Transaction Header and Dropdown -->
                <div class="flex justify-between items-center mb-4 border-b border-border-color/50 pb-2">
                    <h2 class="text-xl font-display text-text-main">Recent Transactions Log</h2>
                    <!-- UPDATED DROPDOWN OPTIONS -->
                    <select id="transaction-range-select">
                        <option value="7_days">Last 7 Days</option>
                        <option value="1_month">Last 1 Month</option>
                        <option value="2_months">Last 2 Months</option>
                        <option value="3_months">Last 3 Months</option>
                        <option value="4_months">Last 4 Months</option>
                        <option value="5_months">Last 5 Months</option>
                        <option value="6_months">Last 6 Months</option>
                    </select>
                </div>

                <div class="card p-0 overflow-hidden">
                    <!-- ADDED: hide-scrollbar class to remove scrollbar -->
                    <div class="max-h-[380px] overflow-y-auto hide-scrollbar">
                        <table class="min-w-full divide-y divide-border-color/50">
                            <thead>
                                <tr>
                                    <th class="table-header text-left">WO ID</th>
                                    <th class="table-header text-left">Client</th>
                                    <th class="table-header text-right">Amount (₱)</th>
                                    <th class="table-header text-left">Payment Status</th>
                                    <th class="table-header text-left">Date</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-border-color/50" id="transactions-table-body">
                                <!-- Loading state -->
                                <tr>
                                    <td colspan="5" class="p-4 text-center text-secondary">
                                        <span class="material-icons animate-spin">sync</span>
                                        Loading transactions...
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                    <!-- The View All link has been removed -->
                </div>
            </div>

            <!-- Refresh Button -->
            <div class="mt-8 text-center">
                <button id="refresh-payments-button" class="primary-button flex items-center mx-auto">
                    <span class="material-icons mr-2">refresh</span>
                    Refresh Payments Data
                </button>
            </div>
        </main>
    </div>
</div>

<!-- Chart Modal -->
<div id="payments-chart-modal" class="fixed inset-0 z-[100] hidden items-center justify-center p-4 bg-black/90 backdrop-blur-sm transition-opacity duration-300 opacity-0">
    <div class="bg-bg-card rounded-xl shadow-glow-primary w-full max-w-5xl p-6 relative transform scale-95 transition-transform duration-300">
        <button onclick="closeChartModal()" class="absolute top-4 right-4 text-primary hover:text-danger transition duration-200">
            <span class="material-icons text-3xl">close</span>
        </button>
        <!-- UPDATED MODAL CHART TITLE -->
        <h3 id="modal-chart-title" class="text-2xl font-display text-primary mb-4 pb-2 border-b border-border-color/50">Full Monthly Revenue Chart View (Last 6 Months)</h3>
        <div class="w-full h-[500px] chart-container">
            <canvas id="modalMonthlyRevenueChart"></canvas>
        </div>
        <div class="mt-4 text-secondary text-sm">
            This detailed view provides a comprehensive breakdown of monthly revenue performance. Click the close button or press ESC to return to the dashboard.
        </div>
    </div>
</div>

<?php 
// Include the profile/settings modal (assumed to be one level up, parallel to the manager/ folder)
include '../settings.php'; 
?>

<!-- BEGIN: INLINE JAVASCRIPT LOGIC -->
<script>
// --- Global State and Chart Instances ---
let revenueChartInstance = null;
let modalRevenueChartInstance = null;
let revenueChartDataStore = { labels: [], datasets: [] }; // Store for modal
let currentRange = '7_days'; // New state variable for transaction range

// --- DOM Elements for Settings/Notifications (Copied from staff.php) ---
const settingsModal = document.getElementById('settings-modal');
const settingsModalContent = document.getElementById('settings-modal-content');
const settingsForm = document.getElementById('settings-form');
const settingsMessage = document.getElementById('settings-message');
const settingsSaveButton = document.getElementById('settings-save-button');
const profilePicInput = document.getElementById('profile-picture-upload');
const profilePicPreview = document.getElementById('profile-picture-preview');

// --- Helper Functions ---
const formatCurrency = (value) => {
    if (typeof value !== 'number') {
        value = parseFloat(value) || 0;
    }
    return new Intl.NumberFormat('en-PH', {
        style: 'currency',
        currency: 'PHP',
        minimumFractionDigits: 2
    }).format(value);
};

const formatDate = (dateString) => {
    if (!dateString) return 'N/A';
    // Use 'en-US' or similar format that's clear, e.g., 'MMM DD, YYYY'
    return new Date(dateString).toLocaleDateString('en-US', {
        year: 'numeric',
        month: 'short',
        day: 'numeric'
    });
};

const getStatusInfo = (status) => {
    const s = (status || 'pending').toLowerCase();
    switch (s) {
        case 'paid':
        case 'complete':
            return { text: 'Paid', cssClass: 'paid' };
        case 'partial_paid':
            return { text: 'Partial Paid', cssClass: 'partial_paid' };
        case 'pending':
            return { text: 'Pending', cssClass: 'pending' };
        case 'failed':
            return { text: 'Failed', cssClass: 'failed' };
        case 'canceled':
            return { text: 'Canceled', cssClass: 'cancelled' };
        default:
            return { text: s.charAt(0).toUpperCase() + s.slice(1), cssClass: 'pending' };
    }
};

// Button Loading State Helpers
function showLoading(button, message = "Loading...") {
    button.disabled = true;
    button.innerHTML = `<span class="material-icons animate-spin mr-2">sync</span> ${message}`;
}
function showSuccess(button, message = "Data Refreshed", originalText) {
    button.disabled = true;
    button.innerHTML = `<span class="material-icons mr-2">check</span> ${message}`;
    setTimeout(() => hideLoading(button, originalText), 2000); 
}
function showError(button, message = "Refresh Failed", originalText) {
    button.disabled = true;
    button.innerHTML = `<span class="material-icons mr-2">error</span> ${message}`;
    setTimeout(() => hideLoading(button, originalText), 3000); 
}
function hideLoading(button, originalText) {
    button.disabled = false;
    button.innerHTML = `<span class="material-icons mr-2">refresh</span> ${originalText}`;
}

// Custom Toast/Notification Function (Copied from staff.php)
function showCustomMessage(title, message, type = 'success') {
    const container = document.getElementById('custom-message-container');
    if (!container) return;
    const id = 'toast-' + Math.random().toString(36).substr(2, 9);
    
    let bgColor, textColor, icon, iconColor;
    switch (type) {
        case 'danger':
        case 'error': // Added error case
            bgColor = 'bg-danger/20'; textColor = 'text-danger'; icon = 'error'; iconColor = 'text-danger';
            break;
        case 'warning':
            bgColor = 'bg-warning/20'; textColor = 'text-warning'; icon = 'warning'; iconColor = 'text-warning';
            break;
        default:
            bgColor = 'bg-success/20'; textColor = 'text-success'; icon = 'check_circle'; iconColor = 'text-success';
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
        messageEl.addEventListener('animationend', () => messageEl.remove());
    }, 5000);
}

// --- Data Population Functions ---

function updateStatCards(stats) {
    const revenueCard = document.getElementById('stat-revenue-month');
    const pendingCountCard = document.getElementById('stat-pending-count');
    const pendingTotalEl = document.getElementById('stat-pending-total');

    revenueCard.textContent = formatCurrency(stats.revenue_month || 0);
    revenueCard.classList.remove('skeleton-text');

    pendingCountCard.textContent = stats.pending_count || 0;
    pendingCountCard.classList.remove('skeleton-text');
    
    pendingTotalEl.textContent = formatCurrency(stats.pending_total || 0);
}

function renderTransactionsTable(transactions) {
    const tableBody = document.getElementById('transactions-table-body');
    if (transactions.length === 0) {
        tableBody.innerHTML = `
            <tr><td colspan="5" class="p-4 text-center text-secondary">
                No recent transactions found in this period.
            </td></tr>`;
        return;
    }
    
    tableBody.innerHTML = transactions.map(tx => {
        const statusInfo = getStatusInfo(tx.status); 
        
        return `
            <tr class="hover:bg-bg-light/50 transition duration-150">
                <td class="p-4 text-secondary font-mono">WO#${tx.id}</td>
                <td class="p-4 text-text-main font-bold">${tx.client_name || 'N/A'}</td>
                <td class="p-4 text-right text-success font-bold">${formatCurrency(tx.amount)}</td>
                <td class="p-4"><span class="payment-status-badge ${statusInfo.cssClass}">${statusInfo.text}</span></td>
                <td class="p-4 text-secondary">${formatDate(tx.created_at)}</td>
            </tr>
        `;
    }).join('');
}

// --- Chart Drawing Functions ---

function drawMonthlyRevenueChart(chartData) {
    const ctx = document.getElementById('monthlyRevenueChart');
    if (!ctx) return;
    document.getElementById('revenue-chart-loader').style.display = 'flex';

    // Process data
    const labels = chartData.map(d => new Date(d.month + '-02').toLocaleString('default', { month: 'short', year: '2-digit' }));
    const data = chartData.map(d => d.monthly_revenue);
    
    // Store for modal
    revenueChartDataStore = {
        labels: labels,
        datasets: [{
            label: 'Monthly Revenue (PHP)',
            data: data,
            borderColor: '#00e5ff',
            backgroundColor: 'rgba(0, 229, 255, 0.2)',
            tension: 0.4,
            fill: true,
            pointBackgroundColor: '#00e5ff',
            pointBorderColor: '#0a192f',
            pointHoverRadius: 6,
            borderWidth: 3,
        }]
    };

    if (revenueChartInstance) revenueChartInstance.destroy();
    
    revenueChartInstance = new Chart(ctx, {
        type: 'line',
        data: revenueChartDataStore,
        options: {
            responsive: true,
            maintainAspectRatio: false,
            plugins: {
                legend: { display: false },
                tooltip: {
                    callbacks: {
                        label: (context) => `${context.dataset.label}: ${formatCurrency(context.raw)}`
                    },
                    backgroundColor: 'rgba(26, 42, 68, 0.9)',
                    titleColor: '#00e5ff',
                    bodyColor: '#c9d1d9',
                    borderColor: '#00e5ff',
                    borderWidth: 1,
                    cornerRadius: 8,
                }
            },
            scales: {
                y: {
                    grid: { color: 'rgba(0, 229, 255, 0.1)' },
                    ticks: {
                        color: '#8899a8',
                        callback: (value) => '₱' + (value / 1000).toFixed(0) + 'k'
                    },
                    title: { display: true, text: 'Revenue (PHP)', color: '#00e5ff', font: { size: 14 } }
                },
                x: {
                    grid: { display: false },
                    ticks: { color: '#8899a8' }
                }
            }
        }
    });
    document.getElementById('revenue-chart-loader').style.display = 'none';
}

window.drawModalMonthlyRevenueChart = function() {
    const ctx = document.getElementById('modalMonthlyRevenueChart');
    if (!ctx) return;
    if (modalRevenueChartInstance) modalRevenueChartInstance.destroy();
    
    modalRevenueChartInstance = new Chart(ctx, {
        type: 'line',
        data: revenueChartDataStore, // Use the stored data
        options: {
            responsive: true,
            maintainAspectRatio: false,
            plugins: {
                legend: { display: true, labels: { color: '#c9d1d9' } },
                tooltip: {
                    callbacks: {
                        label: (context) => formatCurrency(context.raw),
                    },
                    backgroundColor: 'rgba(26, 42, 68, 0.9)',
                    titleColor: '#00e5ff',
                    bodyColor: '#c9d1d9',
                    borderColor: '#00e5ff',
                    borderWidth: 1,
                    cornerRadius: 8,
                }
            },
            scales: {
                y: {
                    grid: { color: 'rgba(0, 229, 255, 0.15)' },
                    ticks: {
                        color: '#8899a8',
                        callback: (value) => formatCurrency(value) // Show full value
                    },
                    title: { display: true, text: 'Revenue (PHP)', color: '#00e5ff', font: { size: 16 } }
                },
                x: {
                    grid: { display: false },
                    ticks: { color: '#8899a8' }
                }
            }
        }
    });
}

// --- Main Data Fetching Function ---
async function fetchPaymentsData() {
    const refreshButton = document.getElementById('refresh-payments-button');
    const originalButtonText = "Refresh Payments Data";
    showLoading(refreshButton);

    // Set loading states
    document.getElementById('revenue-chart-loader').style.display = 'flex';
    document.getElementById('transactions-table-body').innerHTML = `
        <tr><td colspan="5" class="p-4 text-center text-secondary">
            <span class="material-icons animate-spin">sync</span> Loading transactions...
        </td></tr>`;
    document.getElementById('stat-revenue-month').classList.add('skeleton-text');
    document.getElementById('stat-pending-count').classList.add('skeleton-text');

    try {
        // Construct the URL with the current range selected
        const fetchUrl = `${API_ENDPOINT}?action=get_data&range=${currentRange}`;
        
        const response = await fetch(fetchUrl);
        if (!response.ok) throw new Error(`HTTP error! status: ${response.status}`);
        
        const result = await response.json();
        if (result.status !== 'success') throw new Error(result.message || 'Failed to load data');
        
        const data = result.data;

        // Populate all dynamic elements
        updateStatCards(data.stats);
        renderTransactionsTable(data.transactions);
        drawMonthlyRevenueChart(data.revenue_chart);
        
        showSuccess(refreshButton, "Data Refreshed", originalButtonText);

    } catch (error) {
        console.error('Error fetching payments data:', error);
        showError(refreshButton, "Refresh Failed", originalButtonText);
        document.getElementById('transactions-table-body').innerHTML = `
            <tr><td colspan="5" class="p-4 text-center text-danger">
                <span class="material-icons mr-2">error</span> Failed to load transactions.
            </td></tr>`;
    } finally {
        // Hide loaders regardless of outcome
        document.getElementById('revenue-chart-loader').style.display = 'none';
        document.getElementById('stat-revenue-month').classList.remove('skeleton-text');
        document.getElementById('stat-pending-count').classList.remove('skeleton-text');
    }
}

// --- PROFILE & DROPDOWN LOGIC (Integrated from staff.php) ---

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
        // Fetch from payments.php?action=get_profile
        const res = await fetch(`${API_ENDPOINT}?action=get_profile`); 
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


// --- NOTIFICATION LOGIC (Integrated from orders.php) ---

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
    
// --- START: SETTINGS MODAL LOGIC (Integrated from orders.php) ---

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
        // Fetch from payments.php?action=get_profile
        const res = await fetch(`${API_ENDPOINT}?action=get_profile`); 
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
    
    // 2. Wire up transaction range selector
    const rangeSelect = document.getElementById('transaction-range-select');
    if (rangeSelect) {
        rangeSelect.value = currentRange; // Set initial value
        rangeSelect.addEventListener('change', (event) => {
            currentRange = event.target.value;
            fetchPaymentsData();
        });
    }

    // 3. Fetch dynamic data
    fetchPaymentsData();
    
    // 4. Wire up refresh button
    document.getElementById('refresh-payments-button').addEventListener('click', fetchPaymentsData);
    
    // 5. Attach global listeners for dropdown closing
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

});

// Chart Modal logic (specific to this page)
function openChartModal(event) {
    event.preventDefault();
    const modal = document.getElementById('payments-chart-modal');
    if (modal) {
        modal.classList.remove('hidden', 'opacity-0');
        modal.classList.add('flex');
        setTimeout(() => {
            modal.classList.remove('opacity-0');
            modal.querySelector('div').classList.remove('scale-95');
            if (window.drawModalMonthlyRevenueChart) {
                window.drawModalMonthlyRevenueChart();
            }
        }, 50);
    }
}
function closeChartModal() {
    const modal = document.getElementById('payments-chart-modal');
    if (modal) {
        modal.classList.add('opacity-0');
        modal.querySelector('div').classList.add('scale-95');
        setTimeout(() => {
            modal.classList.add('hidden');
            modal.classList.remove('flex');
        }, 300);
    }
}
document.addEventListener('keydown', (event) => {
    if (event.key === 'Escape') {
        closeChartModal();
    }
});

</script>
</body>
</html>