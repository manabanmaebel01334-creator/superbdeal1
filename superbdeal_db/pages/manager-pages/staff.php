<?php
// Check if this is an API request (AJAX call)
if (isset($_REQUEST['action'])) {
    
    // --- FIX: Robust Session Start ---
    if (session_status() === PHP_SESSION_NONE && !headers_sent()) {
        session_start();
    }
    
    // --- START: BACKEND LOGIC (from staff_backend.php) ---

    // The original path was ../../config.php from backend/manager-backend/
    // The HTML <link> tags use ../../assets/..., so this path should still be correct.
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

    // --- START: EXPORT ACTION ---
    // This action must come before any JSON headers are set
    if ($_REQUEST['action'] == 'export_staff') {
        try {
            $stmt = $pdo->prepare("SELECT id, fullname, username, email, role, created_at FROM users WHERE role='staff' ORDER BY fullname ASC");
            $stmt->execute();
            $staff_list = $stmt->fetchAll(PDO::FETCH_ASSOC);

            // Set headers to trigger file download
            header('Content-Type: text/csv; charset=utf-8');
            header('Content-Disposition: attachment; filename="staff_export_' . date('Y-m-d') . '.csv"');

            // Create a file pointer connected to the output stream
            $output = fopen('php://output', 'w');

            // Write the CSV header row
            fputcsv($output, ['ID', 'Full Name', 'Email (Username)', 'Role', 'Joined On']);

            // Write data rows
            foreach ($staff_list as $row) {
                fputcsv($output, [
                    $row['id'],
                    $row['fullname'],
                    $row['email'], // Since username is the same as email
                    $row['role'],
                    $row['created_at']
                ]);
            }

            fclose($output);
            exit; // Stop script execution after sending the file

        } catch (PDOException $e) {
            // If download fails, it's hard to show a JSON error
            // Log the error instead
            error_log("Export Staff Error: " . $e->getMessage());
            die("An error occurred while generating the export.");
        }
    }
    // --- END: EXPORT ACTION ---


    header('Content-Type: application/json');
    ini_set('display_errors', 1); // This is crucial for debugging
    error_reporting(E_ALL); // Also good for debugging

    $response = ['status' => 'error', 'message' => 'Invalid request'];

    try {
        $action = $_REQUEST['action'] ?? 'get_list';

        // --- NEW: ACTION FOR PROFILE SYNC (Copied from dashboard.php) ---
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

        } elseif ($action == 'get_list') {
            // Fetch all staff and managers for the roster table and stat card
            $stmt = $pdo->prepare("SELECT id, fullname, username, email, role, created_at FROM users WHERE role='staff'");
            $stmt->execute();
            $staff_list = $stmt->fetchAll(PDO::FETCH_ASSOC);

            $response = [
                'status' => 'success',
                'data' => $staff_list
            ];

        } elseif ($action == 'add_staff' && $_SERVER['REQUEST_METHOD'] === 'POST') {
            $fullname = $_POST['name'] ?? null;
            $role = $_POST['role'] ?? null;
            $email = $_POST['email'] ?? null;
            $password = $_POST['password'] ?? null;
            if (empty($fullname) || empty($role) || empty($email) || empty($password)) {
                $response['message'] = 'All fields are required.';
            } else {
                // Check for duplicate email
                $checkStmt = $pdo->prepare("SELECT id FROM users WHERE email = ?");
                $checkStmt->execute([$email]);
                if ($checkStmt->fetch()) {
                    $response['message'] = 'An account with this email address already exists.';
                } else {
                    $hashed_password = password_hash($password, PASSWORD_DEFAULT);
                    $username = $email; // Use email as username
                    $stmt = $pdo->prepare("INSERT INTO users (fullname, username, email, password, role) VALUES (?, ?, ?, ?, ?)");
                    $stmt->execute([$fullname, $username, $email, $hashed_password, $role]);
                    $response = [
                        'status' => 'success',
                        'message' => 'Staff member added successfully.'
                    ];
                    // NOTE: We are not adding to audit_trail here as we don't know
                    // which manager performed the action (no session data).
                }
            }
        } elseif ($action == 'edit_staff' && $_SERVER['REQUEST_METHOD'] === 'POST') {
            $id = $_POST['id'] ?? null;
            $fullname = $_POST['name'] ?? null;
            $role = $_POST['role'] ?? null;
            $email = $_POST['email'] ?? null;
            if (empty($id) || empty($fullname) || empty($role) || empty($email)) {
                $response['message'] = 'All fields are required.';
            } else {
                // Check if email is being changed to one that already exists
                $checkStmt = $pdo->prepare("SELECT id FROM users WHERE email = ? AND id != ?");
                $checkStmt->execute([$email, $id]);
                if ($checkStmt->fetch()) {
                    $response['message'] = 'Another account is already using this email address.';
                } else {
                    $username = $email; // Keep username synced with email
                    if (!empty($_POST['password'])) {
                        $hashed_password = password_hash($_POST['password'], PASSWORD_DEFAULT);
                        $stmt = $pdo->prepare("UPDATE users SET fullname=?, email=?, username=?, password=?, role=? WHERE id=?");
                        $stmt->execute([$fullname, $email, $username, $hashed_password, $role, $id]);
                    } else {
                        $stmt = $pdo->prepare("UPDATE users SET fullname=?, email=?, username=?, role=? WHERE id=?");
                        $stmt->execute([$fullname, $email, $username, $role, $id]);
                    }
                    $response = [
                        'status' => 'success',
                        'message' => 'Staff member updated successfully.'
                    ];
                }
            }
        } elseif ($action == 'delete_staff' && $_SERVER['REQUEST_METHOD'] === 'POST') {
            $id = $_POST['id'] ?? null;
            if (empty($id)) {
                $response['message'] = 'Invalid staff member ID.';
            } else {
                $stmt = $pdo->prepare("DELETE FROM users WHERE id=? AND role='staff'");
                $stmt->execute([$id]);
                if ($stmt->rowCount() > 0) {
                    $response = [
                        'status' => 'success',
                        'message' => 'Staff member deleted successfully.'
                    ];
                } else {
                    $response['message'] = 'Could not delete staff member (or staff not found).';
                }
            }
        } elseif ($action == 'get_dashboard_stats') {
            // --- Dynamic stat cards using only current schema ---
            // Only total_employees is supported by the DB.
            $total = $pdo->query("SELECT COUNT(*) FROM users WHERE role='staff'")->fetchColumn();

            $response = [
                'status' => 'success',
                'data' => [
                    'total_employees' => (int)$total
                ]
            ];
        
        /* --- NEW ACTION --- */
        } elseif ($action == 'get_audit_trail') {
            // Fetches the most recent audit log entries, joining with the users table
            // to get the name of the user who performed the action.
            $stmt = $pdo->prepare("
                SELECT a.action, a.timestamp, u.fullname, u.role
                FROM audit_trail a
                JOIN users u ON a.user_id = u.id
                ORDER BY a.timestamp DESC
                LIMIT 15
            ");
            $stmt->execute();
            $logs = $stmt->fetchAll(PDO::FETCH_ASSOC);
            $response = ['status' => 'success', 'data' => $logs];
        }
        /* --- END NEW ACTION --- */

    } catch (PDOException $e) {
        // Handle database errors
        $response['message'] = "Database Error: " . $e->getMessage();
        // In production, you should log this error instead of sending it to the client
    } catch (Exception $e) {
        // Handle other potential errors
        $response['message'] = "General Error: " . $e->getMessage();
    }

    echo json_encode($response);
    
    // --- END: BACKEND LOGIC ---
    
    die; // CRITICAL: Stop script execution to prevent rendering HTML
}

