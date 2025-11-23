<?php
/**
 * ===================================================================
 * MANAGER NOTIFICATION BACKEND LOGIC
 * ===================================================================
 *
 * This file is included by dashboard.php or called directly via AJAX.
 * It fetches real-time, actionable notification data for the manager.
 */

// --- Robust Session Start ---
if (session_status() === PHP_SESSION_NONE && !headers_sent()) {
    session_start();
}

// Only run this backend logic if an 'action' is requested
if (!empty($_GET['action'])) {

    // Set header for JSON response (must be set before any output)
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

    try {
        // Attempt to load the configuration (assuming two levels up from /manager/)
        $config_path = __DIR__ . '/../../config.php';
        if (file_exists($config_path)) {
            require_once $config_path;
        } else {
            // Throw exception if config is missing
            throw new \Exception('Configuration file not found. Check server setup.');
        }

        // Ensure $pdo is available after config load
        if (!isset($pdo)) {
             throw new \Exception('Database connection (PDO) is not available. Check config.php.');
        }

        $action = $_GET['action'] ?? '';

        switch ($action) {
            
            /**
             * Fetches the manager-specific notifications
             */
            case 'get_notifications':
                $notifications = [];

                // Calculate the date 7 days ago (inclusive of the current day)
                $seven_days_ago = (new DateTime('-7 days'))->format('Y-m-d H:i:s');

                // 1. New Order Processing (status = 'pending' and draft = 0, created in the last 7 days)
                $stmt_pending = $pdo->prepare("
                    SELECT COUNT(*) FROM orders 
                    WHERE status = 'pending' 
                      AND draft = 0
                      AND created_at >= ?
                ");
                $stmt_pending->execute([$seven_days_ago]);
                $notifications['new_pending_orders'] = (int)$stmt_pending->fetchColumn();
                
                // 2. Customer Inquiries (Submitted in the last 7 days)
                $stmt_messages = $pdo->prepare("
                    SELECT COUNT(*) FROM contact_messages 
                    WHERE submitted_at >= ?
                    ORDER BY submitted_at DESC
                ");
                $stmt_messages->execute([$seven_days_ago]);
                $notifications['new_inquiries'] = (int)$stmt_messages->fetchColumn();
                
                // 3. Payment Follow-Up (payment_status IN ('partial_paid', 'failed'), updated/created in the last 7 days)
                $stmt_payments = $pdo->prepare("
                    SELECT COUNT(*) FROM orders 
                    WHERE payment_status IN ('partial_paid', 'failed')
                      AND created_at >= ?
                      AND draft = 0
                ");
                $stmt_payments->execute([$seven_days_ago]);
                $notifications['payment_followup'] = (int)$stmt_payments->fetchColumn();

                // 4. Inventory Alerts (stock < 5) - Persistent inventory issue, no time filter needed.
                $low_stock_threshold = 5;
                $stmt_low_stock = $pdo->prepare("
                    SELECT COUNT(*) FROM tyres WHERE stock < ?
                ");
                $stmt_low_stock->execute([$low_stock_threshold]);
                $notifications['low_stock_items'] = (int)$stmt_low_stock->fetchColumn();
                
                // 5. Sum up the total actionable items
                $notifications['total'] = 
                    $notifications['new_pending_orders'] + 
                    $notifications['new_inquiries'] +
                    $notifications['payment_followup'] +
                    $notifications['low_stock_items'];
                
                json_response($notifications);
                break;

            default:
                json_error('Unknown action for notification endpoint', 404);
                break;
        }

    } catch (\PDOException $e) {
        // Catch database errors
        json_error('Database error in notification logic: ' . $e->getMessage(), 500);
    } catch (\Exception $e) {
        // Catch general PHP/config/setup errors
        json_error('Server Setup Error: ' . $e->getMessage(), 500);
    }

    exit;
}

// If file is included but no action is specified, do nothing.
?>