<?php
/**
 * settings.php
 *
 * CONSOLIDATED FILE:
 * 1. Backend: Handles profile and password updates (formerly profile_backend.php).
 * 2. Frontend: Contains the Settings Modal HTML and specific JavaScript (formerly settings-modal.js).
 *
 * --- MODIFIED ---
 * - Now handles file uploads for profile pictures.
 * - Stores a relative file path in the database instead of a URL.
 * - Theme logic removed to force dark mode.
 */

// --- FIX: Robust Session Start ---
// 1. Check if a session is not already active.
// 2. Check if headers haven't been sent yet (prevents error when included in dashboard footer).
if (session_status() === PHP_SESSION_NONE && !headers_sent()) {
    session_start();
}

// --- CONFIGURATION --
// Adjust path as needed depending on where settings.php is located relative to config.php
require_once __DIR__ . '/../config.php'; 

// --- BACKEND LOGIC (API) ---
// Only runs if an 'action' parameter is present (GET or POST)
$action = $_GET['action'] ?? $_POST['action'] ?? '';

if (!empty($action)) {
    
    // 1. Authentication Check
    // Note: If headers were sent (e.g., included in dashboard), we rely on the parent session.
    // If called directly as API, session_start() above would have triggered.
    if (!isset($_SESSION['user_id'])) {
        http_response_code(401);
        echo json_encode(['error' => 'User not authenticated.']);
        exit;
    }

    $user_id = $_SESSION['user_id'];
    header('Content-Type: application/json');

    try {
        switch ($action) {
            
            // --- ACTION: GET PROFILE (For Dashboard Header & Modal) ---
            case 'get_profile':
                $stmt = $pdo->prepare("SELECT email, fullname, preferences FROM users WHERE id = ?");
                $stmt->execute([$user_id]);
                $user = $stmt->fetch(PDO::FETCH_ASSOC);
                
                if ($user) {
                    // Decode preferences JSON
                    $user['preferences'] = json_decode($user['preferences'], true);
                    
                    // --- THEME FIX: Force dark mode preference in the response ---
                    // This ensures the dashboard.js 'loadDashboardProfileData' function
                    // receives 'isDarkMode: true' and keeps the dark class on the <html> tag.
                    if (is_array($user['preferences'])) {
                        $user['preferences']['isDarkMode'] = true;
                    } else {
                        // If preferences were null or invalid, create a new array
                        $user['preferences'] = ['isDarkMode' => true];
                    }
                    // --- END THEME FIX ---

                    echo json_encode($user);
                } else {
                    http_response_code(404);
                    echo json_encode(['error' => 'User not found.']);
                }
                break;

            // --- ACTION: UPDATE PROFILE (From Modal) ---
            case 'update_profile':
                $fullname = $_POST['fullname'] ?? '';
                $email = $_POST['email'] ?? '';
                // --- THEME FIX: Force isDarkMode to true on save ---
                $isDarkMode = true; 
                // $profilePictureUrl = $_POST['profilePictureUrl'] ?? ''; // Removed, now handles file

                // Basic validation
                if (empty($fullname) || empty($email) || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
                    http_response_code(400);
                    echo json_encode(['error' => 'Invalid input. Fullname and valid email are required.']);
                    break;
                }

                // Check if email is already taken by ANOTHER user
                $stmt = $pdo->prepare("SELECT id FROM users WHERE email = ? AND id != ?");
                $stmt->execute([$email, $user_id]);
                if ($stmt->fetch()) {
                    http_response_code(409); // Conflict
                    echo json_encode(['error' => 'This email address is already in use by another account.']);
                    break;
                }

                // --- NEW: Handle File Upload ---
                
                // 1. Fetch current preferences
                $stmt_prefs = $pdo->prepare("SELECT preferences FROM users WHERE id = ?");
                $stmt_prefs->execute([$user_id]);
                $current_prefs_json = $stmt_prefs->fetchColumn();
                $preferences = json_decode($current_prefs_json, true) ?? [];

                // 2. Update non-file preferences
                $preferences['isDarkMode'] = $isDarkMode; // Forced true
                $new_profile_pic_path = $preferences['profilePictureUrl'] ?? ''; // Keep old path by default

                // 3. Check for new file upload
                if (isset($_FILES['profilePicture']) && $_FILES['profilePicture']['error'] === UPLOAD_ERR_OK) {
                    $file_tmp_name = $_FILES['profilePicture']['tmp_name'];
                    $file_name = $_FILES['profilePicture']['name'];
                    
                    // Sanitize and create unique filename
                    $file_ext = strtolower(pathinfo($file_name, PATHINFO_EXTENSION));
                    $unique_filename = uniqid('profile_', true) . '.' . $file_ext;
                    
                    // Define upload directory (e.g., /uploads/)
                    $upload_dir = __DIR__ . '/../uploads/';
                    $upload_path = $upload_dir . $unique_filename;

                    // Relative path to store in DB (e.g., uploads/profile_...)
                    $db_path = 'uploads/' . $unique_filename; 

                    // Check for valid image type (simple check)
                    $allowed_exts = ['jpg', 'jpeg', 'png', 'gif', 'webp'];
                    if (in_array($file_ext, $allowed_exts) && getimagesize($file_tmp_name)) {
                        // Move the file
                        if (move_uploaded_file($file_tmp_name, $upload_path)) {
                            // TODO: Delete old profile picture if it exists
                            // if (!empty($new_profile_pic_path) && file_exists(__DIR__ . '/../' . $new_profile_pic_path)) {
                            //     unlink(__DIR__ . '/../' . $new_profile_pic_path);
                            // }
                            $new_profile_pic_path = $db_path; // Update to new path
                        } else {
                            // Failed to move file
                            http_response_code(500);
                            echo json_encode(['error' => 'Failed to save uploaded file. Check directory permissions.']);
                            break;
                        }
                    } else {
                        // Invalid file type
                        http_response_code(400);
                        echo json_encode(['error' => 'Invalid file type. Please upload a valid image.']);
                        break;
                    }
                }
                // --- END: Handle File Upload ---

                // Consolidate preferences into JSON
                $preferences['profilePictureUrl'] = $new_profile_pic_path; // This is now a path
                $preferences_json = json_encode($preferences);

                $stmt = $pdo->prepare("UPDATE users SET fullname = ?, email = ?, preferences = ? WHERE id = ?");
                $success = $stmt->execute([$fullname, $email, $preferences_json, $user_id]);

                if ($success) {
                    echo json_encode([
                        'success' => true, 
                        'message' => 'Profile updated successfully.',
                        // Return updated data so frontend can sync
                        'updatedData' => [
                            'fullname' => $fullname,
                            'email' => $email,
                            'preferences' => $preferences
                        ]
                    ]);
                } else {
                    http_response_code(500);
                    echo json_encode(['error' => 'Failed to update profile.']);
                }
                break;

            // --- ACTION: CHANGE PASSWORD (From Modal) ---
            case 'change_password':
                $current_password = $_POST['current_password'] ?? '';
                $new_password = $_POST['new_password'] ?? '';
                $confirm_password = $_POST['confirm_password'] ?? '';

                // Basic Validation
                if (empty($current_password) || empty($new_password) || empty($confirm_password)) {
                    http_response_code(400);
                    echo json_encode(['error' => 'Please fill in all password fields.']);
                    break;
                }
                if ($new_password !== $confirm_password) {
                    http_response_code(400);
                    echo json_encode(['error' => 'New passwords do not match.']);
                    break;
                }
                if (strlen($new_password) < 8) {
                    http_response_code(400);
                    echo json_encode(['error' => 'New password must be at least 8 characters long.']);
                    break;
                }

                // Verify current password
                $stmt = $pdo->prepare("SELECT password_hash FROM users WHERE id = ?");
                $stmt->execute([$user_id]);
                $user = $stmt->fetch();

                if (!$user || !password_verify($current_password, $user['password_hash'])) {
                    http_response_code(403); // Forbidden
                    echo json_encode(['error' => 'Incorrect current password.']);
                    break;
                }

                // Hash and update new password
                $new_password_hash = password_hash($new_password, PASSWORD_DEFAULT);
                $stmt = $pdo->prepare("UPDATE users SET password_hash = ? WHERE id = ?");
                $success = $stmt->execute([$new_password_hash, $user_id]);

                if ($success) {
                    echo json_encode(['success' => true, 'message' => 'Password changed successfully.']);
                } else {
                    http_response_code(500);
                    echo json_encode(['error' => 'Failed to change password.']);
                }
                break;
            
            // --- Default Case ---
            default:
                http_response_code(400);
                echo json_encode(['error' => 'Invalid action.']);
                break;
        }
    } catch (PDOException $e) {
        http_response_code(500);
        // Log error internally: error_log($e->getMessage());
        echo json_encode(['error' => 'A database error occurred.']);
    }
    
    // IMPORTANT: Stop script execution after handling API request
    // This prevents the HTML modal from being appended to the JSON response.
    exit;
}

