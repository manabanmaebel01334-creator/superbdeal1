<?php
// staff_utils.php
//
// This file contains reusable utility functions and the global backend logic
// for staff notifications. It is designed to be included in any staff dashboard file.
//
// NOTE: This file assumes 'config.php' has been loaded and $pdo is available,
// and session_start() has been called prior to inclusion.

// ====================================================================
// SHARED HELPER FUNCTIONS (Wrapped in function_exists for reusability)
// ====================================================================

// Helper function for secure JSON output
if (!function_exists('json_response')) {
    function json_response($data) {
        header('Content-Type: application/json');
        echo json_encode($data);
        exit;
    }
}

// Get logged-in user (from session)
if (!function_exists('get_logged_in_user')) {
    function get_logged_in_user($pdo) {
        if (!isset($_SESSION['user_id'])) return null;
        $stmt = $pdo->prepare("SELECT id, fullname, username, email, role, preferences FROM users WHERE id = ?");
        $stmt->execute([$_SESSION['user_id']]);
        $user = $stmt->fetch();
        if ($user && isset($user['preferences'])) {
            $prefs = json_decode($user['preferences'], true);
            $user['preferences'] = $prefs ?? [];
        }
        return $user;
    }
}

// ====================================================================
// NOTIFICATION LOGIC
// ====================================================================

