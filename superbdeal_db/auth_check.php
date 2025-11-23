<?php
session_start();

// This file should be included from a script 2 levels deep (e.g., pages/staff-pages/dashboard.php)
// Note: __DIR__ paths assume this file is in the same directory as the script including it (e.g., the root)
require_once __DIR__ . '/config.php'; 

/**
 * Checks if a user is logged in and has the expected role.
 * If not, it redirects to the login page with an error.
 *
 * @param string $expected_role The role required to view the page (e.g., 'staff', 'admin').
 * @return array The user's session data if authentication is successful.
 */
function require_auth(string $expected_role) {
    // This path is correct, pointing to your login form in the /includes/ folder
    $login_page = '/includes/header.php';

    // 1. Check if user is logged in at all
    // We check for $_SESSION['user'] as set by header.php's login logic
    if (!isset($_SESSION['user']) || !isset($_SESSION['user']['id'])) {
        $error = urlencode('Please log in');
        header("Location: {$login_page}?error={$error}");
        exit;
    }

    // 2. Check if user has the correct role
    $user_role = $_SESSION['user']['role'] ?? 'guest';
    
    if ($user_role !== $expected_role) {
        // If role is wrong, destroy session and redirect with an access denied error
        session_unset();
        session_destroy();
        $error = urlencode('Access Denied');
        header("Location: {$login_page}?error={$error}");
        exit;
    }
    
    // If all checks pass, return the user data array
    return $_SESSION['user'];
}
?>