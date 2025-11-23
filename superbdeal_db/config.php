<?php
// config.php
//
// This file contains the database configuration and creates the
// PDO database connection object ($pdo).

// --- Database Credentials ---
// !! IMPORTANT !!
// Update these values to match your local or production database environment.
define('DB_HOST', 'localhost');      // Database host (e.g., 'localhost' or '127.0.0.1')
define('DB_NAME', 'superbdeal_db1'); // Database name (from your sql file)
define('DB_USER', 'root');          // Database username
define('DB_PASS', '');              // Database password
define('DB_CHARSET', 'utf8mb4');    // Database charset

// --- Data Source Name (DSN) ---
// This string tells PDO which driver to use and how to connect.
$dsn = "mysql:host=" . DB_HOST . ";dbname=" . DB_NAME . ";charset=" . DB_CHARSET;

// --- PDO Connection Options ---
// Set some attributes for the PDO connection.
$options = [
    PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION, // Throw exceptions on errors
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,       // Fetch results as associative arrays
    PDO::ATTR_EMULATE_PREPARES   => false,                  // Use real prepared statements
];

// --- Create the PDO Connection ---
try {
    // Create the PDO instance
    $pdo = new PDO($dsn, DB_USER, DB_PASS, $options);
} catch (\PDOException $e) {
    // Handle connection error
    // In a real application, you might log this error instead of displaying it.
    throw new \PDOException($e->getMessage(), (int)$e->getCode());
}

// You can now include this 'config.php' file in your other PHP scripts
// and use the $pdo object to interact with the database.

// Example:
// require_once 'config.php';
// $stmt = $pdo->query('SELECT * FROM users');
// $users = $stmt->fetchAll();
// print_r($users);

?>