// Fetches relevant staff notifications based on the user's defined criteria.
if (!function_exists('get_staff_notifications')) {
    function get_staff_notifications($pdo, $user_id, $role, $limit = 10) {
        // Crude tracking for read status, prioritized by ID + Source
        if (!isset($_SESSION['read_notifications'])) {
            $_SESSION['read_notifications'] = [];
        }

        $results = [];
        $unread_count = 0;
        
        // --- 1. New Order Assignments (High Priority) ---
        // Condition: assigned_staff_id = [Staff's ID] and status IN ('pending', 'paid', 'confirmed', 'assigned')
        $sql_new_orders = "
            SELECT o.id, o.appointment_date, o.status, u.fullname AS client,
                   COALESCE(s.title, t.title) AS service_title, o.created_at
            FROM orders o
            LEFT JOIN users u ON u.id = o.user_id
            LEFT JOIN services s ON s.id = o.item_id AND o.is_tyre = 0
            LEFT JOIN tyres t ON t.id = o.item_id AND o.is_tyre = 1
            WHERE o.assigned_staff_id = :user_id 
              AND o.status IN ('pending', 'paid', 'confirmed', 'assigned')
            ORDER BY o.created_at DESC
            LIMIT :limit
        ";
        $stmt_new_orders = $pdo->prepare($sql_new_orders);
        $stmt_new_orders->bindValue(':user_id', $user_id, PDO::PARAM_INT);
        $stmt_new_orders->bindValue(':limit', $limit, PDO::PARAM_INT);
        $stmt_new_orders->execute();

        while ($order = $stmt_new_orders->fetch(PDO::FETCH_ASSOC)) {
            $notif_id = 'assignment_' . $order['id'];
            $is_read = in_array($notif_id, $_SESSION['read_notifications']);

            $results[] = [
                'id' => $order['id'],
                'source' => 'assignment',
                'is_read' => $is_read,
                'timestamp' => $order['created_at'],
                'title' => 'New Job Assigned',
                'text' => "You have been assigned to service **{$order['service_title']}** for client **{$order['client']}**. Status: {$order['status']}.",
                'type' => 'new_assignment',
                'icon' => 'build',
                'link' => 'bookings.php', // Link to the bookings page to view details
            ];
            if (!$is_read) $unread_count++;
        }
        
        // --- 2. Upcoming Appointments/Services (Priority) ---
        // Condition: assigned_staff_id = [Staff's ID] and appointment_date >= TODAY
        $today = date('Y-m-d 00:00:00');
        $tomorrow_end = date('Y-m-d 23:59:59', strtotime('+1 day'));
        
        $sql_upcoming = "
            SELECT o.id, o.appointment_date, u.fullname AS client,
                   COALESCE(s.title, t.title) AS service_title
            FROM orders o
            LEFT JOIN users u ON u.id = o.user_id
            LEFT JOIN services s ON s.id = o.item_id AND o.is_tyre = 0
            LEFT JOIN tyres t ON t.id = o.item_id AND o.is_tyre = 1
            WHERE o.assigned_staff_id = :user_id_2
              AND o.appointment_date IS NOT NULL
              AND o.appointment_date >= :today
              AND o.appointment_date <= :tomorrow_end
              AND o.status NOT IN ('completed', 'canceled')
            ORDER BY o.appointment_date ASC
        ";
        $stmt_upcoming = $pdo->prepare($sql_upcoming);
        $stmt_upcoming->bindValue(':user_id_2', $user_id, PDO::PARAM_INT);
        $stmt_upcoming->bindValue(':today', $today, PDO::PARAM_STR);
        $stmt_upcoming->bindValue(':tomorrow_end', $tomorrow_end, PDO::PARAM_STR);
        $stmt_upcoming->execute();

        while ($order = $stmt_upcoming->fetch(PDO::FETCH_ASSOC)) {
            $appointment_dt = new DateTime($order['appointment_date']);
            $time_only = $appointment_dt->format('g:i A');
            $date_diff = (new DateTime())->diff($appointment_dt);
            
            $day_desc = $date_diff->days == 0 ? 'Today' : 'Tomorrow';
            
            $notif_id = 'upcoming_' . $order['id'];
            $is_read = in_array($notif_id, $_SESSION['read_notifications']);

            $results[] = [
                'id' => $order['id'],
                'source' => 'upcoming',
                'is_read' => $is_read,
                'timestamp' => $order['appointment_date'], 
                'title' => "Upcoming: {$day_desc} at {$time_only}",
                'text' => "Appointment for **{$order['service_title']}** with client **{$order['client']}**.",
                'type' => 'upcoming_job',
                'icon' => 'schedule',
                'link' => 'bookings.php',
            ];
            if (!$is_read) $unread_count++;
        }

        // --- 3. Work Log/Audit Trail Review (Generic Audit Logging) ---
        $auditStmt = $pdo->prepare("
            SELECT id, action, timestamp, 'audit' as source
            FROM audit_trail
            WHERE user_id = :user_id_3 
              AND (action LIKE 'Completed order ID:%' OR action LIKE 'Updated order ID:%')
            ORDER BY timestamp DESC
            LIMIT 5
        ");
        $auditStmt->bindValue(':user_id_3', $user_id, PDO::PARAM_INT);
        $auditStmt->execute();
        
        while ($audit = $auditStmt->fetch(PDO::FETCH_ASSOC)) {
            $notif_id = $audit['source'] . '_' . $audit['id'];
            $is_read = in_array($notif_id, $_SESSION['read_notifications']);

            preg_match('/(order ID: )(\d+)/', $audit['action'], $matches);
            $order_id = $matches[2] ?? null;
            $link = $order_id ? "bookings.php?id={$order_id}" : '#';
            
            $action_type = str_contains($audit['action'], 'Completed') ? 'Action Complete' : 'Action Update';
            
            $results[] = [
                'id' => $audit['id'],
                'source' => 'audit',
                'is_read' => $is_read,
                'timestamp' => $audit['timestamp'],
                'title' => $action_type,
                'text' => "You: **{$audit['action']}**",
                'type' => 'self_audit',
                'icon' => 'check_circle',
                'link' => $link, 
            ];
            if (!$is_read) $unread_count++;
        }

        // Sort all notifications by timestamp (newest first)
        usort($results, function($a, $b) {
            return strtotime($b['timestamp']) - strtotime($a['timestamp']);
        });
        
        // Truncate to the limit after combining and sorting
        $results = array_slice($results, 0, $limit);

        return ['notifications' => $results, 'unread_count' => $unread_count];
    }
}

// Function to mark a single notification as read using session
if (!function_exists('mark_notification_read')) {
    function mark_notification_read($notification_id) {
        if (!isset($_SESSION['read_notifications'])) {
            $_SESSION['read_notifications'] = [];
        }
        if (!in_array($notification_id, $_SESSION['read_notifications'])) {
            $_SESSION['read_notifications'][] = $notification_id;
            return true;
        }
        return false;
    }
}

// Function to mark all currently fetched notifications as read
if (!function_exists('mark_all_notifications_read')) {
    function mark_all_notifications_read($pdo, $user_id, $role) {
        // Fetch a larger set to cover most relevant unread items.
        $data = get_staff_notifications($pdo, $user_id, $role, 50); 
        $newly_read_count = 0;

        foreach ($data['notifications'] as $notif) {
            $notif_id = $notif['source'] . '_' . $notif['id'];
            if (mark_notification_read($notif_id)) {
                $newly_read_count++;
            }
        }
        return $newly_read_count;
    }
}


// ====================================================================
// GLOBAL AJAX NOTIFICATION ROUTER
// ====================================================================

// Checks if the current request is for a notification action and handles it.
if (!function_exists('handle_notification_actions')) {
    function handle_notification_actions($pdo) {
        if (!isset($_GET['action'])) {
            return false; // No action parameter
        }

        $action = $_GET['action'];

        // NOTIFICATIONS FETCH
        if ($action === 'notifications') {
            $user = get_logged_in_user($pdo);
            if (!$user) {
                http_response_code(401);
                json_response(['error' => 'Not authenticated']);
            }
            // Use a higher limit for the combined list
            $data = get_staff_notifications($pdo, $user['id'], $user['role'], 20); 
            json_response($data);
        }

        // MARK NOTIFICATION READ (using POST to mark state change)
        if ($action === 'mark_read' && $_SERVER['REQUEST_METHOD'] === 'POST') {
            if (!isset($_SESSION['user_id'])) {
                http_response_code(401);
                json_response(['error' => 'Not authenticated']);
            }

            $input = json_decode(file_get_contents('php://input'), true);
            $notification_id = $input['notification_id'] ?? null;

            if ($notification_id && mark_notification_read($notification_id)) {
                json_response(['success' => true]);
            } else {
                json_response(['success' => false, 'message' => 'Notification not found or already read']);
            }
        }
        
        // MARK ALL AS READ (New Action)
        if ($action === 'mark_all_read' && $_SERVER['REQUEST_METHOD'] === 'POST') {
            $user = get_logged_in_user($pdo);
            if (!$user) {
                http_response_code(401);
                json_response(['error' => 'Not authenticated']);
            }
            
            $count = mark_all_notifications_read($pdo, $user['id'], $user['role']);
            json_response(['success' => true, 'count' => $count]);
        }
        
        return false; // Action was not a notification action
    }
}

?>