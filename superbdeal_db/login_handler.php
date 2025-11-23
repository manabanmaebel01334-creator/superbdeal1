<?php
// This is the functional PHP login handler.
// It connects to the database and verifies user credentials.
// Place this in the same directory as login.php

session_start();
require_once 'config.php'; // Assumes config.php is in the same directory

// Clear any old errors
unset($_SESSION['error']);

// 1. Basic Validation
if (empty($_POST['username']) || empty($_POST['password'])) {
    $_SESSION['error'] = 'All fields are required.';
    header('Location: index.php');
    exit;
}

$username = $_POST['username'];
$password = $_POST['password'];

try {
    // 2. Find the user by username OR email
    // --- START OF FIX (HY093 Error) ---
    // Use two different parameter names (:user and :email)
    $stmt = $pdo->prepare("SELECT * FROM users WHERE (username = :user OR email = :email)");
    // Pass both parameters in the execute array
    $stmt->execute(['user' => $username, 'email' => $username]);
    // --- END OF FIX ---
    
    $user = $stmt->fetch();

    // 3. Verify User and Password
    // --- START OF FIX (Password Check) ---
    // Use password_verify() to check against the database hash
    if ($user && password_verify($password, $user['password'])) {
    // --- END OF FIX ---

        // 4. DYNAMIC ROLE CHECK: Check the role from the database
        $role_from_db = $user['role'];

        // Ensure only allowed roles can access the portal
        if (!in_array($role_from_db, ['staff', 'manager', 'admin'])) {
            $_SESSION['error'] = "Access denied. This portal is for staff only.";
            header('Location: index.php');
            exit;
        }

        // --- LOGIN SUCCESSFUL ---
        
        // Regenerate session ID for security
        session_regenerate_id(true);
        
        // Store user info in session
        $_SESSION['user_id'] = $user['id'];
        $_SESSION['username'] = $user['username'];
        $_SESSION['role'] = $role_from_db; // Use the role from the database
        
        // Redirect based on the role
        // This assumes your dashboards are in subfolders
        switch ($role_from_db) {
            case 'admin':
                header('Location: pages/admin-pages/dashboard.php'); // Example path
                break;
            case 'manager':
                header('Location: pages/manager-pages/dashboard.php'); // Example path
                break;
            case 'staff':
                header('Location: pages/staff-pages/dashboard.php'); // Example path
                break;
            default:
                // This case is technically handled by the check above
                $_SESSION['error'] = "Invalid access role.";
                header('Location: index.php');
                break;
        }
        exit;

    } else {
        // --- LOGIN FAILED ---
        $_SESSION['error'] = 'Invalid username or password.';
        header('Location: index.php');
        exit;
    }

} catch (PDOException $e) {
    // Handle database connection errors
    
    // --- START OF FIX ---
    // Show the actual database error message to help debug.
    // WARNING: Do not use this in a live production environment
    // as it can leak sensitive information.
    $_SESSION['error'] = 'Database Error: ' . $e->getMessage();
    // --- END OF FIX ---
    
    // Original generic error:
    // $_SESSION['error'] = 'Database connection error. Please try again later.';
    
    // Log the detailed error for the admin, don't show the user
    // error_log($e->getMessage());
    header('Location: index.php');
    exit;
}
?>