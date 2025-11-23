<?php
// bookings.php - All-in-one bookings page and backend using config.php and PDO
// REQUIRES: ../../backend/config.php (adjust path if needed)
// This file provides 'json_response', 'get_logged_in_user', and 'handle_notification_actions'.

session_start();

// Adjust the path as needed to correctly locate config.php
require_once __DIR__ . '/../../config.php';

// ==== GLOBAL UTILITIES & NOTIFICATIONS ====
require_once __DIR__ . '/staff-utils.php';

// Helper functions `json_response` and `get_logged_in_user` removed here as they are now
// provided by staff-utils.php via `function_exists` checks.

// ===================================
// ==== STAFF ID CHECK & DEFINITION ====
// ===================================
if (!isset($_SESSION['user_id'])) {
// Redirect to login if not authenticated
    if (!isset($_GET['action']) || !in_array($_GET['action'], ['get_profile', 'notifications', 'mark_read'])) {
        header('Location: ../../login.php'); // Adjust path as needed
        exit;
    }
}
$staff_id = $_SESSION['user_id'] ?? null;
$staff_user = $staff_id ? get_logged_in_user($pdo) : null;

// ASSUMPTION: To filter by assigned staff, a column named 'assigned_staff_id'
// MUST EXIST in the 'orders' table. If it does not, this filtering will fail.
$STAFF_FILTER_CLAUSE = $staff_id ? " AND o.assigned_staff_id = :staff_id " : "";
$STAFF_FILTER_PARAM = $staff_id ? ['staff_id' => $staff_id] : [];

// ============== AJAX HANDLERS (BOOKINGS & INVENTORY) ==============
if (isset($_GET['action'])) {
    
    // Check if the request is for a global notification action (like fetching or marking read).
    if (handle_notification_actions($pdo)) {
        // Handled and exited in staff-utils.php
    }

    // ALL other AJAX actions require authentication for this page
    if (!$staff_id) {
        http_response_code(401);
        json_response(['error' => 'Not authenticated']);
    }

    $action = $_GET['action'];

    // --- Inventory Configuration (Used for Inventory CRUD actions) ---
    $inventory_config = [
        'services' => 'services',
        'tyres' => 'tyres'
    ];
    
    // Check if the action is related to INVENTORY MANAGEMENT (No staff filtering needed here)
    if (in_array($action, ['list_inventory', 'details_inventory', 'save_inventory', 'delete_inventory'])) {
        $type = strtolower($_GET['type'] ?? ($_POST['type'] ?? '')); // Get type from GET or POST
        
        // Simple Authorization check
        $user_role = $staff_user['role'] ?? 'customer';
        if (!in_array($user_role, ['staff', 'manager', 'admin'])) {
            http_response_code(403);
            json_response(['error' => 'Permission denied. Inventory management restricted.']);
        }

        if (!isset($inventory_config[$type])) {
            http_response_code(400);
            json_response(['error' => 'Invalid inventory type specified.']);
        }
        
        $table = $inventory_config[$type];
        $is_tyre = ($type === 'tyres');

        try {
            switch ($action) {
                
                // --- INVENTORY: READ (Fetch all items) ---
                case 'list_inventory':
                    $stmt = $pdo->prepare("SELECT * FROM {$table} ORDER BY id DESC");
                    $stmt->execute();
                    $items = $stmt->fetchAll(PDO::FETCH_ASSOC);

                    foreach ($items as &$item) {
                        if (isset($item['prices'])) {
                            $item['prices'] = json_decode($item['prices'], true);
                        }
                    }
                    json_response(['success' => true, 'data' => $items]);
                    break;

                // --- INVENTORY: READ (Fetch single item details) ---
                case 'details_inventory':
                    if (!isset($_GET['id'])) {
                        http_response_code(400);
                        json_response(['error' => 'Item ID is required.']);
                    }
                    $id = $_GET['id'];
                    $stmt = $pdo->prepare("SELECT * FROM {$table} WHERE id = ?");
                    $stmt->execute([$id]);
                    $item = $stmt->fetch(PDO::FETCH_ASSOC);

                    if ($item) {
                        if (isset($item['prices'])) {
                            $item['prices'] = json_decode($item['prices'], true);
                        }
                        json_response(['success' => true, 'data' => $item]);
                    } else {
                        http_response_code(404);
                        json_response(['error' => 'Item not found.']);
                    }
                    break;

                // --- INVENTORY: CREATE / UPDATE (POST) ---
                case 'save_inventory':
                    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
                        http_response_code(405);
                        json_response(['error' => 'Method not allowed.']);
                    }

                    $id = $_POST['id'] ?? null;
                    $data = $_POST;
                    
                    // Fields required for Services
                    $service_fields = ['title', 'description', 'category', 'duration', 'warranty', 'features', 'img'];
                    // Fields required for Tyres (adds brand, size, stock)
                    $tyre_fields = array_merge($service_fields, ['brand', 'size', 'pattern', 'load_speed', 'stock']);
                    
                    $required_fields = $is_tyre ? ['title', 'description', 'brand', 'size', 'stock'] : ['title', 'description', 'category'];
                    
                    // Basic Validation
                    foreach ($required_fields as $field) {
                        if (!isset($data[$field]) || trim($data[$field]) === '') {
                             http_response_code(400);
                             json_response(['error' => "Missing required field: {$field}."]);
                        }
                    }

                    // --- Process Data ---
                    // 1. Ensure prices is stored as valid JSON string
                    $data['prices'] = json_encode(json_decode($data['prices'] ?? '{}', true));
                    if ($data['prices'] === false) {
                        http_response_code(400);
                        json_response(['error' => 'Invalid prices JSON format.']);
                    }
                    
                    // 2. Select only allowed fields for the database
                    $allowed_fields = $is_tyre ? $tyre_fields : $service_fields;
                    $final_data = [];
                    foreach ($allowed_fields as $field) {
                        if (isset($data[$field])) {
                            $final_data[$field] = $data[$field];
                        }
                    }
                    // Ensure prices are included
                    $final_data['prices'] = $data['prices'];

                    if ($id) {
                        // Update existing item
                        $fields = [];
                        $values = [];
                        
                        // Construct SET clause from final_data
                        foreach ($final_data as $key => $value) {
                            $fields[] = "{$key} = ?";
                            $values[] = $value;
                        }
                        $values[] = $id;

                        $sql = "UPDATE {$table} SET " . implode(', ', $fields) . " WHERE id = ?";
                        $stmt = $pdo->prepare($sql);
                        $success = $stmt->execute($values);
                        $message = $success ? 'Item updated successfully.' : 'Failed to update item.';
                        json_response(['success' => $success, 'message' => $message, 'id' => $id]);

                    } else {
                        // Create new item
                        $fields = implode(', ', array_keys($final_data));
                        $placeholders = implode(', ', array_fill(0, count($final_data), '?'));
                        $values = array_values($final_data);

                        $sql = "INSERT INTO {$table} ({$fields}) VALUES ({$placeholders})";
                        $stmt = $pdo->prepare($sql);
                        $success = $stmt->execute($values);
                        $last_id = $pdo->lastInsertId();
                        $message = $success ? 'Item created successfully.' : 'Failed to create item.';
                        json_response(['success' => $success, 'message' => $message, 'id' => $last_id]);
                    }
                    break;

                // --- INVENTORY: DELETE (POST) ---
                case 'delete_inventory':
                    if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !isset($_POST['id'])) {
                        http_response_code(400);
                        json_response(['error' => 'Item ID is required for deletion.']);
                    }
                    $id = $_POST['id'];

                    $stmt = $pdo->prepare("DELETE FROM {$table} WHERE id = ?");
                    $success = $stmt->execute([$id]);
                    $message = $success ? 'Item deleted successfully.' : 'Failed to delete item.';
                    json_response(['success' => $success, 'message' => $message]);
                    break;

                default:
                    // Should be caught by the outer switch, but included for completeness
                    http_response_code(400);
                    json_response(['error' => 'Unknown inventory action.']);
            }
        } catch (PDOException $e) {
            // Check for unique constraint violation (e.g., title + category unique index)
            if ($e->getCode() === '23000') {
                 http_response_code(409); // Conflict
                 json_response(['error' => 'A service or tyre with this title already exists in this category/brand.']);
            }
            http_response_code(500);
            json_response(['error' => 'Database error during inventory operation: ' . $e->getMessage()]);
        }
        exit; // Important: Exit after handling the inventory AJAX request

    } // End of Inventory Management Actions

    
    // --- Existing BOOKINGS & CORE Actions ---

    // 1. Booking stats (future bookings, priority count)
    if ($action === 'stats') {
        $now = date('Y-m-d H:i:s');
        $seven_days_later = date('Y-m-d H:i:s', strtotime('+7 days'));
        $month_start = date('Y-m-01 00:00:00');
        $month_end = date('Y-m-t 23:59:59');

        // Total upcoming (7 days) - NOW FILTERED BY ASSIGNED STAFF
        $stmt = $pdo->prepare("SELECT COUNT(*) as cnt FROM orders o WHERE appointment_date BETWEEN :now AND :seven_days AND status IN ('pending', 'confirmed') {$STAFF_FILTER_CLAUSE}");
        $stmt->execute(array_merge(['now' => $now, 'seven_days' => $seven_days_later], $STAFF_FILTER_PARAM));
        $total_upcoming = $stmt->fetch()['cnt'] ?? 0;

        // Today's Bookings - NOW FILTERED BY ASSIGNED STAFF
        $today_date = date('Y-m-d');
        $stmt = $pdo->prepare("SELECT COUNT(*) as cnt FROM orders o WHERE DATE(appointment_date) = :today_date AND status IN ('pending', 'confirmed') {$STAFF_FILTER_CLAUSE}");
        $stmt->execute(array_merge(['today_date' => $today_date], $STAFF_FILTER_PARAM));
        $kpi_today_count = $stmt->fetch()['cnt'] ?? 0;

        // Total Revenue (Month) - NOW FILTERED BY ASSIGNED STAFF
        $stmt = $pdo->prepare("SELECT SUM(amount) as total FROM orders o WHERE created_at BETWEEN :month_start AND :month_end AND status = 'complete' {$STAFF_FILTER_CLAUSE}");
        $stmt->execute(array_merge(['month_start' => $month_start, 'month_end' => $month_end], $STAFF_FILTER_PARAM));
        $kpi_revenue = $stmt->fetch()['total'] ?? 0;

        json_response([
            "total_upcoming" => (int)$total_upcoming,
            "today_count" => (int)$kpi_today_count,
            "revenue_month" => number_format($kpi_revenue, 2, '.', '')
        ]);
    }

    // 2. Calendar - bookings per day in selected month - NOW FILTERED BY ASSIGNED STAFF
    if ($action === 'calendar' && isset($_GET['month'])) {
        $month = $_GET['month']; // YYYY-MM
        // Find days with confirmed (not cancelled) bookings for calendar dots
        $sql = "SELECT DATE(appointment_date) as d, COUNT(*) as slots 
                FROM orders o
                WHERE DATE_FORMAT(appointment_date, '%Y-%m') = :month 
                  AND status IN ('pending','confirmed','complete','in_progress', 'paid') 
                  {$STAFF_FILTER_CLAUSE}
                GROUP BY d";
        $stmt = $pdo->prepare($sql);
        $stmt->execute(array_merge(['month' => $month], $STAFF_FILTER_PARAM));
        $calendar = [];
        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $calendar[$row['d']] = intval($row['slots']);
        }
        json_response($calendar);
    }

    // 3. Bookings for specific date (Table filter data) - NOT USED IN FRONTEND FILTER, BUT KEEP FOR COMPLETENESS
    if ($action === 'bookings_by_date' && isset($_GET['date'])) {
        $date = $_GET['date']; // YYYY-MM-DD
        $sql = "
            SELECT o.*, u.fullname as client, 
                   COALESCE(s.title, t.title) as item_title
            FROM orders o
            LEFT JOIN users u ON u.id = o.user_id
            LEFT JOIN services s ON s.id = o.item_id AND o.is_tyre = 0
            LEFT JOIN tyres t ON t.id = o.item_id AND o.is_tyre = 1
            WHERE DATE(o.appointment_date) = :date
            {$STAFF_FILTER_CLAUSE}
            ORDER BY o.appointment_date ASC
        ";
        $stmt = $pdo->prepare($sql);
        $stmt->execute(array_merge(['date' => $date], $STAFF_FILTER_PARAM));
        $results = [];
        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $results[] = [
                'id' => $row['id'],
                'client' => $row['client'],
                'service' => $row['item_title'],
                'appointment_date' => $row['appointment_date'],
                'status' => $row['status']
            ];
        }
        json_response($results);
    }

    // 4. Booking details (for modal) - NO FILTER NEEDED, details should be accessible if ID is known
    if ($action === 'details' && isset($_GET['id'])) {
        $id = $_GET['id'];
        $stmt = $pdo->prepare("
            SELECT o.*, u.fullname as client, 
                   COALESCE(s.title, t.title) as item_title
            FROM orders o
            LEFT JOIN users u ON u.id = o.user_id
            LEFT JOIN services s ON s.id = o.item_id AND o.is_tyre = 0
            LEFT JOIN tyres t ON t.id = o.item_id AND o.is_tyre = 1
            WHERE o.id = :id
        ");
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if ($row) {
            json_response([
                'id' => $row['id'],
                'client' => $row['client'],
                'service' => $row['item_title'],
                'appointment_date' => $row['appointment_date'],
                'status' => $row['status'],
                'vehicle_type' => $row['vehicle_type'],
                'car_model' => $row['car_model'],
                'plate_number' => $row['plate_number'],
                'contact_phone' => $row['contact_phone'],
                'amount' => $row['amount'],
                'notes' => $row['notes'],
                'is_tyre' => $row['is_tyre']
            ]);
        } else {
            http_response_code(404);
            json_response(['error' => 'Not found']);
        }
    }

    // 5. Cancel booking (POST) - NO FILTER NEEDED
    if ($action === 'cancel' && $_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['id'])) {
        $id = $_POST['id'];
        $stmt = $pdo->prepare("UPDATE orders SET status = 'canceled' WHERE id = ?");
        $stmt->execute([$id]);
        json_response(['success' => $stmt->rowCount() > 0]);
    }
    
    // 6. Update Booking Status (POST) - NO FILTER NEEDED
    if ($action === 'update_status' && $_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['id']) && isset($_POST['status'])) {
        $id = $_POST['id'];
        $new_status = strtolower($_POST['status']);
        
        // Sanitize status input to prevent arbitrary status setting
        // Removed 'pending' from this list as requested by the user's intent to remove "Mark Pending"
        $allowed_statuses = ['confirmed', 'in_progress', 'complete', 'canceled', 'paid']; 
        if (!in_array($new_status, $allowed_statuses)) {
            http_response_code(400);
            json_response(['error' => 'Invalid status provided.']);
        }

        $stmt = $pdo->prepare("UPDATE orders SET status = ? WHERE id = ?");
        $success = $stmt->execute([$new_status, $id]);

        if ($success) {
             json_response(['success' => true, 'message' => "Booking #{$id} status updated to {$new_status}.", 'new_status' => $new_status]);
        } else {
             json_response(['success' => false, 'error' => 'Failed to update booking status.']);
        }
    }

    // 7. GET PROFILE (for header) - NO FILTER NEEDED
    if ($action === 'get_profile') {
        $user = get_logged_in_user($pdo);
        if (!$user) {
            http_response_code(401);
            json_response(['error' => 'Not authenticated']);
        }
        unset($user['password']);

        // Explicitly JSON decode preferences if it's still a string (though get_logged_in_user should handle it)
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


    // Unknown action
    http_response_code(400);
    json_response(['error' => 'Unknown action']);
}

