<?php
// Start the session
session_start();

// 1. Include the database configuration
require_once __DIR__ . '/../../config.php';

// 2. Fetch users from the database
$users = []; // Initialize an empty array
$error_message = ''; // To store any error messages

try {
    // === MODIFICATION START ===
    // Use a prepared statement to fetch only 'manager' and 'staff' accounts.
    // This is safer and adheres to the request to exclude 'customer' accounts.
    $stmt = $pdo->prepare('SELECT id, fullname, email, role FROM users WHERE role IN (?, ?)');
    
    // Bind the allowed roles
    $stmt->execute(['manager', 'staff']);
    
    // Fetch all users as an associative array
    $users = $stmt->fetchAll();
    // === MODIFICATION END ===
    
} catch (\PDOException $e) {
    // Handle database errors
    $error_message = "Error fetching users: " . $e->getMessage();
    // In a real app, you'd log this error instead of just displaying it
}

/**
 * Helper function to determine the CSS class for a user role.
 * @param string $role - The user's role (e.g., 'admin', 'manager', 'staff', 'customer')
 * @return string - The Tailwind CSS class string.
 */
function getRoleClass($role) {
    switch (strtolower($role)) {
        case 'admin':
            return 'bg-red-700/30 text-red-400'; // High-privilege
        case 'manager':
            return 'bg-danger/20 text-danger'; // As per original design
        case 'staff':
            return 'bg-success/20 text-success'; // As per original design
        case 'customer':
            return 'bg-blue-500/20 text-blue-400'; // Customer
        default:
            return 'bg-gray-500/20 text-gray-400'; // Unknown role
    }
}
?>
<!DOCTYPE html>
<html lang="en" class="dark">
<head>
<meta charset="utf-8"/>
<meta content="width=device-width, initial-scale=1.0" name="viewport"/>
<title>Admin - User Management</title>
<!-- Assuming global.css is in an assets folder relative to the domain root -->
<!-- If dashboard.php is in a subfolder, you might need to adjust this path -->
<link href="/assets/css/global.css" rel="stylesheet"/> 
<link href="https://fonts.googleapis.com/css2?family=Orbitron:wght@400;500;700&display=swap" rel="stylesheet"/>
<link href="https://fonts.googleapis.com/icon?family=Material+Icons" rel="stylesheet"/>
<script src="https://cdn.tailwindcss.com?plugins=forms,typography"></script>

<script>
    tailwind.config = {
        darkMode: "class",
        theme: {
            extend: {
                colors: {
                    'primary': '#00e5ff',
                    'success': '#10b981',
                    'danger': '#ef4444',
                    'warning': '#f59e0b',
                },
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
                        '&:hover': {
                            boxShadow: theme('boxShadow.glow-primary-hover'),
                        },
                    },
                    '.header-link': {
                        padding: '0.75rem 0.5rem',
                        color: theme('textColor.text-main'),
                        borderBottom: '2px solid transparent',
                        '&:hover': {
                            color: theme('textColor.primary'),
                            borderBottomColor: theme('borderColor.primary'),
                        },
                        '&.active': {
                            color: theme('textColor.primary'),
                            borderBottomColor: theme('borderColor.primary'),
                            fontWeight: theme('fontWeight.bold'),
                        },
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
                        '&:active': {
                            transform: 'translateY(0)',
                        }
                    },
                    '.table-header': {
                        padding: theme('spacing.4'),
                        fontWeight: theme('fontWeight.bold'),
                        textTransform: 'uppercase',
                        letterSpacing: theme('letterSpacing.wider'),
                        color: theme('textColor.primary'),
                        borderBottom: `2px solid ${theme('borderColor.border-color')}`,
                        fontSize: '0.75rem', /* text-xs */
                    }
                });
            }
        ],
    };
</script>
<style>
    /* Custom utility classes based on Tailwind config */
    .dark {
        --bg-main: #0a192f;
        --bg-card: #1a2a44;
        --border-color: rgba(0, 229, 255, 0.3);
        --text-main: #c9d1d9;
        --text-secondary: #8899a8;
        --primary: #00e5ff;
    }
