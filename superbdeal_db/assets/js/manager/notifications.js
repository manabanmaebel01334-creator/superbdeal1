/**
 * notifications.js
 * Handles the notification dropdown UI for manager dashboard pages.
 * Import this file in any dashboard (dashboard.php, orders.php, inventory.php, etc).
 */

function setupNotificationDropdown() {
    const notificationIconButton = document.getElementById('notification-icon-button');
    const notificationDropdown = document.getElementById('notification-dropdown');

    if (!notificationIconButton || !notificationDropdown) return;

    // Helper function to close
    function closeDropdown() {
        notificationDropdown.classList.remove('opacity-100', 'scale-100', 'pointer-events-auto');
        notificationDropdown.classList.add('opacity-0', 'scale-95', 'pointer-events-none');
    }

    // Helper function to open
    function openDropdown() {
        notificationDropdown.classList.remove('opacity-0', 'scale-95', 'pointer-events-none');
        notificationDropdown.classList.add('opacity-100', 'scale-100', 'pointer-events-auto');
    }

    // Toggle logic
    notificationIconButton.onclick = function (event) {
        event.stopPropagation();
        if (notificationDropdown.classList.contains('opacity-100')) {
            closeDropdown();
        } else {
            openDropdown();
        }
    };

    // Close dropdown on outside click
    document.addEventListener('click', function (event) {
        if (!notificationDropdown.contains(event.target) && !notificationIconButton.contains(event.target)) {
            closeDropdown();
        }
    });
}