// --- PHP Variable Injection for Absolute Path (Copied from dashboard.php) ---
$notification_endpoint = './notification.php?action=get_notifications';
if (isset($_SERVER['REQUEST_URI'])) {
    $uri_parts = explode('/', trim($_SERVER['REQUEST_URI'], '/'));
    // If the last part is the filename, remove it to get the directory path
    if (end($uri_parts) === 'staff.php') {
        array_pop($uri_parts);
    }
    // Reconstruct the path and append the notification file name
    $base_dir = implode('/', $uri_parts);
    // Assuming notification.php is in the same directory as staff.php
    $notification_endpoint = '/' . trim($base_dir, '/') . '/notification.php?action=get_notifications';
}

// If no 'action' is set, proceed to render the HTML frontend
?>
<!DOCTYPE html>
<html lang="en" class="dark">
<head>
<meta charset="utf-8"/>
<meta content="width=device-width, initial-scale=1.0" name="viewport"/>
<title>Staff Management Dashboard</title>
<link href="../../assets/css/global.css" rel="stylesheet"/> 
<link href="https://fonts.googleapis.com/css2?family=Orbitron:wght@400;500;700&display=swap" rel="stylesheet"/>
<link href="https://fonts.googleapis.com/icon?family=Material+Icons" rel="stylesheet"/>
<script src="https://cdn.tailwindcss.com?plugins=forms,typography"></script>
<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.0/dist/chart.umd.min.js"></script>
<script>
    // --- JAVASCRIPT PATH VARIABLE INJECTION (Copied from dashboard.php) ---
    const NOTIFICATION_ENDPOINT_URL = '<?php echo $notification_endpoint; ?>'; 

    tailwind.config = {
        darkMode: "class",
        theme: {
            extend: {
                colors: {
                    'primary': '#00e5ff',
                    'success': '#10b981',
                    'danger': '#ef4444',
                    'warning': '#f59e0b',
                    'info': '#3b82f6', // Added from dashboard.php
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
                    'danger-border-color': 'rgba(239, 68, 68, 0.3)',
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
        min-height: 36px; /* For loading state */
    }
    .chart-container {
        position: relative;
        height: 350px;
        width: 100%;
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
    /* Animation for custom messages (from inventory.php) */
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
            <a href="staff.php" class="flex items-center sidebar-link active p-3">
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
        <!-- START: HEADER (Copied from dashboard.php with ID/JS additions)    -->
        <!-- ================================================================= -->
        <header class="flex justify-between items-center pb-6 border-b border-border-color/50 mb-8">
            <div>
                <h1 class="text-3xl font-display text-primary">Staff Management Overview</h1>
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
            <div class="grid grid-cols-1 lg:grid-cols-3 gap-8">

                <div class="lg:col-span-1 space-y-8">
                    
                    <div class="card data-card">
                        <p class="data-card-title">Total Employees</p>
                        <p class="data-card-value skeleton-text" id="stat-total-employees">0</p>
                        <div class="flex items-center text-success text-sm mt-2">
                            <span class="material-icons text-base mr-1">badge</span>
                            Staff roles only
                        </div>
                    </div>

                    <div>
                        <h2 class="text-xl font-display text-text-main mb-4 border-b border-border-color/50 pb-2">Recent Activity</h2>
                        <div class="card p-4 max-h-[570px] overflow-y-auto">
                            <ul id="activity-log-list" class="divide-y divide-border-color/50">
                                <li class="p-3 text-center text-secondary">
                                    <span class="material-icons animate-spin">sync</span>
                                    Loading activity...
                                </li>
                                </ul>
                        </div>
                    </div>

                </div>

                <div class="lg:col-span-2 space-y-8">

                    <div>
                        <h2 class="text-xl font-display text-text-main mb-4 border-b border-border-color/50 pb-2">Management Actions</h2>
                        <div class="card p-6 h-full flex items-center">
                            <div class="grid grid-cols-1 md:grid-cols-3 gap-4 w-full">
                                <button onclick="openStaffModal()" class="primary-button w-full flex items-center justify-center">
                                    <span class="material-icons mr-2">person_add</span>
                                    Add New Staff
                                </button>
                                <a href="reports.php" class="primary-button w-full bg-warning hover:bg-warning/80 text-gray-900 flex items-center justify-center !shadow-none !glow-none">
                                    <span class="material-icons mr-2">analytics</span>
                                    View Reports
                                </a
                                ><a href="payments.php" class="primary-button w-full bg-bg-light text-primary hover:bg-bg-main flex items-center justify-center !shadow-none !glow-none border border-primary/50">
                                    <span class="material-icons mr-2">payments</span>
                                    Manage Payments
                                </a>
                            </div>
                        </div>
                    </div>

                    <div>
                        <div class="card p-0 overflow-hidden">
                            <div class="flex flex-col sm:flex-row justify-between sm:items-center p-4 border-b border-border-color/50">
                                <h3 class="text-xl font-display text-text-main">Staff Roster</h3>
                                <button id="export-staff-button" class="primary-button flex items-center mt-4 sm:mt-0 !py-2 !px-4 !text-sm">
                                    <span class="material-icons mr-2 !text-base">download</span>
                                    Export Staff Data
                                </button>
                            </div>

                            <div class="max-h-[500px] overflow-x-auto">
                                <table class="min-w-full divide-y divide-border-color/50">
                                    <thead>
                                        <tr>
                                            <th class="table-header text-left">Name</th>
                                            <th class="table-header text-left">Role</th>
                                            <th class="table-header text-center">Status</th>
                                            <th class="table-header text-center">Joined On</th>
                                            <th class="table-header text-right">Actions</th>
                                        </tr>
                                    </thead>
                                    <tbody class="divide-y divide-border-color/50" id="staff-roster-body">
                                        <tr>
                                            <td colspan="5" class="p-4 text-center text-secondary">
                                                <span class="material-icons animate-spin">sync</span>
                                                Loading staff roster...
                                            </td>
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

<!-- Include the profile/settings modal (assumed to be one level up, parallel to the manager/ folder) -->
<?php include '../settings.php'; ?>

<div id="addStaffModal" class="fixed inset-0 bg-bg-main bg-opacity-90 backdrop-blur-sm z-50 flex items-center justify-center opacity-0 pointer-events-none transition-opacity duration-300">
    <div class="card w-full max-w-2xl transform scale-95 transition-transform duration-300">
        <div class="p-6">
            <div class="flex justify-between items-center border-b border-border-color/50 pb-4 mb-4">
                <h3 class="text-2xl font-display text-primary">Add New Staff Member</h3>
                <button onclick="closeStaffModal()" class="icon-button">
                    <span class="material-icons text-xl">close</span>
                </button>
            </div>
            <form id="addStaffForm" class="space-y-4">
                <div>
                    <label for="staff-name" class="block text-sm font-medium text-text-secondary mb-1">Full Name</label>
                    <input type="text" id="staff-name" name="name" required class="w-full bg-bg-light border border-border-color rounded-md p-3 text-text-main focus:ring-primary focus:border-primary">
                </div>
                <!-- Role is now fixed to 'staff' -->
                <input type="hidden" name="role" value="staff">
                <div>
                    <label for="staff-role" class="block text-sm font-medium text-text-secondary mb-1">Role/Position</label>
                    <input type="text" id="staff-role" readonly value="Staff (Technician/Mechanic)" class="w-full bg-bg-main border border-border-color rounded-md p-3 text-text-secondary focus:ring-0 focus:border-border-color cursor-not-allowed">
                </div>
                <div>
                    <label for="staff-email" class="block text-sm font-medium text-text-secondary mb-1">Email Address (Used as Username)</label>
                    <input type="email" id="staff-email" name="email" required class="w-full bg-bg-light border border-border-color rounded-md p-3 text-text-main focus:ring-primary focus:border-primary">
                </div>
                <div>
                    <label for="staff-password" class="block text-sm font-medium text-text-secondary mb-1">Password</label>
                    <input type="password" id="staff-password" name="password" required class="w-full bg-bg-light border border-border-color rounded-md p-3 text-text-main focus:ring-primary focus:border-primary">
                </div>
                <div>
                    <label for="staff-confirm-password" class="block text-sm font-medium text-text-secondary mb-1">Confirm Password</label>
                    <input type="password" id="staff-confirm-password" name="confirm_password" required class="w-full bg-bg-light border border-border-color rounded-md p-3 text-text-main focus:ring-primary focus:border-primary">
                    <p id="password-match-error" class="text-sm text-danger mt-1 hidden">Passwords do not match.</p>
                </div>
                
                <div id="add-staff-error" class="text-sm text-danger pt-2 hidden"></div>

                <div class="pt-4 flex justify-end">
                    <button type="submit" id="add-staff-submit-button" class="primary-button flex items-center">
                        <span class="material-icons mr-2">save</span>
                        Save Staff
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<div id="deleteStaffModal" class="fixed inset-0 bg-bg-main bg-opacity-90 backdrop-blur-sm z-50 flex items-center justify-center opacity-0 pointer-events-none transition-opacity duration-300">
    <div class="card w-full max-w-md transform scale-95 transition-transform duration-300 border border-danger-border-color shadow-glow-danger">
        <div class="p-6">
            <div class="flex justify-between items-center border-b border-danger-border-color/50 pb-4 mb-4">
                <h3 class="text-2xl font-display text-danger">Confirm Deletion</h3>
                <button onclick="closeDeleteModal()" class="icon-button !text-danger hover:!shadow-glow-danger">
                    <span class="material-icons text-xl">close</span>
                </button>
            </div>
            <p class="text-text-main mb-6">Are you sure you want to delete this staff member?</p>
            <p class="bg-bg-light p-3 rounded-lg text-center font-bold text-lg text-primary mb-6" id="delete-staff-name"></p>
            <p class="text-sm text-secondary mb-6">This action is irreversible and will permanently remove the user.</p>
            
            <div class="flex justify-end space-x-4">
                <button type="button" onclick="closeDeleteModal()" class="primary-button !bg-bg-light !text-primary !shadow-none hover:!bg-bg-main">
                    Cancel
                </button>
                <button type="button" id="confirm-delete-button" class="danger-button flex items-center">
                    <span class="material-icons mr-2">delete</span>
                    Delete
                </button>
            </div>
        </div>
    </div>
</div>

<!-- REMOVED: <script src="../../assets/js/settings-modal.js"></script> -->
<!-- REMOVED: <script src="../../assets/js/manager/notifications.js"></script> -->
<script>
// --- Custom Toast/Notification Function ---
function showCustomMessage(title, message, type = 'success') {
    const container = document.getElementById('custom-message-container');
    const id = 'toast-' + Math.random().toString(36).substr(2, 9);
    
    let bgColor, textColor, icon, iconColor;
    switch (type) {
        case 'danger':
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

// --- SETTINGS MODAL LOGIC (Integrated from settings-modal.js) ---

// Get modal elements
const settingsModal = document.getElementById('settings-modal');
const settingsModalContent = document.getElementById('settings-modal-content');
const settingsForm = document.getElementById('settings-form');
const settingsMessage = document.getElementById('settings-message');
const settingsSaveButton = document.getElementById('settings-save-button');
const profilePicInput = document.getElementById('profile-picture-upload');
const profilePicPreview = document.getElementById('profile-picture-preview');

/**
 * Global function to open the settings modal.
 * This is called from the profile dropdown button.
 */
window.openSettingsModal = function(event) {
    if (event) event.preventDefault();
    settingsModal.classList.remove('opacity-0', 'pointer-events-none');
    settingsModal.classList.add('opacity-100');
    settingsModalContent.classList.remove('scale-95');
    settingsModalContent.classList.add('scale-100');
    settingsMessage.classList.add('hidden');
    
    // Call function to load profile data into the form
    loadSettingsData();
};

/**
 * Global function to close the settings modal.
 */
window.closeSettingsModal = function() {
    settingsModal.classList.remove('opacity-100');
    settingsModal.classList.add('opacity-0', 'pointer-events-none');
    settingsModalContent.classList.remove('scale-100');
    settingsModalContent.classList.add('scale-95');
    settingsMessage.classList.add('hidden');
    
    // Clear the file input if needed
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
            // Restore default/current image if input is cleared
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
    // Reusing the existing API endpoint from staff.php
    try {
        const res = await fetch('staff.php?action=get_profile'); 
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
            // Assuming 'uploads/' is parallel to 'manager/' or one level up
            profilePicPreview.src = '../' + profilePic;
        } else {
            profilePicPreview.src = `https://placehold.co/100x100/0a192f/00e5ff?text=${initials}`;
        }
        profilePicPreview.onerror = () => {
             profilePicPreview.src = defaultAvatar;
             profilePicPreview.onerror = null;
        };

        // Load Dark Mode Preference (Manager is forced Dark Mode, but settings should reflect)
        const darkModeToggle = document.getElementById('dark-mode-toggle');
        if (darkModeToggle) {
             // Managers are forced to use dark mode in this application version, but we respect preferences in the form
            darkModeToggle.checked = preferences.isDarkMode !== undefined ? preferences.isDarkMode : true;
        }

    } catch (e) {
        console.error('Error loading settings data:', e);
        displaySettingsStatus("Could not load current settings data.", 'danger');
    }
}


/**
 * Handles the submission of the settings form.
 * NOTE: This is a placeholder as the actual 'update_profile' endpoint logic
 * is not provided or implemented in the PHP backend here. We only simulate the update process.
 */
if (settingsForm) {
    settingsForm.addEventListener('submit', async function(event) {
        event.preventDefault();
        
        settingsSaveButton.disabled = true;
        settingsSaveButton.innerHTML = `<span class="material-icons animate-spin mr-2">sync</span> Saving...`;
        settingsMessage.classList.add('hidden');

        const formData = new FormData(this);
        formData.append('action', 'update_profile'); // Placeholder action for the backend
        
        // Add Dark Mode preference manually
        const isDarkMode = document.getElementById('dark-mode-toggle')?.checked || false;
        
        // NOTE: Since the backend doesn't support structured data via formData directly
        // for complex preferences like isDarkMode, we would typically send it in the main payload
        // or rely on a specific field. For this example, we proceed with a simulation,
        // and we will assume the profile backend saves all fields correctly.
        
        // --- SIMULATION ONLY ---
        await new Promise(resolve => setTimeout(resolve, 1500)); 
        
        // Simulating success
        const simulationResult = { status: 'success', message: 'Profile updated successfully.' };

        // Simulating profile picture change logic (since no actual file upload logic exists)
        if (profilePicInput && profilePicInput.files.length > 0) {
            simulationResult.message += ' (Picture upload simulated)';
            // In a real app, this would involve a separate file upload API call.
        }

        // --- END SIMULATION ---
        
        if (simulationResult.status === 'success') {
            displaySettingsStatus(simulationResult.message);
            
            // Re-load profile data to update the header avatar/dark mode if settings were real
            loadDashboardProfileData();
            
            // Re-enable button after a short delay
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
// --- END SETTINGS MODAL LOGIC ---


// --- NOTIFICATION LOGIC (Integrated from notifications.js) ---

/**
 * Updates the notification icon and dropdown by fetching data from 
 * the new dedicated notification.php endpoint.
 * This is based on the logic from dashboard.php.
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
             const errorText = await res.text();
             console.error('Notification Fetch Error - HTTP Status:', res.status, 'Response Body:', errorText.substring(0, 200));
             
             let errorMessage = `HTTP Error ${res.status} (${res.statusText || 'Not Found'}).`;
             try {
                 const errorJson = JSON.parse(errorText);
                 if (errorJson.message) { errorMessage = `Error: ${errorJson.message}`; }
             } catch (e) { /* not JSON */ }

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
        const displayError = error.message.replace('Notification backend returned an error', 'Server Error');
        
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
 * Sets up initial fetch and listener for notification icon.
 */
function setupNotificationDropdown() {
    // Initial fetch to populate badge/dropdown
    fetchNotifications(); 

    // Polling (optional, but good for real-time dashboards)
    // Note: Skipping polling for simplicity unless explicitly requested.
}

// --- END NOTIFICATION LOGIC ---


// --- START: PROFILE & DROPDOWN LOGIC (Copied and adapted from dashboard.php) ---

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
        // Fetch from staff.php?action=get_profile
        const res = await fetch('staff.php?action=get_profile'); 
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


// --- Add Staff Modal Logic ---
const staffModal = document.getElementById('addStaffModal');
const staffModalContent = staffModal.querySelector('.card');
const addStaffErrorDiv = document.getElementById('add-staff-error');
const addStaffSubmitButton = document.getElementById('add-staff-submit-button');

function openStaffModal() {
    staffModal.classList.remove('opacity-0', 'pointer-events-none');
    staffModal.classList.add('opacity-100');
    staffModalContent.classList.remove('scale-95');
    staffModalContent.classList.add('scale-100');
    document.getElementById('password-match-error').classList.add('hidden');
    addStaffErrorDiv.classList.add('hidden');
}
function closeStaffModal() {
    staffModal.classList.remove('opacity-100');
    staffModal.classList.add('opacity-0', 'pointer-events-none');
    staffModalContent.classList.remove('scale-100');
    staffModalContent.classList.add('scale-95');
    document.getElementById('addStaffForm').reset();
    addStaffErrorDiv.classList.add('hidden');
    addStaffErrorDiv.textContent = '';
}
staffModal.addEventListener('click', (event) => {
    if (event.target === staffModal) {
        closeStaffModal();
    }
});

// --- Delete Staff Modal Logic ---
const deleteModal = document.getElementById('deleteStaffModal');
const deleteModalContent = deleteModal.querySelector('.card');
const deleteStaffName = document.getElementById('delete-staff-name');
const confirmDeleteButton = document.getElementById('confirm-delete-button');

function openDeleteModal(id, name) {
    deleteStaffName.textContent = name;
    // Store the ID on the button itself to retrieve it when clicked
    confirmDeleteButton.dataset.id = id; 
    
    deleteModal.classList.remove('opacity-0', 'pointer-events-none');
    deleteModal.classList.add('opacity-100');
    deleteModalContent.classList.remove('scale-95');
    deleteModalContent.classList.add('scale-100');
}
function closeDeleteModal() {
    deleteModal.classList.remove('opacity-100');
    deleteModal.classList.add('opacity-0', 'pointer-events-none');
    deleteModalContent.classList.remove('scale-100');
    deleteModalContent.classList.add('scale-95');
    deleteStaffName.textContent = '';
    delete confirmDeleteButton.dataset.id;
}
deleteModal.addEventListener('click', (event) => {
    if (event.target === deleteModal) {
        closeDeleteModal();
    }
});


// --- Date Formatting Helper ---
function formatDate(dateString) {
    if (!dateString) return 'N/A';
    return new Date(dateString).toLocaleString('en-US', {
        year: 'numeric',
        month: 'short',
        day: 'numeric'
    });
}
// --- Role Color Helper ---
function getRoleColor(role) {
    if (!role) return 'bg-bg-light text-secondary';
    switch (role.toLowerCase()) {
        case 'manager':
            return 'bg-primary/10 text-primary';
        case 'staff':
            return 'bg-success/10 text-success';
        case 'admin':
            return 'bg-danger/10 text-danger';
        case 'customer':
            return 'bg-bg-light text-secondary';
        default:
            return 'bg-bg-light text-secondary';
    }
}

// --- Time Ago Helper ---
function timeAgo(dateString) {
    if (!dateString) return 'just now';
    
    // Fix for SQL DATETIME format by replacing space with 'T' and adding 'Z' for UTC
    const date = new Date(dateString.replace(' ', 'T') + 'Z');
    const seconds = Math.floor((new Date() - date) / 1000);
    
    let interval = seconds / 31536000; // years
    if (interval > 1) return Math.floor(interval) + (Math.floor(interval) === 1 ? " year" : " years") + " ago";
    
    interval = seconds / 2592000; // months
    if (interval > 1) return Math.floor(interval) + (Math.floor(interval) === 1 ? " month" : " months") + " ago";
    
    interval = seconds / 86400; // days
    if (interval > 1) return Math.floor(interval) + (Math.floor(interval) === 1 ? " day" : " days") + " ago";
    
    interval = seconds / 3600; // hours
    if (interval > 1) return Math.floor(interval) + (Math.floor(interval) === 1 ? " hour" : " hours") + " ago";
    
    interval = seconds / 60; // minutes
    if (interval > 1) return Math.floor(interval) + (Math.floor(interval) === 1 ? " minute" : " minutes") + " ago";
    
    if (seconds < 10) return "just now";
    
    return Math.floor(seconds) + (Math.floor(seconds) === 1 ? " second" : " seconds") + " ago";
}

// --- Dynamic Data Fetching ---

/**
 * Fetches the staff list from the backend and populates the table
 */
async function fetchStaffList() {
    const tableBody = document.getElementById('staff-roster-body');
    tableBody.innerHTML = `
        <tr>
            <td colspan="5" class="p-4 text-center text-secondary">
                <span class="material-icons animate-spin">sync</span>
                Loading staff roster...
            </td>
        </tr>`;
    
    try {
        const response = await fetch('staff.php?action=get_list');
        const result = await response.json();

        if (result.status === 'success' && result.data) {
            // Update stat card
            const totalEmployees = result.data.length;
            const statCard = document.getElementById('stat-total-employees');
            statCard.textContent = totalEmployees;
            statCard.classList.remove('skeleton-text');

            if (totalEmployees === 0) {
                tableBody.innerHTML = `
                    <tr>
                        <td colspan="5" class="p-4 text-center text-secondary">
                            No staff members found.
                        </td>
                    </tr>`;
                return;
            }

            // Populate table
            tableBody.innerHTML = result.data.map(staff => {
                const roleClass = getRoleColor(staff.role);
                const avatarLetter = staff.fullname.charAt(0).toUpperCase() || '?';
                const avatarColor = roleClass.split(' ')[1]; // e.g., 'text-primary'
                
                // Escape fullname for use in JavaScript string
                const safeFullname = staff.fullname.replace(/'/g, "\\'");

                return `
                    <tr class="hover:bg-bg-light/50 transition duration-150">
                        <td class="p-4 text-text-main font-bold flex items-center">
                            <img src="https://placehold.co/28x28/${avatarColor.substring(5)}/0a192f?text=${avatarLetter}" class="rounded-full mr-3 border border-border-color" alt="Staff Avatar">
                            ${staff.fullname || 'N/A'}
                        </td>
                        <td class="p-4 text-secondary">
                            <span class="inline-flex items-center px-3 py-1 rounded-full text-xs font-medium ${roleClass}">
                                ${staff.role || 'N/A'}
                            </span>
                        </td>
                        <td class="p-4 text-center">
                            <span class="inline-flex items-center px-3 py-1 rounded-full text-xs font-medium bg-success/10 text-success">
                                <span class="material-icons text-base mr-1">circle</span> Active
                            </span>
                        </td>
                        <td class="p-4 text-center text-sm text-secondary">${formatDate(staff.created_at)}</td>
                        <td class="p-4 text-right space-x-2">
                            <button class="icon-button" title="View Profile (Not Implemented)"><span class="material-icons text-lg">visibility</span></button>
                            <button class="icon-button" title="Edit Staff (Not Implemented)"><span class="material-icons text-lg">edit</span></button>
                            <button class="icon-button-danger" title="Delete Staff" onclick="openDeleteModal(${staff.id}, '${safeFullname}')">
                                <span class="material-icons text-lg">delete</span>
                            </button>
                        </td>
                    </tr>
                `;
            }).join('');

        } else {
            throw new Error(result.message || 'Failed to load data');
        }
    } catch (error) {
        console.error('Error fetching staff list:', error);
        tableBody.innerHTML = `
            <tr>
                <td colspan="5" class="p-4 text-center text-danger">
                    <span class="material-icons mr-2">error</span>
                    Failed to load staff roster.
                </td>
            </tr>`;
        showCustomMessage("Error", "Could not fetch staff list.", "danger");
    }
}

/**
 * Fetches the audit trail from the backend
 */
async function fetchAuditTrail() {
    const logList = document.getElementById('activity-log-list');
    logList.innerHTML = `
        <li class="p-3 text-center text-secondary">
            <span class="material-icons animate-spin">sync</span>
            Loading activity...
        </li>`;

    try {
        const response = await fetch('staff.php?action=get_audit_trail');
        const result = await response.json();

        if (result.status === 'success' && result.data) {
            if (result.data.length === 0) {
                logList.innerHTML = `<li class="p-3 text-center text-secondary">No recent activity found.</li>`;
                return;
            }

            // Populate the list
            logList.innerHTML = result.data.map(log => {
                const roleClass = getRoleColor(log.role);
                return `
                    <li class="py-3 px-2 flex justify-between items-center">
                        <div>
                            <p class="text-text-main text-sm">
                                <span class="font-bold ${roleClass} px-2 py-0.5 rounded">${log.fullname || 'Unknown'}</span>
                                ${log.action || 'performed an action'}
                            </p>
                        </div>
                        <span class="text-xs text-secondary whitespace-nowrap">${timeAgo(log.timestamp)}</span>
                    </li>
                `;
            }).join('');
        } else {
            throw new Error(result.message || 'Failed to load activity');
        }
    } catch (error) {
        console.error('Error fetching audit trail:', error);
        logList.innerHTML = `
            <li class="p-3 text-center text-danger">
                <span class="material-icons mr-1 text-base">error</span>
                Failed to load activity.
            </li>`;
    }
}


/**
 * Handles the "Add Staff" form submission
 */
async function handleAddStaff(event) {
    event.preventDefault();
    
    const passwordField = document.getElementById('staff-password');
    const confirmPasswordField = document.getElementById('staff-confirm-password');
    const passwordError = document.getElementById('password-match-error');
    
    // Reset errors
    passwordError.classList.add('hidden');
    addStaffErrorDiv.classList.add('hidden');
    
    // 1. Client-side password check
    if (passwordField.value !== confirmPasswordField.value) {
        passwordError.classList.remove('hidden');
        return;
    }

    // Disable button
    addStaffSubmitButton.disabled = true;
    addStaffSubmitButton.innerHTML = `<span class="material-icons animate-spin mr-2">sync</span> Saving...`;

    // 2. Prepare data
    const form = event.target;
    const formData = new FormData(form);
    formData.append('action', 'add_staff'); // Add the action for the backend

    try {
        // 3. Send to backend
        const response = await fetch('staff.php', {
            method: 'POST',
            body: formData
        });

        const result = await response.json();

        // 4. Handle response
        if (result.status === 'success') {
            closeStaffModal();
            showCustomMessage('Success', result.message || 'Staff member added!', 'success');
            fetchStaffList(); // Refresh the table
            fetchAuditTrail(); // Refresh the activity log
        } else {
            // Show backend error (e.g., "Email already exists")
            addStaffErrorDiv.textContent = result.message || 'An unknown error occurred.';
            addStaffErrorDiv.classList.remove('hidden');
        }

    } catch (error) {
        console.error('Error adding staff:', error);
        addStaffErrorDiv.textContent = 'A network error occurred. Please try again.';
        addStaffErrorDiv.classList.remove('hidden');
    } finally {
        // Re-enable button
        addStaffSubmitButton.disabled = false;
        addStaffSubmitButton.innerHTML = `<span class="material-icons mr-2">save</span> Save Staff`;
    }
}

/**
 * Handles the "Delete Staff" confirmation
 */
async function handleDeleteStaff() {
    const id = confirmDeleteButton.dataset.id;
    if (!id) return;

    // Disable button
    confirmDeleteButton.disabled = true;
    confirmDeleteButton.innerHTML = `<span class="material-icons animate-spin mr-2">sync</span> Deleting...`;

    // 1. Prepare data
    const formData = new FormData();
    formData.append('action', 'delete_staff');
    formData.append('id', id);

    try {
        // 2. Send to backend
        const response = await fetch('staff.php', {
            method: 'POST',
            body: formData
        });
        
        const result = await response.json();

        // 3. Handle response
        if (result.status === 'success') {
            closeDeleteModal();
            showCustomMessage('Success', result.message || 'Staff member deleted.', 'success');
            fetchStaffList(); // Refresh the table
            fetchAuditTrail(); // Refresh the activity log
        } else {
            showCustomMessage('Error', result.message || 'Could not delete staff.', 'danger');
        }

    } catch (error) {
        console.error('Error deleting staff:', error);
        showCustomMessage('Error', 'A network error occurred.', 'danger');
    } finally {
        // Re-enable button
        confirmDeleteButton.disabled = false;
        confirmDeleteButton.innerHTML = `<span class="material-icons mr-2">delete</span> Delete`;
    }
}

// --- Page Initialization ---
document.addEventListener('DOMContentLoaded', () => {
    // 1. Setup notification dropdown 
    setupNotificationDropdown();
    
    // 2. Load Profile Data (Name/Avatar/Settings)
    loadDashboardProfileData();
    
    // 3. Load the dynamic staff list
    fetchStaffList();

    // 4. Load the dynamic activity log
    fetchAuditTrail();
    
    // 5. Attach form submit listener
    document.getElementById('addStaffForm').addEventListener('submit', handleAddStaff);

    // 6. Attach delete confirm listener
    document.getElementById('confirm-delete-button').addEventListener('click', handleDeleteStaff);

    // 7. Attach export button listener
    document.getElementById('export-staff-button')?.addEventListener('click', () => {
        // Simply redirect to the export action URL
        window.location.href = 'staff.php?action=export_staff';
    });
    
    // 8. Global listener for closing dropdowns (Added from dashboard.php)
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

</script>
</body>
</html>