// --- FRONTEND LOGIC (HTML MODAL) ---
// This HTML will only be rendered if the script is *included* in another file (like dashboard.php)
// and no 'action' was specified.
?>

<!-- 
==================================================================
SETTINGS MODAL HTML
==================================================================
-->
<!-- MODAL BACKDROP: Uses theme variables from dashboard.php -->
<div id="settingsModal" class="fixed inset-0 z-50 flex items-center justify-center bg-bg-main/80 backdrop-blur-sm p-4 opacity-0 pointer-events-none transition-opacity duration-300" onclick="closeSettingsModal(event, true)">
    
    <!-- 
    ==================================================================
    MODAL CARD (RE-THEMED)
    ==================================================================
    -->
    <!-- FIX: Replaced bg-white/dark:bg-bg-card with just bg-bg-card -->
    <div class="relative w-full max-w-2xl bg-bg-card rounded-lg shadow-lg border border-border-color/30" onclick="event.stopPropagation()">
        <!-- Glow effect using theme primary color -->
        <div class="absolute inset-0 rounded-lg shadow-glow-primary opacity-60 pointer-events-none"></div>
        
        <!-- UPDATED: Added max-h, overflow-y-auto, and hide-scrollbar -->
        <div class="relative z-10 p-6 sm:p-8 max-h-[85vh] overflow-y-auto hide-scrollbar">
            <div class="flex justify-between items-center mb-6">
                <!-- FIX: Replaced light/dark text colors with just text-text-main -->
                <h1 class="text-2xl font-bold text-text-main">Profile &amp; Settings</h1>
                <!-- UPDATED: Applied theme's icon button style -->
                <button class="p-2 rounded-full bg-bg-light hover:bg-bg-light/75 text-text-main hover:text-primary transition duration-150" onclick="closeSettingsModal()">
                    <span class="material-icons-outlined">close</span>
                </button>
            </div>
            
            <div class="flex flex-col items-center mb-6">
                <div class="relative mb-3">
                    <!-- Avatar preview image -->
                    <img id="modal-avatar-preview" src="https://placehold.co/128x128/0a192f/00e5ff?text=S" alt="Profile" class="w-28 h-28 rounded-full border-2 border-primary object-cover">
                    
                    <!-- FIX: Removed light/dark ring offsets, using bg-card offset -->
                    <div class="absolute inset-0 rounded-full ring-2 ring-primary ring-offset-2 ring-offset-bg-card opacity-70"></div>
                </div>
                <!-- FIX: Simplified text colors -->
                <p class="text-sm text-secondary">Upload a new profile picture. Square images work best.</p>
            </div>
            <div class="space-y-8">
                
                <!-- Profile Information -->
                <div>
                    <h2 class="text-lg font-semibold text-primary mb-4">Profile Information</h2>
                    <!-- Profile form -->
                    <form id="modal-profile-form" onsubmit="handleModalProfileUpdate(event)" enctype="multipart/form-data">
                        <div class="space-y-4">
                            <div>
                                <!-- FIX: Simplified text colors -->
                                <label class="block text-sm font-medium text-secondary mb-1" for="modal-fullname">Full Name</label>
                                <!-- FIX: Simplified input styles (bg-bg-main, border-border-color, text-text-main) -->
                                <input class="w-full bg-bg-main border-border-color text-text-main rounded-md focus:ring-primary focus:border-primary placeholder-secondary" id="modal-fullname" name="fullname" type="text" required>
                            </div>
                            <div>
                                <!-- FIX: Simplified text colors -->
                                <label class="block text-sm font-medium text-secondary mb-1" for="modal-email">Email Address</label>
                                <!-- FIX: Simplified input styles -->
                                <input class="w-full bg-bg-main border-border-color text-text-main rounded-md focus:ring-primary focus:border-primary placeholder-secondary" id="modal-email" name="email" type="email" required>
                            </div>
                            <div>
                                <!-- FIX: Simplified text colors -->
                                <label class="block text-sm font-medium text-secondary mb-1" for="modal-avatar-file">Profile Picture</label>
                                <div class="flex items-center">
                                    <!-- FIX: Simplified button styles -->
                                    <label class="cursor-pointer bg-bg-light border-border-color text-primary rounded-l-md px-4 py-2 text-sm font-medium hover:bg-bg-light/70 transition-colors">
                                        Choose File
                                        <!-- File input -->
                                        <input class="sr-only" id="modal-avatar-file" name="profilePicture" type="file" onchange="updateImagePreview(event); updateFileLabel(event);" accept="image/*">
                                    </label>
                                    <!-- FIX: Simplified file label styles -->
                                    <span id="modal-avatar-filename" class="bg-bg-main border border-l-0 border-border-color text-secondary text-sm px-3 py-2 rounded-r-md flex-1">No file chosen</span>
                                </div>
                            </div>
                            
                            <!-- --- THEME FIX: Removed theme toggle button ---
                            <div class="flex justify-between items-center pt-2">
                                <span class="text-sm font-medium text-secondary">Theme</span>
                                <button aria-checked="true" class="... " role="switch" type="button" id="modal-theme-toggle-btn" onclick="toggleModalTheme()">
                                    ...
                                </button>
                                <input type="hidden" id="modal-theme-hidden-input" name="isDarkMode" value="true">
                            </div>
                            -->
                        </div>
                        
                        <!-- Save Profile Button (uses theme primary color) -->
                        <button type="submit" class="w-full bg-primary text-gray-900 font-bold py-3 px-4 rounded-full text-lg hover:opacity-90 transition-opacity shadow-lg shadow-glow-primary mt-8">
                            Save Profile
                        </button>
                        <!-- Profile status message -->
                        <p id="modal-profile-status" class="text-sm text-center mt-2 h-4"></p>
                    </form>
                </div>
                
                <!-- Divider (uses theme border color) -->
                <hr class="border-border-color/50"/>
                
                <div>
                    <h2 class="text-lg font-semibold text-primary mb-4">Change Password</h2>
                    <!-- Password form -->
                    <form id="modal-password-form" onsubmit="handleChangePassword(event)">
                        <div class="space-y-4">
                            <div>
                                <!-- FIX: Simplified text colors -->
                                <label class="block text-sm font-medium text-secondary mb-1" for="modal-current-password">Current Password</label>
                                <!-- FIX: Simplified input styles -->
                                <input class="w-full bg-bg-main border-border-color text-text-main rounded-md focus:ring-primary focus:border-primary placeholder-secondary" id="modal-current-password" name="current_password" type="password" required>
                            </div>
                            <div>
                                <!-- FIX: Simplified text colors -->
                                <label class="block text-sm font-medium text-secondary mb-1" for="modal-new-password">New Password</label>
                                <!-- FIX: Simplified input styles -->
                                <input class="w-full bg-bg-main border-border-color text-text-main rounded-md focus:ring-primary focus:border-primary placeholder-secondary" id="modal-new-password" name="new_password" type="password" required>
                            </div>
                            <div>
                                <!-- FIX: Simplified text colors -->
                                <label class="block text-sm font-medium text-secondary mb-1" for="modal-confirm-password">Confirm New Password</label>
                                <!-- FIX: Simplified input styles -->
                                <input class="w-full bg-bg-main border-border-color text-text-main rounded-md focus:ring-primary focus:border-primary placeholder-secondary" id="modal-confirm-password" name="confirm_password" type="password" required>
                            </div>
                        </div>
                        
                        <!-- Change Password Button (uses theme primary color) -->
                        <button type="submit" class="w-full bg-primary text-gray-900 font-bold py-3 px-4 rounded-full text-lg hover:opacity-90 transition-opacity shadow-lg shadow-glow-primary mt-8">
                            Change Password
                        </button>
                        <!-- Password status message -->
                        <p id="modal-password-status" class="text-sm text-center mt-2 h-4"></p>
                    </form>
                </div>
            </div>
        </div>
    </div>
    <!-- 
    ==================================================================
    END MODAL CARD
    ==================================================================
    -->