</style>
</head>
<body class="bg-bg-main font-body text-text-main antialiased min-h-screen">

<header class="fixed top-0 left-0 right-0 h-16 bg-bg-card border-b border-border-color px-8 flex items-center justify-between z-40">
    
    <div class="flex items-center space-x-6 h-full">
        <div class="text-2xl font-display text-primary font-bold min-w-max">
            ADMIN PORTAL
        </div>
        
        <nav class="h-full flex items-center">
            <!-- Check if this path is correct for your file structure -->
            <a href="dashboard.php" class="flex items-center header-link active transition-colors text-lg font-bold">
                <span class="material-icons mr-2 text-xl">group</span>
                Users
            </a>
        </nav>
    </div>

    <div class="flex items-center space-x-4 ml-auto">
        <!-- REMOVED NOTIFICATION BUTTON HERE -->
        
        <div class="flex items-center space-x-2 p-2 rounded-full bg-bg-light/50 border border-border-color/50 cursor-pointer group">
            <img src="https://placehold.co/32x32/00e5ff/0a192f?text=M" onerror="this.onerror=null; this.src='https://placehold.co/32x32/00e5ff/0a192f?text=M';" alt="Manager Profile" class="w-8 h-8 rounded-full border-2 border-primary group-hover:border-danger transition duration-150">
            <!-- Logout Button with onclick handler -->
            <button class="text-secondary hover:text-danger transition duration-150" title="Logout" onclick="handleLogout()">
                <span class="material-icons text-lg">logout</span>
            </button>
        </div>
    </div>
</header>

