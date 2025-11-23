<?php
// Start the session at the very beginning
session_start();

// Redirect logged-in users away from registration
if (isset($_SESSION['role'])) {
    // Assuming staff/manager/admin go to dashboard.php, 
    // and regular users might go to a different customer-specific page.
    // Since this is for customer registration, we redirect staff/admin.
    if (in_array($_SESSION['role'], ['staff', 'manager', 'admin'])) {
        header('Location: dashboard.php'); 
        exit;
    }
    // If it's a 'customer', they might be redirected to their main site page.
    // For simplicity, we just redirect staff/admin.
}

// Get retained form data for repopulating fields
$form_data = $_SESSION['form_data'] ?? [];
$selected_role = $form_data['role'] ?? 'customer';
unset($_SESSION['form_data']); // Clear the data after use
?>
<!DOCTYPE html>
<html lang="en" class="dark">
<head>
<meta charset="utf-8"/>
<meta content="width=device-width, initial-scale=1.0" name="viewport"/>
<title>User Registration</title>
<link href="https://fonts.googleapis.com/css2?family=Orbitron:wght@400;500;700&display=swap" rel="stylesheet"/>
<link href="https://fonts.googleapis.com/icon?family=Material+Icons" rel="stylesheet"/>
<script src="https://cdn.tailwindcss.com?plugins=forms,typography"></script>
<script>
    // Re-use the existing Tailwind config for consistent styling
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
        
        <div class="card w-full max-w-lg p-8">
            <h1 class="text-3xl font-display text-primary text-center mb-6">
                User Registration
            </h1>
            
            <div class="bg-yellow-900/50 border border-yellow-700 text-yellow-300 p-3 rounded-lg text-center mb-6 text-sm font-bold">
                ⚠️ SECURITY WARNING: This form allows role selection and should NOT be public.
                Only use it for testing, or ensure it is locked behind an Admin login.
            </div>

            <?php
            // Display errors stored in the session
            if (isset($_SESSION['error']) && !empty($_SESSION['error'])) {
                echo '<div class="bg-red-900/50 border border-red-700 text-red-300 p-3 rounded-lg text-center mb-6 text-sm">';
                echo htmlspecialchars($_SESSION['error']);
                echo '</div>';
                
                // Clear the error message after displaying it
                unset($_SESSION['error']);
            }
            ?>

            <form action="register_handler.php" method="POST" class="space-y-6">
                
                <div>
                    <label for="fullname" class="block text-sm font-medium text-secondary mb-2">Full Name</label>
                    <input type="text" id="fullname" name="fullname" required
                           class="form-input w-full px-4 py-3" 
                           placeholder="e.g., Jane Doe" 
                           value="<?php echo htmlspecialchars($form_data['fullname'] ?? ''); ?>">
                </div>
                
                <div>
                    <label for="username" class="block text-sm font-medium text-secondary mb-2">Username</label>
                    <input type="text" id="username" name="username" required
                           class="form-input w-full px-4 py-3" 
                           placeholder="e.g., janedoe1"
                           value="<?php echo htmlspecialchars($form_data['username'] ?? ''); ?>">
                </div>

                <div>
                    <label for="email" class="block text-sm font-medium text-secondary mb-2">Email Address</label>
                    <input type="email" id="email" name="email" required
                           class="form-input w-full px-4 py-3" 
                           placeholder="e.g., jane@example.com"
                           value="<?php echo htmlspecialchars($form_data['email'] ?? ''); ?>">
                </div>
                
                <div>
                    <label for="role" class="block text-sm font-medium text-secondary mb-2">Account Role</label>
                    <select id="role" name="role" required
                            class="form-input w-full px-4 py-3 appearance-none">
                        <option value="customer" <?php echo ($selected_role === 'customer' ? 'selected' : ''); ?>>Customer</option>
                        <option value="staff" <?php echo ($selected_role === 'staff' ? 'selected' : ''); ?>>Staff</option>
                        <option value="manager" <?php echo ($selected_role === 'manager' ? 'selected' : ''); ?>>Manager</option>
                        <option value="admin" <?php echo ($selected_role === 'admin' ? 'selected' : ''); ?>>Admin</option>
                    </select>
                </div>

                <div>
                    <label for="password" class="block text-sm font-medium text-secondary mb-2">Password</label>
                    <input type="password" id="password" name="password" required
                           class="form-input w-full px-4 py-3" 
                           placeholder="Create a strong password">
                </div>
                
                <div>
                    <label for="password_confirm" class="block text-sm font-medium text-secondary mb-2">Confirm Password</label>
                    <input type="password" id="password_confirm" name="password_confirm" required
                           class="form-input w-full px-4 py-3" 
                           placeholder="Re-enter password">
                </div>

                <div>
                    <button type="submit" class="primary-button w-full">
                        <span class="material-icons mr-2 align-middle text-lg">person_add</span>
                        Create Account
                    </button>
                </div>
            </form>
            
            <div class="mt-8 text-center text-sm">
                <p class="text-secondary">
                    Already have an account? 
                    <a href="index.php" class="font-bold text-primary hover:underline">Log in here</a>
                </p>
            </div>
            </div>

    </div>

</body>
</html>