<?php
// =================================================================
// START: BACKEND LOGIC (Merged from inventory_backend.php)
// =================================================================

// Check if this is an API request (e.g., ?action=get_tyres)
if (isset($_REQUEST['action'])) {
    
    // --- FIX: Robust Session Start ---
    if (session_status() === PHP_SESSION_NONE && !headers_sent()) {
        session_start();
    }
    
    // --- Start of Merged Backend Logic ---
    header('Content-Type: application/json');
    ini_set('display_errors', 0); // Disable error display for JSON output
    
    // The original path was relative to the backend folder.
    // This new path is relative to this file's (inventory.php) location in /manager/
    // So __DIR__ is /manager/, and ../../config.php points to the root.
    require_once __DIR__ . '/../../config.php';
    
    // Set up utility functions for JSON response
    function json_response($data) {
        echo json_encode(['status' => 'success', 'data' => $data]);
        exit;
    }

    function json_error($message, $code = 400) {
        http_response_code($code);
        echo json_encode(['status' => 'error', 'message' => $message]);
        exit;
    }

    $response = ['status' => 'error', 'message' => 'Invalid request'];

    try {
        $action = $_REQUEST['action']; // We already know 'action' is set

        // --- NEW: ACTION FOR PROFILE SYNC (Copied from staff.php) ---
        if ($action == 'get_profile') {
            $user_id = $_SESSION['user_id'] ?? null;
            if (!$user_id) {
                json_error('User not authenticated.', 401);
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
        // --- END NEW ACTION ---

        } elseif ($action == 'get_tyres') {
            // --- 1. Get Tyre Inventory ---
            $stmt = $pdo->query("
                SELECT 
                    id, 
                    brand, 
                    title, 
                    size, 
                    stock, 
                    prices, 
                    category 
                FROM tyres
                ORDER BY brand, title
            ");
            $tyres = $stmt->fetchAll(PDO::FETCH_ASSOC);

            // Decode JSON prices for easier frontend use
            foreach ($tyres as &$tyre) {
                $tyre['prices'] = json_decode($tyre['prices'], true);
                // Add a simple 'unit_price' field, e.g., passenger price
                $tyre['unit_price'] = $tyre['prices']['passenger'] ?? 'N/A';
            }

            $response = [
                'status' => 'success',
                'data' => $tyres
            ];

        } elseif ($action == 'add_stock' && $_SERVER['REQUEST_METHOD'] === 'POST') {
            // --- 2. Add Stock to Inventory ---
            $tyre_id = $_POST['tyre_id'] ?? null;
            $quantity = $_POST['quantity'] ?? null;
            // purchase_price is not in the 'tyres' table, but you might want to log it elsewhere

            if (empty($tyre_id) || empty($quantity) || !is_numeric($quantity) || $quantity <= 0) {
                $response['message'] = 'Invalid Tyre ID or quantity.';
            } else {
                // Update stock by adding to the current amount
                $stmt = $pdo->prepare("UPDATE tyres SET stock = stock + ? WHERE id = ?");
                $stmt->execute([$quantity, $tyre_id]);

                $response = [
                    'status' => 'success',
                    'message' => "Stock updated successfully for Tyre ID {$tyre_id}."
                ];
            }
        }
        // Add 'get_services', 'add_tyre', 'edit_tyre' actions here...

    } catch (PDOException $e) {
        $response['message'] = 'Database error: ' . $e->getMessage();
    }

    echo json_encode($response);
    exit; // CRITICAL: Stop script execution so HTML is not rendered
    // --- End of Merged Backend Logic ---
}

// If 'action' is not set, the script continues and renders the HTML below.
// =================================================================
// END: BACKEND LOGIC
// =================================================================

// --- PHP Variable Injection for Absolute Path (Copied from orders.php) ---
$notification_endpoint = './notification.php?action=get_notifications';
if (isset($_SERVER['REQUEST_URI'])) {
    $uri_parts = explode('/', trim($_SERVER['REQUEST_URI'], '/'));
    // If the last part is the filename, remove it to get the directory path
    if (end($uri_parts) === 'inventory.php') {
        array_pop($uri_parts);
    }
    // Reconstruct the path and append the notification file name
    $base_dir = implode('/', $uri_parts);
    // Assuming notification.php is in the same directory as inventory.php
    $notification_endpoint = '/' . trim($base_dir, '/') . '/notification.php?action=get_notifications';
}
?>
<!DOCTYPE html>
<html lang="en" class="dark">
<head>
<meta charset="utf-8"/>
<meta content="width=device-width, initial-scale=1.0" name="viewport"/>
<title>Inventory Management Dashboard</title>
<link href="../../assets/css/global.css" rel="stylesheet"/>
<link href="https://fonts.googleapis.com/css2?family=Orbitron:wght@400;500;700&display=swap" rel="stylesheet"/>
<link href="https://fonts.googleapis.com/icon?family=Material+Icons" rel="stylesheet"/>
<script src="https://cdn.tailwindcss.com?plugins=forms,typography"></script>
<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.0/dist/chart.umd.min.js"></script>
<script>
    // --- JAVASCRIPT PATH VARIABLE INJECTION ---
    const NOTIFICATION_ENDPOINT_URL = '<?php echo $notification_endpoint; ?>'; 
    const API_ENDPOINT = 'inventory.php';

    // Minimal Tailwind config for consistent styling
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
    .stock-low {
        color: #ef4444; /* danger */
        font-weight: bold;
    }
    .stock-ok {
        color: #10b981; /* success */
        font-weight: bold;
    }
    .stock-warn {
        color: #f59e0b; /* warning */
        font-weight: bold;
    }

    /* Animation for custom messages */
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
            <a href="inventory.php" class="flex items-center sidebar-link active p-3">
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
        <!-- START: HEADER (Copied from staff.php)                             -->
        <!-- ================================================================= -->
        <header class="flex justify-between items-center pb-6 border-b border-border-color/50 mb-8">
            <h1 class="text-3xl font-display text-primary">Inventory Management</h1>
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
            <div class="grid grid-cols-1 lg:grid-cols-3 gap-6 mb-8">
                <div class="card p-5 text-center flex flex-col justify-center items-center">
                    <p id="stat-total-tyres" class="text-4xl font-display text-primary">
                        <span class="material-icons animate-spin text-3xl">sync</span>
                    </p>
                    <p class="text-secondary text-sm">Total Tyre Units in Stock</p>
                </div>
                <div class="card p-5 lg:col-span-2">
                    <h2 class="text-xl font-display text-primary mb-4">Stock Breakdown by Brand</h2>
                    <div class="h-64 flex items-center justify-center relative">
                        <canvas id="tyreCategoryChart"></canvas>
                        <div id="tyre-chart-loader" class="absolute inset-0 flex items-center justify-center bg-bg-card/50">
                            <span class="material-icons text-primary text-3xl animate-spin">sync</span>
                        </div>
                    </div>
                </div>
            </div>

            <div class="flex justify-between items-center mb-6">
                <button id="add-inventory-button" class="primary-button flex items-center">
                    <span class="material-icons mr-2">add_circle</span>
                    Add New Tyre Stock
                </button>
                <div class="flex items-center space-x-4">
                    <select id="stock-filter" class="p-3 rounded-xl bg-bg-card border border-border-color text-text-main focus:ring-primary focus:border-primary transition duration-150">
                        <option value="all">All Stock Levels</option>
                        <option value="in-stock">In Stock</option>
                        <option value="low-stock">Low Stock</option>
                        <option value="out-of-stock">Out of Stock</option>
                    </select>
                    <input type="text" id="inventory-search" placeholder="Search by size, brand, or title..." class="w-64 p-3 rounded-xl bg-bg-card border border-border-color text-text-main focus:ring-primary focus:border-primary transition duration-150"/>
                </div>
            </div>

            <div class="card p-0 overflow-hidden">
                <div class="max-h-[70vh] overflow-y-auto">
                    <table class="min-w-full divide-y divide-border-color/50">
                        <thead>
                            <tr>
                                <th class="table-header text-left w-1/12">ID</th>
                                <th class="table-header text-left w-3/12">Tyre Specification</th>
                                <th class="table-header text-left w-2/12">Brand/Model</th>
                                <th class="table-header text-right w-2/12">Unit Price (₱)</th>
                                <th class="table-header text-right w-2/12">Quantity</th>
                                <th class="table-header text-center w-2/12">Actions</th>
                            </tr>
                        </thead>
                        <tbody id="inventory-table-body" class="divide-y divide-border-color/50">
                            <tr>
                                <td colspan="6" class="p-4 text-center text-secondary">
                                    <span class="material-icons animate-spin">sync</span>
                                    Loading inventory...
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
                <div class="p-4 bg-bg-light/50 text-center border-t border-border-color/50">
                    <p id="table-footer-text" class="text-sm text-secondary">Loading inventory data...</p>
                </div>
            </div>

            <div class="mt-8 text-center">
                <button id="refresh-inventory-button" class="primary-button flex items-center mx-auto">
                    <span class="material-icons mr-2">refresh</span>
                    Refresh Inventory Data
                </button>
            </div>
        </main>
    </div>
</div>

<div id="tyre-selection-modal" class="fixed inset-0 z-50 bg-bg-main bg-opacity-75 flex items-center justify-center opacity-0 pointer-events-none transition-opacity duration-300">
    <div class="card w-full max-w-xl p-6 transform scale-95 transition-transform duration-300">
        <div class="flex justify-between items-center border-b border-border-color/50 pb-3 mb-4">
            <h3 class="text-2xl font-display text-primary">Select Tyre Type to Restock</h3>
            <button data-target="tyre-selection-modal" class="close-modal-button text-text-main hover:text-danger material-icons">close</button>
        </div>
        
        <div class="mb-4">
            <input type="text" id="tyre-list-search" placeholder="Search by specification or brand..." class="w-full p-3 rounded-lg bg-bg-light border border-border-color text-text-main focus:ring-primary focus:border-primary">
        </div>

        <div id="tyre-selection-list" class="max-h-96 overflow-y-auto space-y-2 pb-2">
            <div class="text-center text-secondary py-4">Loading tyre inventory list...</div>
        </div>
    </div>
</div>

<div id="stock-entry-modal" class="fixed inset-0 z-[60] bg-bg-main bg-opacity-75 flex items-center justify-center opacity-0 pointer-events-none transition-opacity duration-300">
    <div class="card w-full max-w-md p-6 transform scale-95 transition-transform duration-300">
        <div class="flex justify-between items-center border-b border-border-color/50 pb-3 mb-4">
            <h3 class="text-2xl font-display text-primary">Enter Stock Details</h3>
            <button onclick="goBackToSelectionModal()" class="text-text-main hover:text-primary material-icons">arrow_back</button>
        </div>
        
        <form id="stock-entry-form" class="space-y-4">
            <input type="hidden" id="selected-tyre-id" name="tyre_id"> 
            
            <div class="p-3 bg-bg-light rounded-lg border border-border-color">
                <p class="text-sm text-secondary">Restocking:</p>
                <p id="tyre-display-spec" class="text-lg font-bold text-text-main">[Tyre Specification]</p>
                <p id="tyre-display-brand" class="text-sm text-primary">[Brand & Model]</p>
            </div>
            
            <div>
                <label for="tyre-quantity" class="block text-sm font-bold text-text-main mb-1">Quantity to Add</label>
                <input type="number" id="tyre-quantity" name="quantity" min="1" required class="w-full p-3 rounded-lg bg-bg-light border border-border-color text-text-main focus:ring-primary focus:border-primary">
            </div>
            <!-- REMOVED Unit Purchase Price field
            <div>
                <label for="purchase-price" class="block text-sm font-bold text-text-main mb-1">Unit Purchase Price (₱) <span class="text-xs text-secondary">(for logging)</span></label>
                <input type="number" id="purchase-price" name="price" min="0" step="0.01" required class="w-full p-3 rounded-lg bg-bg-light border border-border-color text-text-main focus:ring-primary focus:border-primary">
            </div>
            -->

            <div id="add-stock-error" class="text-sm text-danger pt-2 hidden"></div>
            
            <div class="pt-4 flex justify-end">
                <button type="submit" id="add-stock-submit-button" class="primary-button flex items-center">
                    <span class="material-icons mr-2">save</span>
                    Confirm Stock Entry
                </button>
            </div>
        </form>
    </div>
</div>


<!-- Include the profile/settings modal (assumed to be one level up, parallel to the manager/ folder) -->
<?php include '../settings.php'; ?>

<!-- REMOVED: <script src="../../assets/js/settings-modal.js"></script> -->
<!-- REMOVED: <script src="../../assets/js/manager/notifications.js"></script> -->
<script>
// --- Global variables ---
let allTyres = [];
let tyreCategoryChartInstance = null;
const LOW_STOCK_THRESHOLD = 10; // Tyres at or below this are "low stock"

// --- DOM Elements ---
const selectionModal = document.getElementById('tyre-selection-modal');
const entryModal = document.getElementById('stock-entry-modal');
const entryForm = document.getElementById('stock-entry-form');
const tyreListContainer = document.getElementById('tyre-selection-list');
const stockFilter = document.getElementById('stock-filter');
const searchInput = document.getElementById('inventory-search');
const inventoryTableBody = document.getElementById('inventory-table-body');
const refreshButton = document.getElementById('refresh-inventory-button');
const addStockButton = document.getElementById('add-inventory-button');
const modalSearchInput = document.getElementById('tyre-list-search');
const addStockErrorDiv = document.getElementById('add-stock-error');
const addStockSubmitButton = document.getElementById('add-stock-submit-button');

// --- SETTINGS MODAL ELEMENTS (Integrated from settings-modal.js) ---
const settingsModal = document.getElementById('settings-modal');
const settingsModalContent = document.getElementById('settings-modal-content');
const settingsForm = document.getElementById('settings-form');
const settingsMessage = document.getElementById('settings-message');
const settingsSaveButton = document.getElementById('settings-save-button');
const profilePicInput = document.getElementById('profile-picture-upload');
const profilePicPreview = document.getElementById('profile-picture-preview');

// --- Helper Functions ---
const formatCurrency = (value) => {
    // Check if value is a range (e.g., "₱50–80")
    if (typeof value === 'string' && value.includes('₱')) {
        return value; 
    }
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

// Button Loading State Helpers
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
    setTimeout(() => hideLoading(button, originalText), 3000); 
}
function hideLoading(button, originalText) {
    button.disabled = false;
    button.innerHTML = `<span class="material-icons mr-2">refresh</span> ${originalText}`;
}

// Toast/Notification Function (Copied from staff.php)
function showCustomMessage(title, message, type = 'success') {
    const container = document.getElementById('custom-message-container');
    if (!container) return;
    const id = 'toast-' + Math.random().toString(36).substr(2, 9);
    
    let bgColor, textColor, icon, iconColor;
    switch (type) {
        case 'danger':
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

// --- Modal Helper Functions ---
function showModal(modalElement) {
    modalElement.classList.remove('opacity-0', 'pointer-events-none');
    modalElement.querySelector('.card').classList.remove('scale-95');
}
function hideModal(modalElement) {
    modalElement.classList.add('opacity-0', 'pointer-events-none');
    modalElement.querySelector('.card').classList.add('scale-95');
}
function closeModals() {
    hideModal(selectionModal);
    hideModal(entryModal);
    addStockErrorDiv.classList.add('hidden');
    entryForm.reset();
}
function openSelectionModal() {
    filterAndRenderModalList(); // Re-render the list based on current data
    showModal(selectionModal);
}
function moveToStockEntry(tyre) {
    hideModal(selectionModal);
    document.getElementById('selected-tyre-id').value = tyre.id;
    document.getElementById('tyre-display-spec').textContent = tyre.size;
    document.getElementById('tyre-display-brand').textContent = `${tyre.brand} ${tyre.title}`;
    entryForm.reset(); 
    addStockErrorDiv.classList.add('hidden');
    showModal(entryModal);
}
function goBackToSelectionModal() {
    hideModal(entryModal);
    showModal(selectionModal);
}

// --- Action Button Functions ---

function viewTyreDetails(tyre) {
    console.log("Viewing details for:", tyre);
    // Placeholder: You could open a modal here with all of tyre's info
    showCustomMessage("View Details", `Viewing details for T${String(tyre.id).padStart(3, '0')}: ${tyre.brand} ${tyre.title}.`, "info");
}

function editTyreStock(tyre) {
    console.log("Editing stock for:", tyre);
    // For now, let's re-use the 'add stock' flow. 
    moveToStockEntry(tyre);
    showCustomMessage("Edit Stock", `You are now adding/editing stock for: ${tyre.brand} ${tyre.title}.`, "warning");
}

function placeTyreReorder(tyre) {
    console.log("Placing re-order for:", tyre);
    // Placeholder: As requested
    showCustomMessage("Re-order Logged", `Placeholder: Re-order request for ${tyre.brand} ${tyre.title} has been logged.`, "success");
}

// --- Data Rendering Functions ---

/**
 * Renders the main inventory table based on filtered data.
 * @param {Array} tyresToRender - The array of tyre objects to display.
 */
function renderInventoryTable(tyresToRender) {
    if (tyresToRender.length === 0) {
        inventoryTableBody.innerHTML = `
            <tr><td colspan="6" class="p-4 text-center text-secondary">
                No tyres found matching your criteria.
            </td></tr>`;
    } else {
        inventoryTableBody.innerHTML = tyresToRender.map(tyre => {
            let stockClass = 'stock-ok';
            if (tyre.stock == 0) stockClass = 'stock-low';
            else if (tyre.stock < LOW_STOCK_THRESHOLD) stockClass = 'stock-warn';

            return `
                <tr class="hover:bg-bg-light/50 transition duration-150">
                    <td class="p-4 text-secondary font-mono">T${String(tyre.id).padStart(3, '0')}</td>
                    <td class="p-4 text-text-main font-bold">${tyre.size || 'N/A'}</td>
                    <td class="p-4 text-secondary">${tyre.brand || 'N/A'} ${tyre.title || ''}</td>
                    <td class="p-4 text-right">${formatCurrency(tyre.unit_price)}</td>
                    <td class="p-4 text-right ${stockClass}">${tyre.stock}</td>
                    <td class="p-4 text-center space-x-2">
                        <button data-action="edit" data-id="${tyre.id}" class="text-warning hover:text-warning/70 material-icons text-lg" title="Edit Stock">edit</button>
                        <button data-action="reorder" data-id="${tyre.id}" class="text-success hover:text-success/70 material-icons text-lg" title="Place Re-order">add_shopping_cart</button>
                    </td>
                </tr>`;
        }).join('');
    }
    document.getElementById('table-footer-text').textContent = `Showing ${tyresToRender.length} of ${allTyres.length} Total Tyre Types`;
}

/**
 * Renders the list of tyres in the "Add Stock" modal.
 * @param {Array} tyresToFilter - The array of tyre objects to display in the list.
 */
function renderTyreSelectionList(tyresToFilter) {
    if (tyresToFilter.length === 0) {
        tyreListContainer.innerHTML = '<p class="text-center text-secondary py-4">No matching tyre types found.</p>';
        return;
    }
    tyreListContainer.innerHTML = tyresToFilter.map(tyre => `
        <div class="p-3 card cursor-pointer hover:bg-bg-light/75 transition duration-150 border-2 border-transparent hover:border-primary/50" data-id="${tyre.id}">
            <p class="font-bold text-text-main">${tyre.size} (${tyre.brand} ${tyre.title})</p>
            <p class="text-sm text-secondary">Current Stock: ${tyre.stock}</p>
        </div>
    `).join('');

    // Add event listeners to the new list items
    tyreListContainer.querySelectorAll('.card').forEach(item => {
        item.addEventListener('click', () => {
            const tyreId = item.getAttribute('data-id');
            const selectedTyre = allTyres.find(t => t.id == tyreId);
            if (selectedTyre) {
                moveToStockEntry(selectedTyre);
            }
        });
    });
}

/**
 * Updates the "Total Tyre Units" stat card.
 * @param {Array} tyres - The full list of tyres.
 */
function updateStatCards(tyres) {
    const totalStock = tyres.reduce((acc, tyre) => acc + (parseInt(tyre.stock) || 0), 0);
    document.getElementById('stat-total-tyres').textContent = totalStock;
}

/**
 * Updates the "Stock Breakdown by Category" doughnut chart.
 * @param {Array} tyres - The full list of tyres.
 */
function updateTyreCategoryChart(tyres) {
    const ctx = document.getElementById('tyreCategoryChart');
    if (!ctx) return;
    
    document.getElementById('tyre-chart-loader').style.display = 'flex';
    
    // Process data: Group by BRAND and sum stock
    const brandData = tyres.reduce((acc, tyre) => {
        const brand = tyre.brand || 'Unbranded';
        const stock = parseInt(tyre.stock) || 0;
        if (!acc[brand]) {
            acc[brand] = 0;
        }
        acc[brand] += stock;
        return acc;
    }, {});

    const labels = Object.keys(brandData);
    const data = Object.values(brandData);

    // Dynamic colors
    const chartColors = [
        '#00e5ff', '#10b981', '#f59e0b', '#ef4444', 
        '#a855f7', '#3b82f6', '#ec4899'
    ];
    const backgroundColors = labels.map((_, i) => chartColors[i % chartColors.length] + '80'); // With 50% opacity
    const borderColors = labels.map((_, i) => chartColors[i % chartColors.length]);

    if (tyreCategoryChartInstance) {
        tyreCategoryChartInstance.destroy();
    }

    tyreCategoryChartInstance = new Chart(ctx, {
        type: 'doughnut',
        data: {
            labels: labels,
            datasets: [{
                data: data,
                backgroundColor: backgroundColors,
                borderColor: borderColors,
                borderWidth: 1,
                hoverOffset: 4
            }]
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            cutout: '60%',
            plugins: {
                legend: {
                    position: 'right',
                    labels: { color: '#c9d1d9' }
                },
                tooltip: {
                    backgroundColor: 'rgba(26, 42, 68, 0.9)',
                    borderColor: '#00e5ff',
                    borderWidth: 1,
                    cornerRadius: 8,
                    callbacks: {
                        label: (context) => ` ${context.label}: ${context.raw} units`
                    }
                }
            }
        }
    });
    
    document.getElementById('tyre-chart-loader').style.display = 'none';
}

// --- Filtering Functions ---

/**
 * Filters and renders the main inventory table based on current UI controls.
 */
function filterAndRenderTable() {
    const filterTerm = stockFilter.value;
    const searchTerm = searchInput.value.toLowerCase().trim();

    const filteredTyres = allTyres.filter(tyre => {
        // Stock Level Filter
        let stockMatch = false;
        const stock = parseInt(tyre.stock);
        switch (filterTerm) {
            case 'in-stock':
                stockMatch = stock >= LOW_STOCK_THRESHOLD;
                break;
            case 'low-stock':
                stockMatch = stock > 0 && stock < LOW_STOCK_THRESHOLD;
                break;
            case 'out-of-stock':
                stockMatch = stock == 0;
                break;
            case 'all':
            default:
                stockMatch = true;
        }

        // Search Term Filter
        const searchString = `T${tyre.id} ${tyre.brand} ${tyre.title} ${tyre.size}`.toLowerCase();
        const searchMatch = searchString.includes(searchTerm);

        return stockMatch && searchMatch;
    });

    renderInventoryTable(filteredTyres);
}

/**
 * Filters and renders the "Add Stock" modal list.
 */
function filterAndRenderModalList() {
    const searchTerm = modalSearchInput.value.toLowerCase().trim();
    
    if (searchTerm === '') {
        renderTyreSelectionList(allTyres);
        return;
    }

    const filteredTyres = allTyres.filter(tyre => 
        tyre.brand.toLowerCase().includes(searchTerm) ||
        tyre.title.toLowerCase().includes(searchTerm) ||
        tyre.size.toLowerCase().includes(searchTerm)
    );

    renderTyreSelectionList(filteredTyres);
}


// --- Main Data Fetching and Form Handling ---

/**
 * Fetches all inventory data from the backend and updates the entire page.
 */
async function fetchInventoryData() {
    const originalButtonText = "Refresh Inventory Data";
    showLoading(refreshButton, "Refreshing...");
    
    inventoryTableBody.innerHTML = `
        <tr><td colspan="6" class="p-4 text-center text-secondary">
            <span class="material-icons animate-spin">sync</span> Loading inventory...
        </td></tr>`;
    document.getElementById('tyre-chart-loader').style.display = 'flex';
    
    try {
        const response = await fetch(`${API_ENDPOINT}?action=get_tyres`);
        if (!response.ok) throw new Error(`HTTP error! status: ${response.status}`);
        
        const result = await response.json();
        if (result.status !== 'success') throw new Error(result.message || 'Failed to load data');

        allTyres = result.data; // Store the fetched data globally

        // Update all parts of the UI
        updateStatCards(allTyres);
        updateTyreCategoryChart(allTyres);
        filterAndRenderTable();       // Initial render of the main table
        filterAndRenderModalList();   // Initial render of the modal list

        showSuccess(refreshButton, "Data Refreshed", originalButtonText);

    } catch (error) {
        console.error('Error fetching inventory:', error);
        showError(refreshButton, "Refresh Failed", originalButtonText);
        showCustomMessage("Error", `Failed to load inventory: ${error.message}`, "danger");
        inventoryTableBody.innerHTML = `
            <tr><td colspan="6" class="p-4 text-center text-danger">
                <span class="material-icons mr-2">error</span> Failed to load inventory data.
            </td></tr>`;
        document.getElementById('tyre-chart-loader').style.display = 'none';
    }
}

/**
 * Handles the submission of the "Add Stock" form.
 */
async function handleAddStockSubmit(event) {
    event.preventDefault();
    addStockErrorDiv.classList.add('hidden');
    
    const originalButtonText = `<span class="material-icons mr-2">save</span> Confirm Stock Entry`;
    addStockSubmitButton.disabled = true;
    addStockSubmitButton.innerHTML = `<span class="material-icons animate-spin mr-2">sync</span> Saving...`;

    const formData = new FormData(entryForm);
    formData.append('action', 'add_stock'); // This action is read by the PHP at the top

    try {
        const response = await fetch(API_ENDPOINT, {
            method: 'POST',
            body: formData
        });

        const result = await response.json();
        
        if (result.status === 'success') {
            closeModals();
            showCustomMessage("Success", result.message || "Stock added successfully!", "success");
            fetchInventoryData(); // Refresh all data
        } else {
            throw new Error(result.message || 'An unknown error occurred.');
        }

    } catch (error) {
        console.error('Error adding stock:', error);
        addStockErrorDiv.textContent = error.message;
        addStockErrorDiv.classList.remove('hidden');
    } finally {
        addStockSubmitButton.disabled = false;
        addStockSubmitButton.innerHTML = originalButtonText;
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
        // Fetch from inventory.php?action=get_profile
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
        // Fetch from inventory.php?action=get_profile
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

// --- DOMContentLoaded: Attach all event listeners ---
document.addEventListener('DOMContentLoaded', function() {
    
    // 1. Setup profile and notifications
    setupNotificationDropdown();
    loadDashboardProfileData();
    
    // 2. --- Button Listeners ---
    addStockButton.addEventListener('click', openSelectionModal);
    refreshButton.addEventListener('click', fetchInventoryData);
    entryForm.addEventListener('submit', handleAddStockSubmit);

    // 3. --- Filter Listeners ---
    stockFilter.addEventListener('change', filterAndRenderTable);
    searchInput.addEventListener('input', filterAndRenderTable);
    modalSearchInput.addEventListener('input', filterAndRenderModalList);

    // 4. --- Table Action Button Listener (Event Delegation) ---
    inventoryTableBody.addEventListener('click', (e) => {
        const button = e.target.closest('button[data-action]');
        if (!button) return; // Click was not on an action button

        const action = button.dataset.action;
        const tyreId = button.dataset.id;
        const tyre = allTyres.find(t => t.id == tyreId);

        if (!tyre) {
            console.error("Could not find tyre with ID:", tyreId);
            return;
        }

        switch (action) {
            case 'view':
                viewTyreDetails(tyre);
                break;
            case 'edit':
                editTyreStock(tyre);
                break;
            case 'reorder':
                placeTyreReorder(tyre);
                break;
        }
    });

    // 5. --- Modal Close Listeners ---
    document.querySelectorAll('.close-modal-button').forEach(button => {
        button.addEventListener('click', closeModals);
    });
    selectionModal.addEventListener('click', (e) => {
        if (e.target === selectionModal) closeModals();
    });
    entryModal.addEventListener('click', (e) => {
        if (e.target === entryModal) closeModals();
    });

    // 6. --- Initial Data Fetch ---
    fetchInventoryData();
});
</script>
</body>
</html>