// ==================================
// ==== PAGE LOAD DATA FETCHING  =====
// ==================================

// The authentication check and staff setup are already done above.

// --- 1. Fetch All Bookings for Table - NOW FILTERED BY ASSIGNED STAFF ---
// NOTE: Fetches ONLY assigned bookings. JS handles client-side filtering.
$sql_bookings = "
    SELECT o.*, u.fullname as client, 
           COALESCE(s.title, t.title) as item_title
    FROM orders o
    LEFT JOIN users u ON u.id = o.user_id
    LEFT JOIN services s ON s.id = o.item_id AND o.is_tyre = 0
    LEFT JOIN tyres t ON t.id = o.item_id AND o.is_tyre = 1
    WHERE 1=1 {$STAFF_FILTER_CLAUSE}
    ORDER BY o.appointment_date DESC
";

$stmt = $pdo->prepare($sql_bookings);
$stmt->execute($STAFF_FILTER_PARAM);
$bookings = $stmt->fetchAll(PDO::FETCH_ASSOC);
$total_bookings = count($bookings);

// For pagination (show all for now, JS filters)
$bookings_to_show = $bookings; 
$pagination_string = "Showing 1-" . count($bookings_to_show) . " of $total_bookings bookings";

// --- 2. Fetch KPI Cards Data ---
// KPIs were handled in the AJAX block above (action=stats), but we need the initial load data
// The calculations are duplicated from the AJAX block, but they are now filtered.

// Today's Bookings
$stmt = $pdo->prepare("SELECT COUNT(*) as cnt FROM orders o WHERE DATE(appointment_date) = :today_date AND status IN ('pending', 'confirmed') {$STAFF_FILTER_CLAUSE}");
$stmt->execute(array_merge(['today_date' => date('Y-m-d')], $STAFF_FILTER_PARAM));
$kpi_today_count = $stmt->fetch()['cnt'] ?? 0;

// Upcoming Bookings (7 days)
$now = date('Y-m-d H:i:s');
$seven_days_later = date('Y-m-d H:i:s', strtotime('+7 days'));
$stmt = $pdo->prepare("SELECT COUNT(*) as cnt FROM orders o WHERE appointment_date BETWEEN :now AND :seven_days AND status IN ('pending', 'confirmed') {$STAFF_FILTER_CLAUSE}");
$stmt->execute(array_merge(['now' => $now, 'seven_days' => $seven_days_later], $STAFF_FILTER_PARAM));
$kpi_upcoming_count = $stmt->fetch()['cnt'] ?? 0;

// Total Revenue (Month)
$month_start = date('Y-m-01 00:00:00');
$month_end = date('Y-m-t 23:59:59');
$stmt = $pdo->prepare("SELECT SUM(amount) as total FROM orders o WHERE created_at BETWEEN :month_start AND :month_end AND status = 'complete' {$STAFF_FILTER_CLAUSE}");
$stmt->execute(array_merge(['month_start' => $month_start, 'month_end' => $month_end], $STAFF_FILTER_PARAM));
$kpi_revenue = $stmt->fetch()['total'] ?? 0;

// --- 3. Fetch Recent Activity (Uses Audit Trail for notifications) - NOW FILTERED BY ASSIGNED STAFF AND CURRENT MONTH ---
// NOTE: Shows recent activity for ALL bookings this month
$curMonth = date('Y-m'); // Add current month
$sql_activity = "
    SELECT o.*, u.fullname as client
    FROM orders o
    LEFT JOIN users u ON u.id = o.user_id
    WHERE DATE_FORMAT(o.created_at, '%Y-%m') = :curMonth {$STAFF_FILTER_CLAUSE}
    ORDER BY o.created_at DESC
    LIMIT 3
";
$stmt = $pdo->prepare($sql_activity);
$stmt->execute(array_merge(['curMonth' => $curMonth], $STAFF_FILTER_PARAM)); // Add curMonth
$recent_activities = $stmt->fetchAll(PDO::FETCH_ASSOC);

// --- 4. Fetch All Service Types for Filter (UNFILTERED) ---
$stmt_services = $pdo->query("SELECT DISTINCT title FROM services");
$services = $stmt_services->fetchAll(PDO::FETCH_COLUMN);

$stmt_tyres = $pdo->query("SELECT DISTINCT title FROM tyres");
$tyres = $stmt_tyres->fetchAll(PDO::FETCH_COLUMN);

$all_service_types = array_unique(array_merge($services, $tyres));
sort($all_service_types);


// Helper function to format time ago (simple version)
if (!function_exists('time_ago')) {
    function time_ago($datetime) {
        $now = new DateTime;
        $ago = new DateTime($datetime);
        $diff = $now->diff($ago);

        if ($diff->y > 0) return $diff->y . 'y ago';
        if ($diff->m > 0) return $diff->m . 'm ago';
        if ($diff->d > 0) return $diff->d . 'd ago';
        if ($diff->h > 0) return $diff->h . 'h ago';
        if ($diff->i > 0) return $diff->i . 'm ago';
        return 'just now';
    }
}

?>
<!DOCTYPE html>
<html lang="en" class="dark">
<head>
<meta charset="utf-8"/>
<meta content="width=device-width, initial-scale=1.0" name="viewport"/>
<title>Staff Bookings Dashboard</title>
<!-- Make sure this path is correct relative to the `admin` directory -->
<link href="../../assets/css/global.css" rel="stylesheet"/>
<link href="https://fonts.googleapis.com/css2?family=Orbitron:wght@400;500;700&display=swap" rel="stylesheet"/>
<link href="https://fonts.googleapis.com/css2?family=Roboto:wght@400;700&display=swap" rel="stylesheet"/>
<!-- 1. Load Material Icons (for sidebar/dropdowns) -->
<link href="https://fonts.googleapis.com/icon?family=Material+Icons" rel="stylesheet"/>
<!-- 2. Load Material Symbols Outlined (for main content) -->
<link href="https://fonts.googleapis.com/css2?family=Material+Symbols+Outlined" rel="stylesheet"/>
<script>
    // Pass PHP data to JS
    const all_service_types = <?php echo json_encode($all_service_types); ?>;
</script>
<script src="https://cdn.tailwindcss.com?plugins=forms,typography,container-queries"></script>

