<?php
// Define constants needed across all pages (e.g., for user images)
const UPLOAD_WEB_PATH = '/uploads/profiles/'; 

/**
 * Fetches logged-in user details for the header/sidebar.
 */
function get_logged_in_user_details($user_id) {
    // NOTE: Assumes Database::fetchOne is available via config.php or another global include.
    $sql = "SELECT fullname, username, email, role, profile_picture FROM users WHERE id = :id";
    $user = Database::fetchOne($sql, ['id' => $user_id]);
    
    if ($user) {
        $user['profile_pic_url'] = !empty($user['profile_picture']) 
            ? UPLOAD_WEB_PATH . $user['profile_picture'] 
            : 'https://via.placeholder.com/40/FF4444/FFFFFF?Text=M';
    }
    return $user;
}

/**
 * Helper function to determine inventory stock status for display (from inventoryControl.php).
 */
function get_stock_status($stock) {
    if ($stock <= 0) return ['Out of Stock', 'text-red-800 bg-red-200'];
    if ($stock <= 10) return ['Low Stock', 'text-yellow-800 bg-yellow-200'];
    return ['In Stock', 'text-green-800 bg-green-200'];
}

/**
 * Handles the logic for updating system settings (from settings.php).
 */
function update_system_setting($key, $value) {
    // ... Database update logic for system_settings ...
}

// ... other shared data fetching functions (get_dashboard_kpis, get_all_staff, etc.) ...

?>