</div>

<!-- 
==================================================================
SETTINGS MODAL JAVASCRIPT
==================================================================
-->
<style>
    /* Status colors for form feedback */
    .status-success { @apply text-green-400; }
    .status-error { @apply text-red-400; }

    /* Fix for new close button icon (Material Icons Outlined) */
    .material-icons-outlined {
        font-family: 'Material Icons Outlined';
        font-weight: normal;
        font-style: normal;
        font-size: 24px;  /* Preferred icon size */
        display: inline-block;
        line-height: 1;
        text-transform: none;
        letter-spacing: normal;
        word-wrap: normal;
        white-space: nowrap;
        direction: ltr;
        /* Support for all WebKit browsers. */
        -webkit-font-smoothing: antialiased;
        /* Support for Safari and Chrome. */
        text-rendering: optimizeLegibility;
        /* Support for Firefox. */
        -moz-osx-font-smoothing: grayscale;
        font-feature-settings: 'liga';
    }

    /* --- NEW: Hide scrollbar utility --- */
    .hide-scrollbar::-webkit-scrollbar {
        display: none;
    }
    .hide-scrollbar {
        /* For Firefox */
        scrollbar-width: none;
        /* For IE/Edge (older) */
        -ms-overflow-style: none;
    }
</style>

<script>
    // --- THEME FIX: State removed, dark mode is forced ---
    // let isModalDark = document.documentElement.classList.contains('dark');

    // 1. Open Modal
    async function openSettingsModal() {
        console.log("Opening settings modal...");
        const modal = document.getElementById('settingsModal');
        
        // Reset forms
        document.getElementById('modal-profile-form').reset();
        document.getElementById('modal-password-form').reset();
        document.getElementById('modal-profile-status').textContent = '';
        document.getElementById('modal-password-status').textContent = '';
        // Reset file input label
        const fileLabel = document.getElementById('modal-avatar-filename');
        if (fileLabel) fileLabel.textContent = 'No file chosen';
        
        // Show modal
        if (modal) {
            modal.classList.remove('opacity-0', 'pointer-events-none');
            modal.classList.add('opacity-100', 'pointer-events-auto');
            
            // The card is now the direct child
            const card = modal.querySelector('.relative.w-full');
            if (card) {
                // Manually add/remove transform classes since they aren't on the new card
                card.classList.remove('scale-90');
                card.classList.add('scale-100');
                card.style.transition = 'transform 0.3s ease-in-out';
            }
        }

        // Fetch and populate current user data
        try {
            // --- FIX: Point fetch to settings.php, not dashboard.php ---
            // The path '../settings.php' is correct relative to dashboard.php
            const res = await fetch('../settings.php?action=get_profile');
            if (!res.ok) throw new Error('Failed to fetch profile');
            
            const data = await res.json();
            
            document.getElementById('modal-fullname').value = data.fullname || '';
            document.getElementById('modal-email').value = data.email || '';
            
            const prefs = data.preferences || {};
            // document.getElementById('modal-avatar-url').value = prefs.profilePictureUrl || ''; // Removed
            
            // --- THEME FIX: Theme toggle UI update removed ---
            // isModalDark = prefs.isDarkMode === true;
            // updateModalThemeUI();
            
            // Update preview image with existing path if it exists
            updateImagePreview(null, prefs.profilePictureUrl || '');

        } catch (error) {
            console.error("Error loading profile for modal:", error);
            document.getElementById('modal-profile-status').textContent = 'Error loading profile.';
            document.getElementById('modal-profile-status').className = 'text-sm text-center mt-2 h-4 status-error';
        }
    }

    // 2. Close Modal
    function closeSettingsModal(event, isBackdropClick = false) {
        // Logic: Close if Close Button clicked OR (Backdrop clicked AND ID matches)
        if (!event || (event.currentTarget.id === 'settingsModal' && isBackdropClick) || !isBackdropClick) {
            const modal = document.getElementById('settingsModal');
            if (modal) {
                modal.classList.remove('opacity-100', 'pointer-events-auto');
                modal.classList.add('opacity-0', 'pointer-events-none');
                
                const card = modal.querySelector('.relative.w-full');
                if (card) {
                    card.classList.remove('scale-100');
                    card.classList.add('scale-90');
                }
            }
        }
    }

    // 3. Handle Profile Update (Form Submit)
    async function handleModalProfileUpdate(event) {
        event.preventDefault();
        const form = document.getElementById('modal-profile-form');
        const statusEl = document.getElementById('modal-profile-status');
        const submitBtn = form.querySelector('button[type="submit"]');
        
        const formData = new FormData(form);
        formData.append('action', 'update_profile');
        // --- THEME FIX: Manually append isDarkMode: true, as input is gone ---
        formData.append('isDarkMode', 'true');
        // The file from 'modal-avatar-file' is now automatically included in formData
        
        statusEl.textContent = 'Saving...';
        statusEl.className = 'text-sm text-center mt-2 h-4 text-secondary';
        submitBtn.disabled = true;

        try {
            // --- FIX: Point fetch to settings.php, not dashboard.php ---
            const res = await fetch('../settings.php', {
                method: 'POST',
                body: formData // FormData now contains the file
            });

            const data = await res.json();

            if (!res.ok) {
                throw new Error(data.error || 'Failed to update profile.');
            }

            statusEl.textContent = data.message || 'Profile updated!';
            statusEl.className = 'text-sm text-center mt-2 h-4 status-success';
            
            // --- SYNC DASHBOARD ---
            // 1. Sync global theme (ensures it stays dark)
            document.documentElement.classList.toggle('dark', data.updatedData.preferences.isDarkMode);
            // 2. Reload dashboard header data (easiest way to sync name/avatar)
            if (typeof loadDashboardProfileData === 'function') {
                loadDashboardProfileData();
            }
            // 3. Sync modal avatar preview with new path
            updateImagePreview(null, data.updatedData.preferences.profilePictureUrl || '');

        } catch (error) {
            statusEl.textContent = error.message;
            statusEl.className = 'text-sm text-center mt-2 h-4 status-error';
        } finally {
            submitBtn.disabled = false;
        }
    }

    // 4. Handle Password Change (Form Submit)
    async function handleChangePassword(event) {
        event.preventDefault();
        const form = document.getElementById('modal-password-form');
        const statusEl = document.getElementById('modal-password-status');
        const submitBtn = form.querySelector('button[type="submit"]');

        const formData = new FormData(form);
        formData.append('action', 'change_password');

        statusEl.textContent = 'Changing...';
        statusEl.className = 'text-sm text-center mt-2 h-4 text-secondary';
        submitBtn.disabled = true;

        try {
            // --- FIX: Point fetch to settings.php, not dashboard.php ---
            const res = await fetch('../settings.php', {
                method: 'POST',
                body: formData
            });

            const data = await res.json();

            if (!res.ok) {
                throw new Error(data.error || 'Failed to change password.');
            }

            statusEl.textContent = data.message || 'Password changed!';
            statusEl.className = 'text-sm text-center mt-2 h-4 status-success';
            form.reset(); // Clear password fields

        } catch (error) {
            statusEl.textContent = error.message;
            statusEl.className = 'text-sm text-center mt-2 h-4 status-error';
        } finally {
            submitBtn.disabled = false;
        }
    }

    // 5. Update Avatar Preview (Simple)
    // UPDATED: Now handles local file previews OR existing paths
    function updateImagePreview(event, existingPath = '') {
        const preview = document.getElementById('modal-avatar-preview');
        const defaultAvatar = 'https://placehold.co/128x128/0a192f/00e5ff?text=S';
        
        if (event && event.target.files && event.target.files[0]) {
            // A new file has been selected
            const reader = new FileReader();
            reader.onload = function(e) {
                preview.src = e.target.result;
            }
            reader.readAsDataURL(event.target.files[0]);
        } else if (existingPath) {
            // Load existing image from path (relative to dashboard.php)
            // --- FIX: Path needs to be relative to the root, not the page ---
            // Assuming 'uploads/' is in the root, parallel to 'staff/'
            preview.src = '../' + existingPath;
        } else {
            // No file selected, no existing path, use default
            preview.src = defaultAvatar;
        }

        // Fallback for any errors
        preview.onerror = () => {
            preview.src = defaultAvatar;
            preview.onerror = null; // Prevent infinite error loops
        };
    }

    // --- THEME FIX: Removed toggleModalTheme and updateModalThemeUI ---
    // 6. Toggle Theme (in Modal)
    /*
    function toggleModalTheme() {
        isModalDark = !isModalDark;
        updateModalThemeUI();
    }
    
    function updateModalThemeUI() {
        const btn = document.getElementById('modal-theme-toggle-btn');
        const indicator = document.getElementById('modal-theme-toggle-indicator');
        const input = document.getElementById('modal-theme-hidden-input');

        input.value = isModalDark ? 'true' : 'false';
        
        if (isModalDark) {
            btn.classList.add('bg-primary');
            btn.classList.remove('bg-gray-200'); // FIX: Was bg-border-color
            indicator.classList.add('translate-x-5');
            indicator.classList.remove('translate-x-1');
        } else {
            btn.classList.add('bg-gray-200'); // FIX: Was bg-border-color
            btn.classList.remove('bg-primary');
            indicator.classList.add('translate-x-1');
            indicator.classList.remove('translate-x-5');
        }
    }
    */

    // --- NEW: Function to update file input label ---
    function updateFileLabel(event) {
        const fileInput = event.target;
        const filenameSpan = document.getElementById('modal-avatar-filename');
        if (fileInput.files && fileInput.files.length > 0) {
            filenameSpan.textContent = fileInput.files[0].name;
        } else {
            filenameSpan.textContent = 'No file chosen';
        }
    }

    // --- Expose to Global Scope ---
    // These functions can be called by 'onclick' attributes in dashboard.php
    window.openSettingsModal = openSettingsModal;
    window.closeSettingsModal = closeSettingsModal;
    window.handleModalProfileUpdate = handleModalProfileUpdate;
    window.handleChangePassword = handleChangePassword;
    window.updateImagePreview = updateImagePreview;
    // window.toggleModalTheme = toggleModalTheme; // Removed
    window.updateFileLabel = updateFileLabel; // Expose new function

</script>