<div class="pt-16 p-8 overflow-y-auto"> 
    <main>
        <!-- Updated heading to reflect filtered accounts -->
        <div class="flex justify-between items-center mb-6">
            <h2 class="text-2xl font-display text-text-main">Staff and Manager Accounts</h2>
            
            <button class="primary-button flex items-center" onclick="document.getElementById('add-user-modal').classList.remove('hidden')">
                <span class="material-icons mr-2">person_add</span>
                Add New Account
            </button>
        </div>

        <?php if (!empty($error_message)): ?>
            <!-- Display error message if database connection or query failed -->
            <div class="card p-4 mb-4 bg-danger/20 text-danger border-danger">
                <strong class="font-bold">Database Error:</strong>
                <span class="block"><?= htmlspecialchars($error_message) ?></span>
            </div>
        <?php endif; ?>

        <div class="card p-0 overflow-hidden">
            <table class="min-w-full divide-y divide-border-color/50">
                <thead>
                    <tr>
                        <th class="table-header text-left w-1/12">ID</th>
                        <th class="table-header text-left w-3/12">Name</th>
                        <th class="table-header text-left w-3/12">Email</th>
                        <th class="table-header text-left w-2/12">Role</th>
                        <th class="table-header text-center w-3/12">Actions</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-border-color/50">
                    <!-- 3. Loop over the $users array fetched from the database -->
                    <?php if (!empty($users)): ?>
                        <?php foreach ($users as $user): ?>
                            <tr class="hover:bg-bg-light/50 transition duration-150">
                                <!-- Use the real database ID -->
                                <td class="p-4 text-secondary font-mono text-xs"><?= htmlspecialchars($user['id']) ?></td>
                                <td class="p-4 text-text-main font-semibold"><?= htmlspecialchars($user['fullname']) ?></td>
                                <td class="p-4 text-primary font-bold"><?= htmlspecialchars($user['email']) ?></td>
                                <td class="p-4 text-secondary">
                                    <!-- Use the helper function to set the role color -->
                                    <span class="px-2 py-1 text-xs font-medium rounded-full 
                                        <?= getRoleClass($user['role']) ?>">
                                        <?= htmlspecialchars(ucfirst($user['role'])) // Capitalize the role ?>
                                    </span>
                                </td>
                                <td class="p-4 text-center space-x-2">
                                    <button class="text-secondary hover:text-primary transition-colors p-1" title="Edit Account"
                                        onclick="openEditModal(
                                            '<?= htmlspecialchars($user['id']) ?>',
                                            '<?= htmlspecialchars($user['fullname']) ?>',
                                            '<?= htmlspecialchars($user['email']) ?>',
                                            '<?= htmlspecialchars($user['role']) ?>'
                                        )">
                                        <span class="material-icons text-base">edit</span>
                                    </button>
                                    <button class="text-secondary hover:text-danger transition-colors p-1" title="Delete Account" onclick="confirmDelete('<?= htmlspecialchars($user['id']) ?>', '<?= htmlspecialchars($user['fullname']) ?>')">
                                        <span class="material-icons text-base">delete</span>
                                    </button>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <tr>
                            <!-- Show if $users array is empty (and no error) -->
                            <td colspan="5" class="p-4 text-center text-secondary">
                                <?php if (empty($error_message)) echo 'No staff or manager accounts found.'; ?>
                            </td>
                        </tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
        
        <!-- Add User Modal -->
        <div id="add-user-modal" class="hidden fixed inset-0 bg-black/90 z-50 flex justify-center items-center backdrop-blur-sm">
            <div class="card w-full max-w-lg p-6">
                <h3 class="text-2xl font-display mb-4 text-primary border-b border-border-color/50 pb-2">Add New Account</h3>
                <!-- Make sure this form points to the correct handler script -->
                <form action="handle_add_user.php" method="POST" class="space-y-4">
                    <div>
                        <label for="name" class="block text-sm font-medium text-secondary mb-1">Full Name</label>
                        <input type="text" id="name" name="name" required class="w-full p-3 rounded-md bg-bg-main border border-border-color focus:border-primary focus:ring-1 focus:ring-primary text-text-main placeholder-secondary/50">
                    </div>
                    <div>
                        <label for="email" class="block text-sm font-medium text-secondary mb-1">Email</label>
                        <input type="email" id="email" name="email" required class="w-full p-3 rounded-md bg-bg-main border border-border-color focus:border-primary focus:ring-1 focus:ring-primary text-text-main placeholder-secondary/50">
                    </div>
                    <div>
                        <label for="username" class="block text-sm font-medium text-secondary mb-1">Username</label>
                        <input type="text" id="username" name="username" required class="w-full p-3 rounded-md bg-bg-main border border-border-color focus:border-primary focus:ring-1 focus:ring-primary text-text-main placeholder-secondary/50">
                    </div>
                    <div>
                        <label for="password" class="block text-sm font-medium text-secondary mb-1">Password</label>
                        <input type="password" id="password" name="password" required class="w-full p-3 rounded-md bg-bg-main border border-border-color focus:border-primary focus:ring-1 focus:ring-primary text-text-main placeholder-secondary/50">
                    </div>
                    <div>
                        <label for="role" class="block text-sm font-medium text-secondary mb-1">Role</label>
                        <select id="role" name="role" required class="w-full p-3 rounded-md bg-bg-main border border-border-color focus:border-primary focus:ring-1 focus:ring-primary text-text-main">
                            <!-- Added all roles from your database schema -->
                            <option value="staff">Staff</option>
                            <option value="manager">Manager</option>
                            <option value="admin">Admin</option>
                            <option value="customer">Customer</option>
                        </select>
                    </div>
                    <div class="flex justify-end space-x-4 pt-4">
                        <button type="button" class="text-secondary hover:text-text-main transition-colors p-2 font-bold" onclick="document.getElementById('add-user-modal').classList.add('hidden')">Cancel</button>
                        <button type="submit" class="primary-button flex items-center">
                            <span class="material-icons mr-2">save</span>
                            Create Account
                        </button>
                    </div>
                </form>
            </div>
        </div>

        <!-- Edit User Modal -->
        <div id="edit-user-modal" class="hidden fixed inset-0 bg-black/90 z-50 flex justify-center items-center backdrop-blur-sm">
            <div class="card w-full max-w-lg p-6">
                <h3 class="text-2xl font-display mb-4 text-primary border-b border-border-color/50 pb-2">Edit Account: <span id="edit-user-title-name" class="text-text-main"></span></h3>
                <!-- Make sure this form points to the correct handler script -->
                <form action="handle_edit_user.php" method="POST" class="space-y-4">
                    <input type="hidden" id="edit-id" name="id"> 

                    <div>
                        <label for="edit-name" class="block text-sm font-medium text-secondary mb-1">Full Name</label>
                        <input type="text" id="edit-name" name="name" required class="w-full p-3 rounded-md bg-bg-main border border-border-color focus:border-primary focus:ring-1 focus:ring-primary text-text-main placeholder-secondary/50">
                    </div>
                    <div>
                        <label for="edit-email" class="block text-sm font-medium text-secondary mb-1">Email</label>
                        <input type="email" id="edit-email" name="email" required class="w-full p-3 rounded-md bg-bg-main border border-border-color focus:border-primary focus:ring-1 focus:ring-primary text-text-main placeholder-secondary/50">
                    </div>
                    <div>
                        <label for="edit-role" class="block text-sm font-medium text-secondary mb-1">Role</label>
                        <select id="edit-role" name="role" required class="w-full p-3 rounded-md bg-bg-main border border-border-color focus:border-primary focus:ring-1 focus:ring-primary text-text-main">
                            <!-- Added all roles from your database schema -->
                            <option value="staff">Staff</option>
                            <option value="manager">Manager</option>
                            <option value="admin">Admin</option>
                            <option value="customer">Customer</option>
                        </select>
                    </div>
                    <div class="flex justify-end space-x-4 pt-4">
                        <button type="button" class="text-secondary hover:text-text-main transition-colors p-2 font-bold" onclick="document.getElementById('edit-user-modal').classList.add('hidden')">Cancel</button>
                        <button type="submit" class="primary-button flex items-center">
                            <span class="material-icons mr-2">save</span>
                            Save Changes
                        </button>
                    </div>
                </form>
            </div>
        </div>

    </main>