<!-- --- CUSTOM TAILWIND CONFIGURATION FOR THEME CONSISTENCY --- -->
<script>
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
                        padding: '0.5rem 1rem', // h-10 px-4
                        height: '2.5rem', // h-10
                        borderRadius: theme('borderRadius.lg'), // rounded-lg
                        transition: 'all 0.3s ease-in-out',
                        boxShadow: theme('boxShadow.glow-primary'),
                        display: 'flex',
                        alignItems: 'center',
                        justifyContent: 'center',
                        gap: theme('spacing.2'),
                        '&:hover': {
                            boxShadow: theme('boxShadow.glow-primary-hover'),
                            backgroundColor: theme('colors.primary'), // Tailwind 'primary/90' is hard to replicate, stick to glow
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
</script>
<!-- --- END CUSTOM TAILWIND CONFIGURATION --- -->

<script>
    // Inline bookings.js code
    document.addEventListener('DOMContentLoaded', function() {
        
        // --- STATE ---
        // FIX: Use today's local date for initialization
        const today = new Date();
        let currentYear = today.getFullYear();
        let currentMonth = today.getMonth(); // 0-11
        const currentMonthName = today.toLocaleString('default', { month: 'long' }); // Get month name
        // FIX: Use toISOString().split('T')[0] to get YYYY-MM-DD local date only
        let selectedDate = new Date(today.getTime() - (today.getTimezoneOffset() * 60000)).toISOString().split('T')[0];
        let calendarData = {}; // Stores { 'YYYY-MM-DD': count }
        let activeFilterDropdown = null; // Holds the currently open filter dropdown
        let currentStatusFilter = 'all'; // State for the status filter
        let currentServiceFilter = 'all';
        
        // MODIFICATION: Set default date filters to the current month
        const firstDayOfMonth = new Date(currentYear, currentMonth, 1);
        const lastDayOfMonth = new Date(currentYear, currentMonth + 1, 0);

        let currentDateFromFilter = new Date(firstDayOfMonth.getTime() - (firstDayOfMonth.getTimezoneOffset() * 60000)).toISOString().split('T')[0];
        let currentDateToFilter = new Date(lastDayOfMonth.getTime() - (lastDayOfMonth.getTimezoneOffset() * 60000)).toISOString().split('T')[0];
        // END MODIFICATION
        
        let activeActionDropdown = null; // State for the open booking action dropdown

        // --- CONSTANTS ---
        const calendarGrid = document.getElementById('calendar-grid'); // Original calendar
        const currentMonthYear = document.getElementById('current-month-year'); // Original
        const bookingsList = document.getElementById('bookings-list'); // Original
        const bookingsListDate = document.getElementById('bookings-list-date'); // Original
        const detailsModal = document.getElementById('bookingDetailsModal');
        const loadingOverlay = document.getElementById('loading-overlay');
        const calendarLoading = document.getElementById('calendar-loading'); // Original
        const bookingsLoading = document.getElementById('bookings-loading'); // Original
        
        // --- NEW CONFIRMATION MODAL CONSTANTS ---
        const confirmModal = document.getElementById('confirmationModal');
        const confirmTitle = document.getElementById('confirmModalTitle');
        const confirmMessage = document.getElementById('confirmModalMessage');
        const confirmButton = document.getElementById('confirmModalButton');
        const confirmCancelButton = document.getElementById('confirmModalCancelButton');

        // --- HELPER FUNCTIONS ---
        const showNotification = (message, type) => {
            // Placeholder for notification function (assumed to be included via notification.js)
            console.log(`[Notification ${type}]: ${message}`);
            if (typeof window.showNotification === 'function') {
                window.showNotification(message, type);
            }
        };

        const showLoading = (loader) => {
            if (loader) loader.classList.remove('hidden');
            else if (loadingOverlay) loadingOverlay.classList.remove('hidden', 'opacity-0');
        };
        const hideLoading = (loader) => {
            if (loader) loader.classList.add('hidden');
            else if (loadingOverlay) loadingOverlay.classList.add('hidden', 'opacity-0');
        };
        
        const getISODate = (date) => new Date(date.getTime() - (date.getTimezoneOffset() * 60000)).toISOString().split('T')[0];
        const getMonthYearString = (date) => date.toLocaleString('default', { month: 'long', year: 'numeric' });
        const getFullDateString = (dateString) => {
            const date = new Date(dateString + 'T00:00:00'); // Ensure local time
            return date.toLocaleString('default', { weekday: 'long', month: 'long', day: 'numeric', year: 'numeric' });
        };
        const getSimpleTime = (dateTimeString) => {
            const date = new Date(dateTimeString);
            return date.toLocaleString('en-US', { hour: 'numeric', minute: 'numeric', hour12: true });
        };
        
        // --- Custom Confirmation Modal Functions (Replaces native confirm()) ---
        function showConfirmModal(title, message, confirmAction, confirmText, isDestructive = false) {
            confirmTitle.textContent = title;
            confirmMessage.textContent = message;
            confirmButton.textContent = confirmText;
            
            // Reset button classes
            confirmButton.className = 'px-4 py-2 rounded-lg transition font-semibold';
            
            // Apply appropriate style
            if (isDestructive) {
                confirmButton.classList.add('bg-danger', 'text-gray-900', 'hover:bg-danger/80');
            } else {
                confirmButton.classList.add('bg-primary', 'text-gray-900', 'hover:bg-primary/80');
            }

            // Clear previous listeners and attach new one
            const newConfirmButton = confirmButton.cloneNode(true);
            confirmButton.parentNode.replaceChild(newConfirmButton, confirmButton);
            newConfirmButton.addEventListener('click', () => {
                closeModal(confirmModal);
                confirmAction(); // Execute the confirmed action
            });
            confirmCancelButton.onclick = () => closeModal(confirmModal);

            openModal(confirmModal);
        }

        // --- Combined Filter Function ---
        function applyFilters() {
            const searchInput = document.getElementById('searchInput');
            const bookingsTableBody = document.getElementById('bookingsTableBody');
            if (!searchInput || !bookingsTableBody) return;

            const searchTerm = searchInput.value.toLowerCase();
            const rows = bookingsTableBody.getElementsByTagName('tr');
            let visibleCount = 0;
            const noBookingsRow = document.getElementById('noBookingsRow'); // MODIFICATION: Get the row

            for (const row of rows) {
                // Ensure it's a data row
                if (!row.dataset.date) {
                    // This skips the noBookingsRow
                    continue;
                }

                const rowText = row.textContent.toLowerCase() || row.innerText.toLowerCase();
                
                // 1. Get Status
                const statusCell = row.children[4]; // (Booking, Customer, Service, Date, Status)
                const rowStatus = statusCell ? statusCell.textContent.trim().toLowerCase().replace(/\s/g, '_') : ''; // Normalize 'in progress' -> 'in_progress'

                // 2. Get Service
                const serviceCell = row.children[2];
                const rowService = serviceCell ? serviceCell.textContent.trim().toLowerCase() : '';
                
                // 3. Get Date
                const rowDateStr = row.dataset.date ? row.dataset.date.split(' ')[0] : ''; // Get 'YYYY-MM-DD'

                // --- Check Matches ---
                const statusMatch = (currentStatusFilter === 'all' || rowStatus === currentStatusFilter.replace(/\s/g, '_') || rowStatus === currentStatusFilter);
                const searchMatch = rowText.includes(searchTerm);
                const serviceMatch = (currentServiceFilter === 'all' || rowService.toLowerCase() === currentServiceFilter.toLowerCase());
                const dateMatch = (!currentDateFromFilter || (rowDateStr && rowDateStr >= currentDateFromFilter)) && 
                                  (!currentDateToFilter || (rowDateStr && rowDateStr <= currentDateToFilter));

                if (statusMatch && searchMatch && serviceMatch && dateMatch) {
                    row.style.display = ""; // Show row
                    visibleCount++;
                } else {
                    row.style.display = "none"; // Hide row
                }
            }
            
            // MODIFICATION: Add this block to control visibility of the "no results" row
            if (noBookingsRow) {
                if (visibleCount === 0) {
                    noBookingsRow.style.display = "table-row"; // MODIFICATION: Be explicit
                } else {
                    noBookingsRow.style.display = "none"; // Hide
                }
            }
            // END MODIFICATION
            
            // Update pagination text
            const paginationText = document.getElementById('pagination-text');
            const totalRows = Array.from(rows).filter(r => r.dataset.date).length;

            if(paginationText) {
                 paginationText.innerText = `Showing ${visibleCount} of ${totalRows} bookings`;
            }
        }
        
        // --- Status Filter Click Handler ---
        function handleStatusFilterClick(event) {
            event.preventDefault();
            const clickedLink = event.currentTarget;
            // Use the data-status value directly (e.g., 'pending', 'in_progress')
            currentStatusFilter = clickedLink.dataset.status.toLowerCase().replace(/\s/g, '_'); 
            
            // Update the status button text
            const statusButtonText = document.getElementById('statusFilterText');
            if (statusButtonText) {
                // Use the display name from the data attribute
                let displayName = clickedLink.dataset.status;
                if (displayName === 'all') displayName = 'Status';
                statusButtonText.textContent = displayName;
            }
            
            applyFilters();
            closeAllDropdowns();
        }

        /**
         * Applies the selected date range filter.
         */
        function handleDateRangeApplyClick() {
            const dateFromInput = document.getElementById('dateFromInput');
            const dateToInput = document.getElementById('dateToInput');
            
            if (dateFromInput && dateToInput) {
                currentDateFromFilter = dateFromInput.value;
                currentDateToFilter = dateToInput.value;
                
                // Update button text
                const dateRangeButtonText = document.getElementById('dateRangeFilterText');
                if (dateRangeButtonText) {
                    if (currentDateFromFilter && currentDateToInput.value) {
                        dateRangeButtonText.textContent = `${currentDateFromFilter} to ${currentDateToInput.value}`;
                    } else if (currentDateFromFilter) {
                        dateRangeButtonText.textContent = `From ${currentDateFromFilter}`;
                    } else if (currentDateToInput.value) {
                        dateRangeButtonText.textContent = `Until ${currentDateToInput.value}`;
                    } else {
                        dateRangeButtonText.textContent = 'Date Range';
                    }
                }
            }
            
            applyFilters();
            closeAllDropdowns();
        }

        /**
         * Resets the date range filter.
         */
        function resetDateRangeFilter() {
            // 1. Reset date filter state
            currentDateFromFilter = '';
            currentDateToFilter = '';
            
            // 2. Reset calendar state to current month/today
            const today = new Date();
            currentYear = today.getFullYear();
            currentMonth = today.getMonth();
            selectedDate = getISODate(today);
            
            // 3. Update filter button text
            const dateRangeButtonText = document.getElementById('dateRangeFilterText');
            if (dateRangeButtonText) {
                dateRangeButtonText.textContent = 'Date Range';
            }

            // 4. Reset input values in the currently open dropdown (for visual reset)
            const dateFromInput = document.getElementById('dateFromInput');
            const dateToInput = document.getElementById('dateToInput');
            if (dateFromInput) dateFromInput.value = '';
            if (dateToInput) dateToInput.value = '';
            
            // 5. Refresh calendar display (to show current month)
            const initialMonth = getISODate(new Date(currentYear, currentMonth, 1)).substring(0, 7);
            fetchCalendarData(initialMonth);

            // 6. Apply filter to table (clears date filter)
            applyFilters();
            closeAllDropdowns();
        }

        // --- Service Filter Click Handler ---
        function handleServiceFilterClick(event) {
            event.preventDefault();
            const clickedLink = event.currentTarget;
            currentServiceFilter = clickedLink.dataset.service; // Will be 'all' or a service name
            
            // Update the status button text
            const serviceButtonText = document.getElementById('serviceFilterText');
            if (serviceButtonText) {
                serviceButtonText.textContent = currentServiceFilter === 'all' ? 'Service Type' : currentServiceFilter;
            }
            
            applyFilters();
            closeAllDropdowns();
        }

        // --- Filter Dropdown ---
        function handleFilterClick(event) {
            event.stopPropagation(); // Stop click from bubbling to the window
            const button = event.currentTarget;
            const filterType = button.id.replace('Filter', ''); // e.g., 'status'
            const dropdown = document.getElementById('genericFilterDropdown');
            const dropdownTitle = document.getElementById('filterDropdownTitle');
            const dropdownContent = document.getElementById('filterDropdownContent');

            if (!dropdown || !dropdownTitle || !dropdownContent) return;

            // If it's already open and clicked on the same button, close it
            if (activeFilterDropdown === dropdown && !dropdown.classList.contains('hidden')) {
                dropdown.classList.add('hidden');
                activeFilterDropdown = null;
                return;
            }
            
            // Close other dropdowns
            closeAllDropdowns();

            // --- Populate and Position the Dropdown ---
            // 1. Clear old content
            dropdownContent.innerHTML = '';
            
            // 2. Populate new content based on filterType
            switch (filterType) {
                case 'dateRange':
                    dropdownTitle.innerText = 'Select Date Range';
                    // === UPDATED HTML WITH RESET BUTTON ===
                    dropdownContent.innerHTML = `
                        <div class="p-2 space-y-2">
                            <label class="text-xs text-secondary">From</label>
                            <input id="dateFromInput" type="date" class="w-full bg-bg-light border-border-color rounded-md text-sm text-text-main focus:ring-primary focus:border-primary" value="${currentDateFromFilter}">
                            <label class="text-xs text-secondary">To</label>
                            <input id="dateToInput" type="date" class="w-full bg-bg-light border-border-color rounded-md text-sm text-text-main focus:ring-primary focus:border-primary" value="${currentDateToFilter}">
                            <div class="flex gap-2 pt-2">
                                <button id="applyDateRangeButton" class="w-1/2 primary-button text-sm h-9">Apply</button>
                                <button id="resetDateRangeButton" class="w-1/2 flex h-9 items-center justify-center gap-x-2 rounded-lg bg-bg-light px-4 text-secondary hover:bg-border-color text-sm font-semibold">Reset</button>
                            </div>
                        </div>`;
                    
                    // Add event listeners to the new buttons
                    document.getElementById('applyDateRangeButton').addEventListener('click', handleDateRangeApplyClick);
                    document.getElementById('resetDateRangeButton').addEventListener('click', resetDateRangeFilter);
                    // ======================================
                    break;
                case 'status':
                    dropdownTitle.innerText = 'Filter by Status';
                    // --- UPDATED STATUS OPTIONS (Removed Pending) ---
                    dropdownContent.innerHTML = `
                        <a href="#" class="filter-status-link flex items-center px-4 py-2 text-sm text-text-main hover:bg-bg-light hover:text-primary rounded-md" data-status="Pending">
                            <span class="size-2 rounded-full bg-warning mr-2"></span> Pending
                        </a>
                        <a href="#" class="filter-status-link flex items-center px-4 py-2 text-sm text-text-main hover:bg-bg-light hover:text-primary rounded-md" data-status="Confirmed">
                            <span class="size-2 rounded-full bg-success mr-2"></span> Confirmed
                        </a>
                        <a href="#" class="filter-status-link flex items-center px-4 py-2 text-sm text-text-main hover:bg-bg-light hover:text-primary rounded-md" data-status="In Progress">
                            <span class="size-2 rounded-full bg-primary mr-2"></span> In Progress
                        </a>
                        <a href="#" class="filter-status-link flex items-center px-4 py-2 text-sm text-text-main hover:bg-bg-light hover:text-primary rounded-md" data-status="Paid">
                            <span class="size-2 rounded-full bg-indigo-500 mr-2"></span> Paid
                        </a>
                        <a href="#" class="filter-status-link flex items-center px-4 py-2 text-sm text-text-main hover:bg-bg-light hover:text-primary rounded-md" data-status="Complete">
                            <span class="size-2 rounded-full bg-green-500 mr-2"></span> Completed
                        </a>
                        <a href="#" class="filter-status-link flex items-center px-4 py-2 text-sm text-text-main hover:bg-bg-light hover:text-primary rounded-md" data-status="Cancelled">
                            <span class="size-2 rounded-full bg-danger mr-2"></span> Cancelled
                        </a>
                        <a href="#" class="filter-status-link flex items-center px-4 py-2 text-sm text-text-main hover:bg-bg-light hover:text-primary rounded-md" data-status="all">Show All</a>`;
                    
                    // Add event listeners to the new links
                    dropdownContent.querySelectorAll('.filter-status-link').forEach(link => {
                        link.addEventListener('click', handleStatusFilterClick);
                    });
                    break;
                case 'service':
                    dropdownTitle.innerText = 'Filter by Service';
                    
                    // Build service links
                    let serviceLinks = `<a href="#" class="filter-service-link flex items-center px-4 py-2 text-sm text-text-main hover:bg-bg-light hover:text-primary rounded-md" data-service="all">Show All</a>`;
                    if (typeof all_service_types !== 'undefined' && all_service_types.length > 0) {
                        all_service_types.forEach(service => {
                            if (service) { // Ensure not null/empty
                                 serviceLinks += `<a href="#" class="filter-service-link flex items-center px-4 py-2 text-sm text-text-main hover:bg-bg-light hover:text-primary rounded-md" data-service="${service.replace(/"/g, '&quot;')}">${service}</a>`;
                            }
                        });
                    }
                    
                    dropdownContent.innerHTML = `
                        <div class="max-h-60 overflow-y-auto">
                            ${serviceLinks}
                        </div>`;
                    
                    // Add event listeners to the new links
                    dropdownContent.querySelectorAll('.filter-service-link').forEach(link => {
                        link.addEventListener('click', handleServiceFilterClick);
                    });
                    break;
            }

            // 3. Position it
            const buttonRect = button.getBoundingClientRect();
            const containerRect = document.getElementById('filterDropdownContainer').getBoundingClientRect();
            
            dropdown.style.left = `${buttonRect.left - containerRect.left}px`;
            dropdown.style.top = `${buttonRect.bottom - containerRect.top + 8}px`; // 8px for gap

            // 4. Show it
            dropdown.classList.remove('hidden');
            activeFilterDropdown = dropdown;
        }

        // --- API FUNCTIONS ---
        
        /**
         * Fetches booking stats (total, high priority)
         */
        async function fetchStats() {
            try {
                // Use relative path for AJAX
                const response = await fetch('?action=stats');
                if (!response.ok) {
                    if (response.status === 401) showNotification('Session expired. Please log in.', 'danger');
                    throw new Error('Network response was not ok');
                }
                const data = await response.json();
                if (data.error) {
                    showNotification(data.error, 'danger');
                    return;
                }
                
                // Try to update new KPI cards if they exist
                const kpiToday = document.getElementById('kpi-today');
                const kpiUpcoming = document.getElementById('kpi-upcoming');
                const kpiRevenue = document.getElementById('kpi-revenue');

                if (kpiToday) {
                    kpiToday.innerText = data.today_count || 0;
                }
                if (kpiUpcoming) {
                    kpiUpcoming.innerText = data.total_upcoming || 0;
                }
                if (kpiRevenue) {
                    // NOTE: This might be incorrect if the user is not in the US, but we'll keep '₱' from PHP
                    kpiRevenue.innerText = `₱${parseFloat(data.revenue_month || 0).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 })}`;
                }

            } catch (error) {
                console.error('Failed to fetch stats:', error);
                // Don't show notification, just fail silently
            }
        }

        /**
         * Fetches calendar booking counts for a given month (YYYY-MM)
         * @param {string} month
         */
        async function fetchCalendarData(month) {
            // Check for new compact calendar
            const compactCalendarMonth = document.getElementById('compact-calendar-month');
            const compactCalendarGrid = document.getElementById('compact-calendar-grid');
            
            // FIX: Use currentYear and currentMonth set by JS, not string manipulation that triggers UTC/TZ issues
            const displayDate = new Date(currentYear, currentMonth, 1);
            if (compactCalendarMonth) compactCalendarMonth.innerText = getMonthYearString(displayDate);
            
            try {
                // Use relative path for AJAX
                const response = await fetch(`?action=calendar&month=${month}`);
                if (!response.ok) throw new Error('Network response was not ok');
                calendarData = await response.json();
                if (calendarData.error) {
                    showNotification(calendarData.error, 'danger');
                    return;
                }
                
                if (compactCalendarGrid) renderCompactCalendar(); // Render new compact calendar

            } catch (error) {
                console.error('Failed to fetch calendar data:', error);
                showNotification('Failed to load calendar data.', 'danger');
            } finally {
                // if (calendarLoading) hideLoading(calendarLoading); // No loading spinner on this one
            }
        }
        
        /**
         * Fetches all bookings for a specific date (YYYY-MM-DD) - Not used in the main table anymore, but kept for legacy/side panel
         */
        async function fetchBookingsForDate(date) {
            // This function is generally replaced by the main table rendering on load.
            // Keeping it in for consistency with the side panel list logic if needed later.
            return;
        }
        
        /**
         * Fetches detailed information for a specific booking ID
         * @param {string|number} bookingId
         */
        async function fetchBookingDetails(bookingId) {
            // Re-use logic from cancelBooking for confirmation
            closeBookingActionsDropdown();
            showLoading();
            try {
                // Use relative path for AJAX
                const response = await fetch(`?action=details&id=${bookingId}`);
                if (!response.ok) throw new Error('Network response was not ok');
                const details = await response.json();
                if (details.error) throw new Error(details.error);
                
                renderBookingDetails(details);
                openModal(detailsModal);
            } catch (error) {
                console.error('Failed to fetch booking details:', error);
                showNotification('Failed to load booking details.', 'danger');
            } finally {
                hideLoading();
            }
        }
        
        /**
         * Sends a request to cancel a booking
         * @param {string|number} bookingId
         * @param {string} status The current status of the booking
         */
        async function cancelBooking(bookingId, status) {
             closeBookingActionsDropdown();

            if (status === 'canceled' || status === 'completed' || status === 'complete') {
                showNotification(`Booking #${bookingId} is already ${status}. Cannot cancel.`, 'warning');
                return;
            }
            
            // --- NEW: Use custom confirmation modal ---
            const bookingRef = `#BK-${bookingId}`;
            const message = `Are you sure you want to cancel ${bookingRef}? This action cannot be undone.`;
            
            showConfirmModal(
                'Confirm Cancellation', 
                message, 
                // Confirmation action (Callback function to execute on 'Yes')
                async () => {
                    showLoading();
                    try {
                        const formData = new FormData();
                        formData.append('id', bookingId);
                        
                        const response = await fetch('?action=cancel', {
                            method: 'POST',
                            body: formData
                        });
                        
                        if (!response.ok) throw new Error('Network response was not ok');
                        const result = await response.json();
                        
                        if (result.success) {
                            showNotification('Booking successfully cancelled.', 'success');
                            closeModal(detailsModal);
                            location.reload(); 
                        } else {
                            throw new Error(result.error || 'Failed to cancel booking.');
                        }
                    } catch (error) {
                        console.error('Failed to cancel booking:', error);
                        showNotification(error.message, 'danger');
                    } finally {
                        hideLoading();
                    }
                }, 
                'Yes, Cancel Booking', // Confirm button text
                true // Is destructive action (uses danger color)
            );
            // --- END NEW MODAL ---
        }
        
        /**
         * Sends a request to update the booking status.
         * @param {number} bookingId 
         * @param {string} newStatus 
         */
        async function updateBookingStatus(bookingId, newStatus) {
            closeBookingActionsDropdown();
            
            const displayStatus = newStatus.replace('_', ' ').split(' ').map(w => w.charAt(0).toUpperCase() + w.slice(1)).join(' ');
            const message = `Change status of booking #BK-${bookingId} to ${displayStatus}?`;

            // --- NEW: Use custom confirmation modal ---
            showConfirmModal(
                'Confirm Status Change', 
                message, 
                // Confirmation action (Callback function to execute on 'Yes')
                async () => {
                    showLoading();
                    try {
                        const formData = new FormData();
                        formData.append('id', bookingId);
                        formData.append('status', newStatus);
                        
                        const response = await fetch('?action=update_status', {
                            method: 'POST',
                            body: formData
                        });
                        
                        if (!response.ok) throw new Error('Network response was not ok or failed validation.');
                        const result = await response.json();
                        
                        if (result.success) {
                            showNotification(result.message, 'success');
                            location.reload(); 
                        } else {
                            throw new Error(result.error || 'Failed to update status.');
                        }
                    } catch (error) {
                        console.error('Failed to update status:', error);
                        showNotification(error.message, 'danger');
                    } finally {
                        hideLoading();
                    }
                }, 
                'Confirm Change', // Confirm button text
                false // Not destructive action (uses primary color)
            );
            // --- END NEW MODAL ---
        }


        // --- DROPDOWN ACTION HANDLERS ---

        /**
         * Toggles the booking actions dropdown menu.
         * @param {Event} event 
         * @param {number} bookingId 
         * @param {string} status 
         */
        function toggleBookingActionsDropdown(event, bookingId, status) {
            event.stopPropagation();
            const button = event.currentTarget;
            const dropdown = button.nextElementSibling; // The actual dropdown menu

            if (!dropdown) return;

            // Close the currently active dropdown if it's not this one
            if (activeActionDropdown && activeActionDropdown !== dropdown) {
                closeBookingActionsDropdown();
            }

            const isVisible = dropdown.classList.contains('opacity-100');

            if (isVisible) {
                closeBookingActionsDropdown();
            } else {
                // Update dropdown links
                const viewLink = dropdown.querySelector('.action-view');
                const cancelLink = dropdown.querySelector('.action-cancel');
                const statusLinks = dropdown.querySelectorAll('.action-status');
                
                const currentStatus = status.toLowerCase().replace(/\s/g, '_');

                if (viewLink) {
                    viewLink.onclick = () => fetchBookingDetails(bookingId);
                }

                if (cancelLink) {
                    // Only allow cancel if status is pending, confirmed, in_progress, or paid
                    const canCancel = ['pending', 'confirmed', 'in_progress', 'paid'].includes(currentStatus);
                    cancelLink.onclick = () => cancelBooking(bookingId, status);
                    
                    if (canCancel) {
                        cancelLink.classList.remove('opacity-50', 'pointer-events-none');
                    } else {
                        cancelLink.classList.add('opacity-50', 'pointer-events-none');
                    }
                }
                
                // Set up Status Links
                statusLinks.forEach(link => {
                    const targetStatus = link.dataset.status;
                    link.onclick = () => updateBookingStatus(bookingId, targetStatus);
                    
                    // Disable link if it is the current status
                    if (targetStatus === currentStatus) {
                        link.classList.add('opacity-50', 'pointer-events-none');
                    } else {
                        link.classList.remove('opacity-50', 'pointer-events-none');
                    }
                });

                // Show the dropdown
                dropdown.classList.remove('opacity-0', 'scale-95', 'pointer-events-none');
                dropdown.classList.add('opacity-100', 'scale-100', 'pointer-events-auto');
                activeActionDropdown = dropdown;
            }
        }
        
        /**
         * Closes the currently active booking actions dropdown.
         */
        function closeBookingActionsDropdown() {
            if (activeActionDropdown) {
                activeActionDropdown.classList.remove('opacity-100', 'scale-100', 'pointer-events-auto');
                activeActionDropdown.classList.add('opacity-0', 'scale-95', 'pointer-events-none');
                activeActionDropdown = null;
            }
        }


        // --- RENDER FUNCTIONS ---

        /**
         * Renders the (new) compact calendar grid
         */
        function renderCompactCalendar() {
            const compactCalendarGrid = document.getElementById('compact-calendar-grid');
            if (!compactCalendarGrid) return; // Guard clause

            compactCalendarGrid.innerHTML = ''; // Clear
            
            const firstDay = (new Date(currentYear, currentMonth, 1).getDay() + 6) % 7; // 0=Mon, 1=Tue...
            const daysInMonth = new Date(currentYear, currentMonth + 1, 0).getDate();
            // FIX: Get today's local date string
            const todayDateStr = getISODate(new Date()); 

            // Add empty cells for the first day's offset
            for (let i = 0; i < firstDay; i++) {
                compactCalendarGrid.appendChild(document.createElement('div'));
            }

            // Add day cells
            for (let i = 1; i <= daysInMonth; i++) {
                const dayEl = document.createElement('div');
                const dayDate = new Date(currentYear, currentMonth, i);
                // FIX: Generate YYYY-MM-DD for comparison using local time helper
                const dayISODate = getISODate(dayDate); 
                
                dayEl.className = 'relative text-center text-sm w-8 h-8 flex items-center justify-center mx-auto cursor-pointer';
                
                let content = `<span class="z-10 relative">${i}</span>`;

                // Add dot for bookings
                if (calendarData[dayISODate] && calendarData[dayISODate] > 0) {
                    content += `<span class="absolute inset-0 m-auto size-2 rounded-full bg-primary/50 z-0"></span>`;
                }
                
                dayEl.innerHTML = content;

                // Styling
                if (dayISODate === selectedDate) {
                    dayEl.classList.add('text-gray-900', 'bg-primary', 'rounded-full', 'font-bold');
                } else if (dayISODate === todayDateStr) { // FIX: Use corrected todayDateStr
                    dayEl.classList.add('text-primary', 'border', 'border-primary', 'rounded-full');
                } else {
                    dayEl.classList.add('text-text-main', 'hover:bg-bg-light', 'rounded-full');
                }

                dayEl.addEventListener('click', () => {
                    selectedDate = dayISODate;
                    // Trigger date range filter to highlight the selected day's bookings
                    currentDateFromFilter = dayISODate;
                    currentDateToFilter = dayISODate;
                    // Update button text to reflect the single-day filter
                    document.getElementById('dateRangeFilterText').textContent = dayISODate;

                    renderCompactCalendar(); // Re-render to select the day
                    applyFilters(); // Apply the filter to the main table
                });
                compactCalendarGrid.appendChild(dayEl);
            }
        }
        
        /**
         * Populates the details modal with booking information
         * @param {object} d - Booking details object
         */
        function renderBookingDetails(d) {
            const title = d.service; // Use the combined title from the API
            const date = getFullDateString(d.appointment_date.split(' ')[0]);
            const time = getSimpleTime(d.appointment_date);
            
            document.getElementById('modal-title').innerText = title;
            document.getElementById('modal-client').innerText = d.client || 'N/A';
            document.getElementById('modal-date').innerText = date;
            document.getElementById('modal-time').innerText = time;
            document.getElementById('modal-status').innerText = d.status;
            document.getElementById('modal-phone').innerText = d.contact_phone || 'N/A';
            document.getElementById('modal-vehicle-type').innerText = d.vehicle_type || 'N/A';
            document.getElementById('modal-model').innerText = d.car_model || 'N/A';
            document.getElementById('modal-plate').innerText = d.plate_number || 'N/A';
            document.getElementById('modal-notes').innerText = d.notes || 'No notes provided.';
            document.getElementById('modal-amount').innerText = d.amount ? `₱${parseFloat(d.amount).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 })}` : 'N/A';

            // Update status badge color
            const statusBadge = document.getElementById('modal-status');
            statusBadge.className = 'text-xs font-medium uppercase px-2 py-0.5 rounded-full'; // Reset
            let statusColor = 'text-secondary';
            let statusDisplay = d.status;
            
            const currentStatus = d.status.toLowerCase().replace(/\s/g, '_');

            if (currentStatus === 'complete' || currentStatus === 'completed') {
                statusColor = 'text-green-500'; // Completed should be success green
                statusDisplay = 'Completed';
            } else if (currentStatus === 'canceled' || currentStatus === 'cancelled') {
                statusColor = 'text-danger';
                statusDisplay = 'Cancelled';
            } else if (currentStatus === 'pending') {
                statusColor = 'text-warning';
                statusDisplay = 'Pending';
            } else if (currentStatus === 'confirmed') {
                statusColor = 'text-success'; 
                statusDisplay = 'Confirmed';
            } else if (currentStatus === 'in_progress') {
                statusColor = 'text-primary'; 
                statusDisplay = 'In Progress';
            } else if (currentStatus === 'paid') {
                statusColor = 'text-indigo-500'; 
                statusDisplay = 'Paid';
            }
            
            statusBadge.innerText = statusDisplay;
            statusBadge.classList.add(statusColor, `${statusColor.replace('text-', 'bg-')}/10`);
            
            // Show/hide cancel button
            const cancelButton = document.getElementById('modal-cancel-button');
            if (currentStatus === 'pending' || currentStatus === 'confirmed' || currentStatus === 'in_progress' || currentStatus === 'paid') {
                cancelButton.classList.remove('hidden');
                // Use the updated cancelBooking function signature
                cancelButton.onclick = () => cancelBooking(d.id, d.status);
            } else {
                cancelButton.classList.add('hidden');
            }
        }
        
        // --- EVENT HANDLERS & INITIALIZATION ---

        /**
         * Changes the calendar to the previous month
         */
        function prevMonth() {
            if (currentMonth === 0) {
                currentMonth = 11;
                currentYear--;
            } else {
                currentMonth--;
            }
            const month = getISODate(new Date(currentYear, currentMonth, 1)).substring(0, 7);
            fetchCalendarData(month);
        }

        /**
         * Changes the calendar to the next month
         */
        function nextMonth() {
            if (currentMonth === 11) {
                currentMonth = 0;
                currentYear++;
            } else {
                currentMonth++;
            }
            const month = getISODate(new Date(currentYear, currentMonth, 1)).substring(0, 7);
            fetchCalendarData(month);
        }

        // --- Modal ---
        function openModal(modal) {
            if (modal) {
                // Remove 'hidden' and set pointer-events to auto
                modal.classList.remove('hidden', 'opacity-0', 'pointer-events-none');
                modal.classList.add('flex');
                setTimeout(() => modal.classList.add('opacity-100', 'pointer-events-auto'), 10);
            }
        }
        function closeModal(modal) {
            if (modal) {
                // Fade out and disable pointer events before hiding
                modal.classList.remove('opacity-100', 'pointer-events-auto');
                modal.classList.add('opacity-0');
                setTimeout(() => modal.classList.add('hidden', 'pointer-events-none'), 300);
            }
        }
        
        // --- Sidebar ---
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
                // Check for current page or dashboard default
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
                    clientSubMenu.classList.add('hidden'); // Ensure submenu is closed if not active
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

        // --- START: Header JS (Copied from dashboard.php) ---
        
        // This function loads profile data and sets theme
        async function loadDashboardProfileData() {
            try {
                // Use relative path
                const res = await fetch('?action=get_profile');
                if (!res.ok) {
                    // const nameEl = document.getElementById('dashboard-user-name'); // Removed
                    // if (nameEl) nameEl.textContent = 'Welcome, Staff'; // Removed
                    return;
                }
                const data = await res.json();
                if (data.error) {
                    // document.getElementById('dashboard-user-name').textContent = 'Welcome (Error)'; // Removed
                    return;
                }
                // const nameEl = document.getElementById('dashboard-user-name'); // Removed
                // if (nameEl) { // Removed
                //     const displayName = data.fullname || data.email || 'User'; // Removed
                //     nameEl.textContent = `Welcome, ${displayName.split(' ')[0]}`; // Removed
                // } // Removed
                const avatarEl = document.getElementById('dashboard-user-avatar');
                if (avatarEl) {
                    const defaultAvatar = 'https://placehold.co/32x32/0a192f/00e5ff?text=S';
                    const profilePic = data.preferences?.profilePictureUrl;
                    if (profilePic) {
                        // FIX: Path needs to be relative to the root, not the page
                        avatarEl.src = '../' + profilePic; 
                    } else {
                        const initials = (data.fullname || 'S').charAt(0).toUpperCase();
                        avatarEl.src = `https://placehold.co/32x32/0a192f/00e5ff?text=${initials}`;
                    }
                    avatarEl.onerror = () => {
                        avatarEl.src = defaultAvatar;
                        avatarEl.onerror = null;
                    };
                }
                const isDark = data.preferences?.isDarkMode === true;
                document.documentElement.classList.toggle('dark', isDark);
            } catch (e) {
                console.error('Error loading profile data:', e);
                // const nameEl = document.getElementById('dashboard-user-name'); // Removed
                // if (nameEl) { nameEl.textContent = 'Welcome (Error)'; } // Removed
            }
        }
        
        // --- NEW: Mark All As Read Function ---
        async function markAllAsRead() {
            const button = document.getElementById('mark-all-read-button');
            const originalText = button.textContent;
            button.disabled = true;
            button.textContent = 'Marking...';
            
            try {
                const res = await fetch('bookings.php?action=mark_all_read', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({})
                });

                if (res.ok) {
                    await fetchNotifications();
                } else {
                    showNotification('Failed to mark all as read.', 'danger');
                }
            } catch (error) {
                console.error('Error marking all as read:', error);
                showNotification('Network error while marking notifications.', 'danger');
            } finally {
                button.textContent = originalText;
                button.disabled = false;
            }
        }


        // --- NOTIFICATION JS (Copied from dashboard.php) ---
        async function fetchNotifications() {
            try {
                const res = await fetch('bookings.php?action=notifications'); 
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
                        
                        // Mark as read without blocking navigation
                        fetch('bookings.php?action=mark_read', {
                            method: 'POST',
                            headers: { 'Content-Type': 'application/json' },
                            body: JSON.stringify({ notification_id: id })
                        }).then(res => {
                            // Optimistically update the UI if the fetch succeeds
                            if (res.ok) {
                                if (document.getElementById('notification-dropdown').classList.contains('opacity-100')) {
                                    fetchNotifications(); 
                                }
                            }
                        }).catch(error => console.error('Error marking read:', error));
                        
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
        
        // --- Dropdowns (Copied from dashboard.php) ---
        function closeFilterDropdown() {
            if (activeFilterDropdown && !activeFilterDropdown.classList.contains('hidden')) {
                activeFilterDropdown.classList.add('hidden');
                activeFilterDropdown = null;
            }
        }
        
        function closeAllDropdowns() {
            closeProfileDropdown();
            closeNotificationDropdown();
            closeFilterDropdown(); // Add this
            closeBookingActionsDropdown(); // Add action dropdown closure
        }
        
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
            
            closeAllDropdowns(); // Close all other dropdowns first
            
            if (isVisible) {
                closeProfileDropdown();
            } else {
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

            closeAllDropdowns(); // Close all other dropdowns first

            if (isVisible) {
                closeNotificationDropdown();
            } else {
                fetchNotifications(); // Fetch data when opening
                dropdown.classList.remove('opacity-0', 'scale-95', 'pointer-events-none');
                dropdown.classList.add('opacity-100', 'scale-100', 'pointer-events-auto');
            }
        }
        
        // --- END: Header JS ---
        
        
        // --- ATTACH LISTENERS ---
        
        // Attach listeners for *new* compact calendar
        const prevMonthBtn = document.getElementById('compact-prev-month');
        const nextMonthBtn = document.getElementById('compact-next-month');
        if (prevMonthBtn) prevMonthBtn.addEventListener('click', prevMonth);
        if (nextMonthBtn) nextMonthBtn.addEventListener('click', nextMonth);
        
        // Attach listeners for modal
        const modalCloseBtn = document.getElementById('modal-close-button');
        if (modalCloseBtn) modalCloseBtn.addEventListener('click', () => closeModal(detailsModal));
        if (detailsModal) detailsModal.addEventListener('click', (e) => {
            if (e.target.id === 'bookingDetailsModal') closeModal(detailsModal);
        });
        
        // Attach global listeners
        window.toggleProfileDropdown = toggleProfileDropdown;
        window.toggleNotificationDropdown = toggleNotificationDropdown;
        window.toggleClientSubMenu = toggleClientSubMenu;
        window.toggleBookingActionsDropdown = toggleBookingActionsDropdown; // Expose new function
        window.updateBookingStatus = updateBookingStatus; // Expose new function
        window.cancelBooking = cancelBooking; // Expose updated function
        window.markAllAsRead = markAllAsRead; // Expose new mark all as read function

        
        // Global click listener to close dropdowns
        document.addEventListener('click', (event) => {
            // Close profile dropdown
            const profileDropdown = document.getElementById('profile-dropdown');
            const profileButton = document.getElementById('profile-icon-button');
            if (profileDropdown && profileButton && !profileDropdown.contains(event.target) && !profileButton.contains(event.target)) {
                closeProfileDropdown();
            }
            
            // Close notification dropdown
            const notifDropdown = document.getElementById('notification-dropdown');
            const notifButton = document.getElementById('notification-icon-button');
            if (notifDropdown && notifButton && !notifDropdown.contains(event.target) && !notifButton.contains(event.target)) {
                 closeNotificationDropdown();
            }

            // Close filter dropdown
            const filterDropdown = document.getElementById('genericFilterDropdown');
            const dateRangeFilter = document.getElementById('dateRangeFilter');
            const statusFilter = document.getElementById('statusFilter');
            const serviceFilter = document.getElementById('serviceFilter');

            if (filterDropdown && !filterDropdown.contains(event.target) &&
                dateRangeFilter && !dateRangeFilter.contains(event.target) &&
                statusFilter && !statusFilter.contains(event.target) &&
                serviceFilter && !serviceFilter.contains(event.target)
            ) {
                closeFilterDropdown();
            }

            // Close action dropdown
            // Ensure click target isn't inside any action button/dropdown pair
            let isClickInsideAction = false;
            const actionButtons = document.querySelectorAll('.action-dropdown-container');
            actionButtons.forEach(container => {
                if (container.contains(event.target)) {
                    isClickInsideAction = true;
                }
            });
            if (!isClickInsideAction) {
                closeBookingActionsDropdown();
            }
        });
        
        // --- Initial Load ---
        function initializeDashboard() {
            setActiveLink();
            loadDashboardProfileData(); // Load header data
            fetchNotifications(); // Load initial notification count
            fetchStats(); // Update KPIs on load via AJAX
            
            // FIX: Use the local date to generate the correct YYYY-MM string
            const today = new Date();
            const year = today.getFullYear();
            const month = String(today.getMonth() + 1).padStart(2, '0');
            const initialMonth = `${year}-${month}`;

            fetchCalendarData(initialMonth); // This will call renderCompactCalendar
            
            // Attach search and filter listeners
            const searchInput = document.getElementById('searchInput');
            if (searchInput) {
                searchInput.addEventListener('input', applyFilters); // Use the combined function
            }
            
            // Attach placeholder listeners to filter buttons
            const filters = ['dateRangeFilter', 'statusFilter', 'serviceFilter']; 
            filters.forEach(id => {
                const button = document.getElementById(id);
                if (button) {
                    button.addEventListener('click', handleFilterClick);
                }
            });
            
            // ADDED: Update date range button text on initial load
            const dateRangeButtonText = document.getElementById('dateRangeFilterText');
            if (dateRangeButtonText && currentDateFromFilter && currentDateToFilter) {
                // Display user-friendly "Current Month" text
                dateRangeButtonText.textContent = `${currentMonthName} ${currentYear}`;
            }
            // END ADDED
            
            // Apply initial filter (to count rows)
            applyFilters();
        }

        initializeDashboard();
    });
</script>
<style>
    /* Tailwind config provides colors and fonts now.
        This section keeps necessary custom styles (like scrollbar, spinner, and overriding for the theme). 
    */
    
    .dashboard-container { height: 100vh; overflow-y: auto; }
    
    /* Loading Spinner */
    .spinner {
        border-top-color: #00e5ff; /* Use explicit theme color */
        animation: spin 1s linear infinite;
    }
    @keyframes spin {
        to { transform: rotate(360deg); }
    }

    /* Custom scrollbar */
    ::-webkit-scrollbar {
        width: 8px;
        height: 8px;
    }
    ::-webkit-scrollbar-track {
        background: #0a192f; /* bg-main */
    }
    ::-webkit-scrollbar-thumb {
        background: #2a3a54; /* bg-light */
        border-radius: 4px;
    }
    ::-webkit-scrollbar-thumb:hover {
        background: rgba(0, 229, 255, 0.3); /* border-color */
    }

    /* Fix for icon font size */
    .material-symbols-outlined {
        font-variation-settings: 'FILL' 0, 'wght' 400, 'GRAD' 0, 'opsz' 24;
        font-size: 20px; /* Ensure default size */
    }

    /* Fix for date input icon color */
    input[type="date"]::-webkit-calendar-picker-indicator {
        filter: invert(1) brightness(0.7);
    }
    /* Custom style for action dropdown visibility */
    .action-dropdown-menu {
        /* Standard Tailwind dropdown styles applied inline/via JS */
        /* Ensure it sits on top of table content */
        z-index: 20; 
    }
</style>
</head>
<body class="bg-bg-main font-body text-text-main antialiased dashboard-container">

<!-- Full-page loading overlay (initially hidden) -->
<div id="loading-overlay" class="fixed inset-0 bg-bg-main/80 flex items-center justify-center z-50 hidden opacity-0 transition-opacity duration-300 pointer-events-none">
    <div class="spinner w-12 h-12 rounded-full border-4 border-bg-light"></div>
</div>

<!-- Main Content Flex Container -->
<div class="flex">
    <!-- Sidebar (Original) -->
    <aside class="w-64 fixed top-0 left-0 h-full bg-bg-card border-r border-border-color p-4 flex flex-col z-30">
        <div class="text-2xl font-display text-primary mb-8 border-b border-border-color pb-4">
            Staff Portal
        </div>
        <nav class="space-y-2 flex-grow">
            <!-- Dashboard Link -->
            <a href="dashboard.php" class="flex items-center sidebar-link p-3">
                <span class="material-icons mr-3 text-lg">dashboard</span>
                Dashboard
            </a>
            <!-- Bookings Link (Active) -->
            <a href="bookings.php" class="flex items-center sidebar-link p-3 active">
                <span class="material-icons mr-3 text-lg">schedule</span>
                Bookings
            </a>
            <!-- Clients Parent/Submenu Block (Consistent with dashboard.php) -->
            <div>
                <!-- Clients Parent Link -->
                <a href="#" id="clients-parent-link" onclick="toggleClientSubMenu(event)" class="flex items-center p-3 sidebar-link">
                    <span class="material-icons mr-3 text-lg">people</span>
                    Clients
                    <span id="client-toggle-icon" class="material-icons ml-auto text-sm transition-transform duration-300">
                        keyboard_arrow_right <!-- Initial arrow content -->
                    </span>
                </a>
                
                <div id="client-sub-menu" class="space-y-1 pt-1 transition-all duration-300 ease-in-out hidden">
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
                <span class="material-icons mr-3 text-lg">payments</span>
                Payments
            </a>
            <a href="reports.php" class="flex items-center sidebar-link p-3">
                <span class="material-icons mr-3 text-lg">assessment</span>
                Reports
            </a>
        </nav>
        
        <div class="mt-8 text-center border-t border-border-color pt-4">
            <p class="text-sm text-secondary">V 1.2.1</p>
        </div>
    </aside>

    <!-- Main Content Area (New Structure + Re-themed) -->
    <div class="flex-1 ml-64 p-8">
        
        <!-- NEW HEADER from dashboard.php -->
        <header class="flex justify-between items-center pb-6 border-b border-border-color/50 mb-8">
            <div>
                <!-- Title changed for this page -->
                <h1 class="text-3xl font-display text-primary">Bookings Dashboard</h1>
                <!-- Kept user name span for consistency -->
                <!-- <span id="dashboard-user-name" class="text-lg text-secondary font-body">Welcome...</span> -->
            </div>
            <div class="flex items-center space-x-4">
                <div class="relative">
                    <button id="notification-icon-button" onclick="toggleNotificationDropdown(event)" class="relative p-2 rounded-full bg-bg-light hover:bg-bg-light/75 transition duration-150 text-text-main hover:text-primary">
                        <span class="material-icons">notifications</span>
                        <span id="notification-count" class="absolute top-0 right-0 inline-flex items-center justify-center w-5 h-5 text-xs font-bold leading-none text-gray-900 transform translate-x-1/2 -translate-y-1/2 bg-primary rounded-full ring-2 ring-bg-main">...</span>
                    </button>
                    <!-- Notification Dropdown (Dynamic Content) -->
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
                        <a href="#" onclick="window.openSettingsModal(event); closeProfileDropdown();" class="flex items-center px-4 py-2 text-sm text-text-main hover:bg-bg-light hover:text-primary">
                            <span class="material-icons mr-2 text-base">account_circle</span>
                            Profile & Settings
                        </a>
                        <a href="../../logout.php" class="block px-4 py-2 text-sm text-text-main hover:bg-bg-light hover:text-primary border-t border-border-color/50 mt-1 pt-2">Log Out</a>
                    </div>
                </div>
            </div>
        </header>

        <!-- NEW MAIN TAG with class to create two-column layout -->
        <main class="flex gap-6">
            <!-- Left Column (Original content from bookings.php) -->
            <div class="flex-1 flex flex-col gap-6">
                
                <!-- Filters & Search -->
                <div class="card p-4 flex flex-col gap-4">
                    <!-- SearchBar and Chips -->
                    <div class="flex flex-col sm:flex-row gap-4">
                    <label class="flex flex-col h-12 w-full sm:w-2/5">
                    <div class="flex w-full flex-1 items-stretch rounded-lg h-full bg-bg-light">
                    <div class="text-secondary flex items-center justify-center pl-4">
                    <span class="material-symbols-outlined">search</span>
                    </div>
                    <!-- UPDATED PLACEHOLDER -->
                    <input id="searchInput" class="form-input flex w-full min-w-0 flex-1 resize-none overflow-hidden text-text-main focus:outline-0 focus:ring-0 border-none bg-transparent h-full placeholder:text-secondary pl-2 text-sm" placeholder="Search by ID, Name, Service..." value=""/>
                    </div>
                    </label>
                    <div class="flex gap-2 overflow-x-auto pb-2">
                    <!-- ADDED IDs TO BUTTONS -->
                    <button id="dateRangeFilter" class="flex h-12 shrink-0 items-center justify-center gap-x-2 rounded-lg bg-bg-light px-4 text-secondary hover:bg-border-color">
                    <p id="dateRangeFilterText" class="text-sm font-medium">Date Range</p>
                    <span class="material-symbols-outlined">expand_more</span>
                    </button>
                    <button id="statusFilter" class="flex h-12 shrink-0 items-center justify-center gap-x-2 rounded-lg bg-bg-light px-4 text-secondary hover:bg-border-color">
                    <p id="statusFilterText" class="text-sm font-medium">Status</p>
                    <span class="material-symbols-outlined">expand_more</span>
                    </button>
                    <button id="serviceFilter" class="flex h-12 shrink-0 items-center justify-center gap-x-2 rounded-lg bg-bg-light px-4 text-secondary hover:bg-border-color">
                    <p id="serviceFilterText" class="text-sm font-medium">Service Type</p>
                    <span class="material-symbols-outlined">expand_more</span>
                    </button>
                    <!-- REMOVED Staff Filter -->
                    </div>
                    </div>
                    <!-- NEW: Filter Dropdowns (HIDDEN BY DEFAULT) -->
                    <div id="filterDropdownContainer" class="relative w-full h-0">
                        <!-- Generic Dropdown Menu Structure -->
                        <div id="genericFilterDropdown" class="absolute z-20 w-60 bg-bg-card border border-border-color rounded-lg shadow-xl py-2 hidden transform origin-top">
                            <div class="px-4 py-2 text-sm font-semibold text-primary border-b border-border-color/50" id="filterDropdownTitle">
                                Filter by...
                            </div>
                            <div class="p-2" id="filterDropdownContent">
                                <!-- Content will be populated by JS -->
                            </div>
                        </div>
                    </div>
                </div>
                <!-- Bookings Table -->
                <div class="card overflow-hidden flex-1 flex flex-col">
                    <!-- REMOVED overflow-x-auto from this wrapper div -->
                    <div>
                    <!-- FIX: Added table-fixed to ensure the table consumes the full width of the container -->
                    <table class="w-full text-sm text-left table-fixed">
                    <thead class="text-xs text-primary uppercase bg-bg-light/50">
                    <tr>
                    <!-- UPDATED COLUMN WIDTHS -->
                    <th class="px-6 py-3 font-bold w-[12%]" scope="col">Booking ID</th>
                    <th class="px-6 py-3 font-bold w-[25%]" scope="col">Customer</th>
                    <th class="px-6 py-3 font-bold w-[20%]" scope="col">Service</th>
                    <th class="px-6 py-3 font-bold w-[17%]" scope="col">Date &amp; Time</th>
                    <!-- REMOVED Staff Header -->
                    <th class="px-6 py-3 font-bold w-[13%]" scope="col">Status</th>
                    <th class="px-6 py-3 font-bold text-right w-[10%]" scope="col">Price</th>
                    <th class="px-6 py-3 w-[50px]" scope="col"><span class="sr-only">Actions</span></th>
                    </tr>
                    </thead>
                    <!-- ADDED ID HERE -->
                    <tbody id="bookingsTableBody" class="text-text-main">
                        <?php 
                        $has_bookings = !empty($bookings_to_show);
                        if ($has_bookings):
                            foreach ($bookings_to_show as $booking):
                        ?>
                                <?php
                                    // Determine service name (using the COALESCE result)
                                    $service_name = $booking['item_title'];
                                    if (empty($service_name)) {
                                        $service_name = $booking['is_tyre'] ? 'Tyre Order' : 'Service Order';
                                    }
                                    
                                    // Format date
                                    $date_time = new DateTime($booking['appointment_date']);
                                    $formatted_date = $date_time->format('d M, h:i A');
                                    
                                    // Determine status class and display text
                                    $status_class = '';
                                    $status_dot = '';
                                    $status_display = ucfirst(strtolower($booking['status']));
                                    
                                    $current_status = strtolower($booking['status']);

                                    // Normalize status for display and set colors
                                    if ($current_status === 'complete') {
                                        $status_display = 'Completed';
                                    } elseif ($current_status === 'in_progress') {
                                        $status_display = 'In Progress';
                                    } elseif ($current_status === 'canceled') {
                                        $status_display = 'Cancelled';
                                    } elseif ($current_status === 'paid') {
                                        $status_display = 'Paid';
                                    }

                                    switch ($current_status) {
                                        case 'pending':
                                            $status_class = 'bg-warning/10 text-warning';
                                            $status_dot = 'bg-warning';
                                            break;
                                        case 'confirmed':
                                            $status_class = 'bg-success/10 text-success';
                                            $status_dot = 'bg-success';
                                            break;
                                        case 'in_progress':
                                            $status_class = 'bg-primary/10 text-primary'; // Using primary/cyan for in-progress
                                            $status_dot = 'bg-primary';
                                            break;
                                        case 'paid': // Added Paid Status Color
                                            $status_class = 'bg-indigo-500/10 text-indigo-500'; 
                                            $status_dot = 'bg-indigo-500';
                                            break;
                                        case 'completed':
                                        case 'complete':
                                            $status_class = 'bg-green-500/10 text-green-500'; // Specific green for completed
                                            $status_dot = 'bg-green-500';
                                            break;
                                        case 'cancelled':
                                        case 'canceled':
                                            $status_class = 'bg-danger/10 text-danger';
                                            $status_dot = 'bg-danger';
                                            break;
                                        default:
                                             $status_class = 'bg-secondary/10 text-secondary';
                                             $status_dot = 'bg-secondary';
                                             break;
                                    }
                                    
                                    $booking_id = htmlspecialchars($booking['id']);
                                    $booking_status = htmlspecialchars($booking['status']);
                                ?>
                                <tr class="border-b border-border-color hover:bg-bg-light/50 group" data-date="<?php echo htmlspecialchars($booking['appointment_date']); ?>">
                                    <td class="px-6 py-4 font-mono text-xs text-secondary">#BK-<?php echo $booking_id; ?></td>
                                    <td class="px-6 py-4 font-medium text-text-main"><?php echo htmlspecialchars($booking['client'] ?? 'Unknown'); ?></td>
                                    <td class="px-6 py-4"><?php echo htmlspecialchars($service_name); ?></td>
                                    <td class="px-6 py-4"><?php echo $formatted_date; ?></td>
                                    <!-- REMOVED Staff Cell -->
                                    <td class="px-6 py-4">
                                        <span class="inline-flex items-center gap-1.5 rounded-full px-2 py-1 text-xs font-medium <?php echo $status_class; ?>">
                                            <span class="size-1.5 rounded-full <?php echo $status_dot; ?>"></span>
                                            <?php echo htmlspecialchars($status_display); ?>
                                        </span>
                                    </td>
                                    <td class="px-6 py-4 text-right">₱<?php echo htmlspecialchars(number_format($booking['amount'], 2)); ?></td>
                                    
                                    <!-- UPDATED ACTION CELL with Dropdown Menu -->
                                    <td class="px-6 py-4 text-center">
                                        <div class="relative inline-block text-left action-dropdown-container">
                                            <button 
                                                onclick="toggleBookingActionsDropdown(event, <?php echo $booking_id; ?>, '<?php echo $booking_status; ?>')" 
                                                class="p-1 rounded-full text-secondary hover:bg-bg-light hover:text-primary transition">
                                                <span class="material-symbols-outlined">more_vert</span>
                                            </button>
                                            <!-- Dropdown Menu (Hidden by default) -->
                                            <div class="action-dropdown-menu absolute right-0 mt-2 w-48 bg-bg-card border border-border-color rounded-lg shadow-xl py-1 transform origin-top-right transition-all duration-200 opacity-0 scale-95 pointer-events-none">
                                                <a href="#" class="action-view flex items-center px-4 py-2 text-sm text-text-main hover:bg-bg-light hover:text-primary">
                                                    <span class="material-symbols-outlined mr-2 text-base">visibility</span>
                                                    View Details
                                                </a>
                                                <div class="h-px bg-border-color/50 my-1"></div>
                                                <!-- REMOVED: Mark Pending option -->
                                                <a href="#" data-status="confirmed" class="action-status flex items-center px-4 py-2 text-sm text-success hover:bg-bg-light">
                                                    <span class="material-symbols-outlined mr-2 text-base">check_circle</span>
                                                    Mark Confirmed
                                                </a>
                                                <a href="#" data-status="in_progress" class="action-status flex items-center px-4 py-2 text-sm text-primary hover:bg-bg-light">
                                                    <span class="material-symbols-outlined mr-2 text-base">build</span>
                                                    Mark In Progress
                                                </a>
                                                <a href="#" data-status="paid" class="action-status flex items-center px-4 py-2 text-sm text-indigo-500 hover:bg-bg-light">
                                                    <span class="material-symbols-outlined mr-2 text-base">payments</span>
                                                    Mark Paid
                                                </a>
                                                <a href="#" data-status="complete" class="action-status flex items-center px-4 py-2 text-sm text-green-500 hover:bg-bg-light">
                                                    <span class="material-symbols-outlined mr-2 text-base">done_all</span>
                                                    Mark Completed
                                                </a>
                                                <div class="h-px bg-border-color/50 my-1"></div>
                                                <a href="#" class="action-cancel flex items-center px-4 py-2 text-sm text-danger hover:bg-danger/20 transition">
                                                    <span class="material-symbols-outlined mr-2 text-base">cancel</span>
                                                    Cancel Booking
                                                </a>
                                            </div>
                                        </div>
                                    </td>
                                </tr>
                            <?php 
                            endforeach; 
                        endif;
                        ?>
                        
                        <!-- 
                            MODIFIED: Always render this row. 
                            If $has_bookings is true, it will be hidden by default (and JS will show it if filters match nothing).
                            If $has_bookings is false, it will be visible by default.
                        -->
                        <tr id="noBookingsRow" class="<?php echo $has_bookings ? 'hidden' : ''; ?>">
                            <td colspan="7" class="text-center py-8 text-secondary">
                                <!-- Give a different message based on whether there are bookings to filter or none at all -->
                                <?php echo $has_bookings ? 'No bookings found matching your criteria.' : 'No bookings found.'; ?>
                            </td>
                        </tr>
                    </tbody>
                    </table>
                    </div>
                    <!-- Pagination -->
                    <div class="mt-auto px-6 py-3 flex items-center justify-between border-t border-border-color">
                    <p id="pagination-text" class="text-sm text-secondary"><?php echo $pagination_string; ?></p>
                    <div class="flex items-center gap-2">
                    <button class="flex items-center justify-center h-8 w-8 rounded-lg border border-border-color hover:bg-bg-light text-secondary disabled:opacity-50" disabled=""><span class="material-symbols-outlined">chevron_left</span></button>
                    <button class="flex items-center justify-center h-8 w-8 rounded-lg border border-border-color hover:bg-bg-light text-secondary"><span class="material-symbols-outlined">chevron_right</span></button>
                    </div>
                    </div>
                </div>
            </div>
            <!-- Right Sidebar (Original content from bookings.php) -->
            <aside class="w-80 flex-shrink-0 flex flex-col gap-6">
                <!-- Compact Calendar -->
                <div class="card p-4">
                    <div class="flex items-center justify-between mb-4">
                    <button id="compact-prev-month" class="p-1 rounded-full text-secondary hover:bg-bg-light"><span class="material-symbols-outlined">chevron_left</span></button>
                    <p id="compact-calendar-month" class="font-bold text-sm text-text-main">Loading...</p>
                    <button id="compact-next-month" class="p-1 rounded-full text-secondary hover:bg-bg-light"><span class="material-symbols-outlined">chevron_right</span></button>
                    </div>
                    <div class="grid grid-cols-7 gap-2 text-center text-xs text-secondary">
                    <div>Mo</div><div>Tu</div><div>We</div><div>Th</div><div>Fr</div><div>Sa</div><div>Su</div>
                    </div>
                    <div id="compact-calendar-grid" class="grid grid-cols-7 gap-y-2 text-center text-sm mt-2">
                        <!-- JS will populate this -->
                    </div>
                </div>
                <!-- KPI Summary Cards -->
                <div class="flex flex-col gap-4">
                    <div class="card p-4">
                    <p class="text-sm text-secondary">Today's Bookings</p>
                    <p id="kpi-today" class="text-2xl font-bold text-text-main mt-1">
                    <?php echo htmlspecialchars(is_numeric($kpi_today_count) ? $kpi_today_count : 0); ?>
                    </p>
                    </div>
                    <div class="card p-4">
                    <p class="text-sm text-secondary">Upcoming Bookings (7 days)</p>
                    <p id="kpi-upcoming" class="text-2xl font-bold text-text-main mt-1">
                    <?php echo htmlspecialchars(is_numeric($kpi_upcoming_count) ? $kpi_upcoming_count : 0); ?>
                    </p>
                    </div>
                    <div class="card p-4">
                    <p class="text-sm text-secondary">Total Revenue (Month)</p>
                    <p id="kpi-revenue" class="text-2xl font-bold text-success mt-1">
                    ₱<?php echo htmlspecialchars(number_format(is_numeric($kpi_revenue) ? $kpi_revenue : 0, 2)); ?>
                    </p>
                    </div>
                </div>
                <!-- Recent Activity -->
                <div class="card p-4">
                    <h3 class="text-sm font-bold text-text-main mb-4">Recent Activity</h3>
                    <ul class="space-y-4">
                        <?php if (empty($recent_activities)): ?>
                            <li class="text-sm text-secondary">No bookings for this month.</li>
                        <?php else: ?>
                            <?php foreach ($recent_activities as $activity): ?>
                                <?php
                                    $icon = 'add_task';
                                    $icon_class = 'text-primary bg-primary/20';
                                    $client_name = htmlspecialchars($activity['client'] ?? 'Unknown');
                                    $text = 'New order (#BK-' . $activity['id'] . ') placed by ' . $client_name;
                                    
                                    $current_status = strtolower($activity['status']);
                                    
                                    if ($current_status == 'canceled' || $current_status == 'cancelled') {
                                        $icon = 'cancel';
                                        $icon_class = 'text-danger bg-danger/20';
                                        $text = 'Booking #BK-' . $activity['id'] . ' by ' . $client_name . ' was cancelled.';
                                    } else if ($current_status == 'paid') {
                                        $icon = 'payments';
                                        $icon_class = 'text-indigo-500 bg-indigo-500/20';
                                        $text = 'Booking #BK-' . $activity['id'] . ' payment received from ' . $client_name;
                                    } else if ($current_status == 'completed' || $current_status == 'complete') {
                                        $icon = 'done_all';
                                        $icon_class = 'text-success bg-success/20';
                                        $text = 'Booking #BK-' . $activity['id'] . ' completed by ' . $client_name;
                                    }
                                ?>
                                <li class="flex items-start gap-3">
                                    <div class="rounded-full size-8 flex items-center justify-center flex-shrink-0 <?php echo $icon_class; ?>">
                                        <span class="material-symbols-outlined" style="font-size: 16px;"><?php echo $icon; ?></span>
                                    </div>
                                    <div>
                                        <p class="text-sm text-text-main"><?php echo $text; ?></p>
                                        <p class="text-xs text-secondary"><?php echo time_ago($activity['created_at']); ?></p>
                                    </div>
                                </li>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </ul>
                </div>
            </aside>
        </main> <!-- Close new <main> tag -->
    </div> <!-- Close new <div.flex-1.ml-64.p-8> tag -->
</div>

<!-- Booking Details Modal (Original) -->
<div id="bookingDetailsModal" class="fixed inset-0 bg-bg-main/80 flex items-center justify-center z-40 p-4 hidden opacity-0 transition-opacity duration-300 pointer-events-none">
    <div class="card w-full max-w-2xl max-h-[90vh] flex flex-col">
        <!-- Modal Header -->
        <div class="flex justify-between items-center p-5 border-b border-border-color">
            <h3 id="modal-title" class="text-2xl font-display text-primary">Booking Details</h3>
            <button id="modal-close-button" class="p-1 rounded-full text-secondary hover:text-primary hover:bg-bg-light transition">
                <span class="material-icons">close</span>
            </button>
        </div>
        
        <!-- Modal Body -->
        <div class="p-6 overflow-y-auto space-y-6">
            
            <!-- Top Row: Client & Date -->
            <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                <div class="md:col-span-1">
                    <p class="text-sm text-secondary mb-1">Client</p>
                    <p id="modal-client" class="text-lg text-text-main font-semibold">...</p>
                </div>
                <div class="md:col-span-1">
                    <p class="text-sm text-secondary mb-1">Date</p>
                    <p id="modal-date" class="text-lg text-text-main">...</p>
                </div>
                <div class="md:col-span-1">
                    <p class="text-sm text-secondary mb-1">Time</p>
                    <p id="modal-time" class="text-lg text-text-main">...</p>
                </div>
            </div>
            
            <!-- Second Row: Status & Phone -->
            <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                 <div>
                    <p class="text-sm text-secondary mb-1">Status</p>
                    <span id="modal-status" class="text-xs font-medium uppercase px-2 py-0.5 rounded-full">...</span>
                </div>
                <div>
                    <p class="text-sm text-secondary mb-1">Contact Phone</p>
                    <p id="modal-phone" class="text-lg text-text-main">...</p>
                </div>
                <div>
                    <p class="text-sm text-secondary mb-1">Amount</p>
                    <p id="modal-amount" class="text-lg text-success font-semibold">...</p>
                </div>
            </div>

            <!-- Third Row: Vehicle Details -->
            <div class="border-t border-border-color pt-4">
                <p class="text-primary font-display mb-2">Vehicle Information</p>
                <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                    <div>
                        <p class="text-sm text-secondary mb-1">Vehicle Type</p>
                        <p id="modal-vehicle-type" class="text-text-main">...</p>
                    </div>
                    <div>
                        <p class="text-sm text-secondary mb-1">Model</p>
                        <p id="modal-model" class="text-text-main">...</p>
                    </div>
                    <div>
                        <p class="text-sm text-secondary mb-1">Plate Number</p>
                        <p id="modal-plate" class="text-text-main">...</p>
                    </div>
                </div>
            </div>
            
             <!-- Fourth Row: Notes -->
            <div class="border-t border-border-color pt-4">
                <p class="text-primary font-display mb-2">Notes</p>
                <!-- Using theme colors for notes background and border -->
                <p id="modal-notes" class="text-text-main text-sm bg-bg-main p-3 rounded-lg border border-border-color/50 min-h-[50px]">...</p>
            </div>
            
        </div>
        
        <!-- Modal Footer (using theme colors) -->
        <div class="flex justify-end items-center p-5 border-t border-border-color space-x-3">
            <button id="modal-cancel-button" class="px-4 py-2 rounded-lg bg-danger/20 text-danger hover:bg-danger/40 transition font-semibold hidden">
                Cancel Booking
            </button>
            <button onclick="closeModal(document.getElementById('bookingDetailsModal'))" class="px-4 py-2 rounded-lg bg-bg-light text-text-main hover:bg-border-color transition font-semibold">
                Close
            </button>
        </div>
    </div>
</div>

<!-- ========================================================= -->
<!-- NEW: Custom Confirmation Modal (Hidden by Default) -->
<!-- ========================================================= -->
<!-- REMOVED pointer-events-none from initial state. JS will manage it. -->
<div id="confirmationModal" class="fixed inset-0 z-50 flex items-center justify-center bg-bg-main/80 backdrop-blur-sm p-4 opacity-0 transition-opacity duration-300 hidden">
    <div class="w-full max-w-sm bg-bg-card rounded-lg shadow-xl border border-border-color/50" onclick="event.stopPropagation()">
        
        <div class="p-6">
            <h3 id="confirmModalTitle" class="text-xl font-bold text-primary mb-3">Confirmation</h3>
            <p id="confirmModalMessage" class="text-sm text-text-main mb-6">Are you sure you want to proceed?</p>
            
            <div class="flex justify-end space-x-3">
                <button id="confirmModalCancelButton" onclick="closeModal(document.getElementById('confirmationModal'))" class="px-4 py-2 rounded-lg bg-bg-light text-secondary hover:bg-border-color transition font-semibold">
                    No, Keep it
                </button>
                <button id="confirmModalButton" class="px-4 py-2 rounded-lg bg-primary text-gray-900 hover:bg-primary/80 transition font-semibold">
                    Yes, Proceed
                </button>
            </div>
        </div>
    </div>
</div>


<!-- Settings Modal (Loaded via PHP) -->
<?php 
// Assumes settings.php is in the same directory or the calling context handles the path
// Adjust path to be relative to `admin/` folder
$settings_path = __DIR__ . '/../settings.php';
if (file_exists($settings_path)) {
    // Note: The include path needs to be adjusted based on the actual file structure.
    // If 'bookings.php' is in '/admin/' and 'settings.php' is also in '/admin/', the path is correct.
    include $settings_path;
} else {
    echo "<!-- Settings Modal not found at expected path: " . $settings_path . " -->";
}
?>

<!-- Notification container (assumed to contain necessary JS for showNotification) -->
<script src="../../assets/js/notification.js"></script>
</body>
</html>