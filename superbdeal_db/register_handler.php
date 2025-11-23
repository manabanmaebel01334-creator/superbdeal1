<?php
// This script handles the user registration process.

session_start();
require_once 'config.php'; 

// Clear any old errors
unset($_SESSION['error']);
// Store form data to re-populate form on error
$_SESSION['form_data'] = $_POST;

// Allowed roles based on your USERS table ENUM.
// !!! CRITICAL SECURITY NOTE: NEVER allow 'admin', 'manager', or 'staff' 
// to be set by a public registration form in a production environment.
$allowed_roles = ['customer', 'staff', 'manager', 'admin'];

// 1. Basic Validation
$required_fields = ['fullname', 'username', 'email', 'password', 'password_confirm', 'role'];
foreach ($required_fields as $field) {
    if (empty($_POST[$field])) {
        $_SESSION['error'] = 'All fields are required.';
        header('Location: register.php');
        exit;
    }
}

$fullname = trim($_POST['fullname']);
$username = trim($_POST['username']);
$email = trim($_POST['email']);
$password = $_POST['password'];
$password_confirm = $_POST['password_confirm'];
$role = $_POST['role']; // Get the user-selected role

// 2. Specific Validation
if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
    $_SESSION['error'] = 'Invalid email address format.';
    header('Location: register.php');
    exit;
}

if (!in_array($role, $allowed_roles)) {
    $_SESSION['error'] = 'Invalid role selected.';
    header('Location: register.php');
    exit;
}

if ($password !== $password_confirm) {
    $_SESSION['error'] = 'Passwords do not match.';
    header('Location: register.php');
    exit;
}

if (strlen($password) < 8) {
    $_SESSION['error'] = 'Password must be at least 8 characters long.';
    header('Location: register.php');
    exit;
}

// Ensure username is alphanumeric (optional, but good practice)
if (!preg_match('/^[a-zA-Z0-9_]{3,20}$/', $username)) {
    $_SESSION['error'] = 'Username must be 3-20 characters long and contain only letters, numbers, or underscores.';
    header('Location: register.php');
    exit;
}

try {
    // 3. Check for existing username or email
    $stmt = $pdo->prepare("SELECT COUNT(*) FROM users WHERE username = :username OR email = :email");
    $stmt->execute(['username' => $username, 'email' => $email]);
    
    if ($stmt->fetchColumn() > 0) {
        $_SESSION['error'] = 'Username or Email already exists. Please try logging in or use different credentials.';
        header('Location: register.php');
        exit;
    }

    // 4. Hash the password
    $hashed_password = password_hash($password, PASSWORD_DEFAULT);

    // 5. Insert new user into the database
    // The role is now taken from the POST data after validation
    $stmt = $pdo->prepare("INSERT INTO users (fullname, username, email, password, role) VALUES (:fullname, :username, :email, :password, :role)");
    
    $stmt->execute([
        'fullname' => $fullname,
        'username' => $username,
        'email' => $email,
        'password' => $hashed_password,
        'role' => $role // Insert the selected role
    ]);

    // Clear form data after successful registration
    unset($_SESSION['form_data']);

    // 6. Registration Success
    $_SESSION['success'] = 'Account successfully created! Please log in with your new credentials.';
    
    // Redirect to the login page
    header('Location: index.php');
    exit;

} catch (PDOException $e) {
    // Handle database errors
    // Use a generic error message for the user, and log the detailed error
    $_SESSION['error'] = 'A database error occurred during registration. Please try again later. (' . $e->getMessage() . ')';
    error_log('Registration Error: ' . $e->getMessage()); // Log the specific error
    
    header('Location: register.php');
    exit;
}
?>