</div>

<script>
    /**
     * Handles the user logout process.
     * In a real PHP application, this would redirect to a server-side script
     * that destroys the session and redirects to the login page.
     */
    function handleLogout() {
        console.log('[LOGOUT] User initiated logout.');
        
        // IMPORTANT: Assuming you have a server-side script named 'logout.php'
        // that handles session destruction and redirection to the login page.
        // You may need to adjust the path if your structure is different.
        // For demonstration, we'll assume it's in the root or accessible path.
        window.location.href = '../../logout.php'; 
    }

    /**
     * Shows a confirmation box for user deletion.
     * @param {string} userId - The unique ID of the user.
     * @param {string} userName - The name of the user.
     */
    function confirmDelete(userId, userName) {
        // IMPORTANT: Using confirm() is simple but blocks the UI.
        // A custom modal would be better, but this works for now.
        if (confirm(`Are you sure you want to delete the account for ${userName} (ID: ${userId})? This action cannot be undone.`)) {
            // This is where you would redirect or send an AJAX request to your delete script
            // For example:
            // window.location.href = `handle_delete_user.php?id=${userId}`;
            
            console.log(`[DELETE] Request sent for user: ${userName} (ID: ${userId})`);
            // alert(`Simulating successful deletion of user: ${userName}. (Backend logic required)`);
            
            // For simulation, we can just reload the page after a "fake" delete
            // In a real app, the delete script would handle the redirect.
        }
    }

    /**
     * Populates the Edit Modal with the selected user's data and shows it.
     * @param {string} id - The user's ID.
     * @param {string} name - The user's full name.
     * @param {string} email - The user's email address.
     * @param {string} role - The user's role.
     */
    function openEditModal(id, name, email, role) {
        // Set the hidden input fields and title
        document.getElementById('edit-id').value = id;
        document.getElementById('edit-name').value = name;
        document.getElementById('edit-email').value = email;
        document.getElementById('edit-role').value = role.toLowerCase(); // Ensure value matches <option>
        document.getElementById('edit-user-title-name').textContent = name;
        
        // Show the modal
        document.getElementById('edit-user-modal').classList.remove('hidden');
        console.log(`[EDIT] Opening modal for user: ${name} (ID: ${id})`);
    }
</script>
</body>
</html>