<?php
// Start the session so we can destroy it
session_start();

// Unset all session variables
session_unset();

// Destroy the session
session_destroy();

// Redirect to the root index.php page
// Using an absolute path (starting with "/") is more robust.
header('Location: index.php');
exit;
?>