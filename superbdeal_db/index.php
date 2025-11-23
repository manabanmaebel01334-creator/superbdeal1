<?php
// Start the session at the very beginning
session_start();

// This page provides a unified login for Staff, Manager, and Admin roles.
// It uses the same visual theme (Tailwind config) as the main dashboard.php
// for a consistent user experience.

// If the user is already logged in, redirect them to their dashboard
if (isset($_SESSION['role']) && in_array($_SESSION['role'], ['staff', 'manager', 'admin'])) {
    // You might want to make this path more specific, e.g., /staff/dashboard.php
    header('Location: dashboard.php'); 
    exit;
}
?>
<!DOCTYPE html>
<html lang="en" class="dark">
<head>
<meta charset="utf-8"/>
<meta content="width=device-width, initial-scale=1.0" name="viewport"/>
<title>Dashboard Login</title>
<link href="https://fonts.googleapis.com/css2?family=Orbitron:wght@400;500;700&display=swap" rel="stylesheet"/>
<link href="https://fonts.googleapis.com/icon?family=Material+Icons" rel="stylesheet"/>
<script src="https://cdn.tailwindcss.com?plugins=forms,typography"></script>
<script>
    tailwind.config = {
        darkMode: "class",
        theme: {
            extend: {
                colors: { 'primary': '#00e5ff', },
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
                    'border-color': 'rgba(0, 229, 255, 0.3)',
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
                        // Note: Removed hover effect from login card as it's static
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
                        '&:active': { transform: 'translateY(0)', }
                    }
                });
            }
        ],
    };
</script>
<style>
    /* Custom styles for form inputs to match the theme */
    .form-input {
        background-color: var(--bg-light);
        border: 1px solid var(--border-color);
        color: var(--text-main);
        transition: all 0.3s ease;
        border-radius: 0.5rem; /* 8px */
    }
    .form-input:focus {
        outline: none;
        border-color: var(--primary);
        box-shadow: 0 0 0 3px rgba(0, 229, 255, 0.3);
    }
</style>
</head>
<body class="bg-bg-main font-body text-text-main antialiased">

    <div class="min-h-screen flex items-center justify-center p-4">
        
        <div class="card w-full max-w-md p-8">
            <h1 class="text-3xl font-display text-primary text-center mb-6">
                Portal Login
            </h1>

            <?php
            // Check for login errors stored in the session
            if (isset($_SESSION['error']) && !empty($_SESSION['error'])) {
                echo '<div class="bg-red-900/50 border border-red-700 text-red-300 p-3 rounded-lg text-center mb-6 text-sm">';
                echo htmlspecialchars($_SESSION['error']);
                echo '</div>';
                
                // Clear the error message after displaying it
                unset($_SESSION['error']);
            }
            // Check for success messages after registration
            if (isset($_SESSION['success']) && !empty($_SESSION['success'])) {
                echo '<div class="bg-green-900/50 border border-green-700 text-green-300 p-3 rounded-lg text-center mb-6 text-sm">';
                echo htmlspecialchars($_SESSION['success']);
                echo '</div>';
                
                // Clear the success message after displaying it
                unset($_SESSION['success']);
            }
            ?>

            <form action="login_handler.php" method="POST" class="space-y-6">
                
                <div>
                    <label for="username" class="block text-sm font-medium text-secondary mb-2">Username or Email</label>
                    <input type="text" id="username" name="username" required
                           class="form-input w-full px-4 py-3" 
                           placeholder="e.g., j.staff">
                </div>

                <div>
                    <label for="password" class="block text-sm font-medium text-secondary mb-2">Password</label>
                    <input type="password" id="password" name="password" required
                           class="form-input w-full px-4 py-3" 
                           placeholder="&bull;&bull;&bull;&bull;&bull;&bull;&bull;&bull;">
                    <a href="#" class="text-xs text-primary hover:underline text-right block mt-2">Forgot Password?</a>
                </div>

                <div>
                    <button type="submit" class="primary-button w-full">
                        <span class="material-icons mr-2 align-middle text-lg">login</span>
                        Secure Login
                    </button>
                </div>
            </form>
            
            <div class="mt-8 text-center text-sm">
                <p class="text-secondary">
                    Don't have an account? 
                    <a href="register.php" class="font-bold text-primary hover:underline">Register Now</a>
                </p>
            </div>
            </div>

    </div>

</body>
</html>