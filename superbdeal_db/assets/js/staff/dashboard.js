/**
 * dashboard.js
 * * Contains all logic for the Staff Dashboard:
 * 1. UI Interactions (Sidebar, Dropdowns)
 * 2. Dashboard Data Fetching (Stats, Bookings, Payments)
 * 3. Profile Data Fetching (Header Name/Avatar)
 *
 * --- MODIFIED ---
 * - `loadDashboardProfileData` now fetches from `../../pages/settings.php`
 * instead of `profile_backend.php`.
 */

// ==========================================
// 1. UI FUNCTIONS (Dropdowns & Sidebar)
// ==========================================

/**
 * Closes the profile dropdown menu.
 */
function closeProfileDropdown() {
    const dropdown = document.getElementById('profile-dropdown');
    const arrow = document.getElementById('profile-arrow');
    if (dropdown) {
        dropdown.classList.remove('opacity-100', 'scale-100', 'pointer-events-auto');
        dropdown.classList.add('opacity-0', 'scale-95', 'pointer-events-none');
    }
    if (arrow) {
        arrow.classList.remove('rotate-180');
    }
}

/**
 * Toggles the visibility of the profile dropdown menu.
 * @param {Event} event - The click event.
 */
function toggleProfileDropdown(event) {
    event.stopPropagation();
    const dropdown = document.getElementById('profile-dropdown');
    const arrow = document.getElementById('profile-arrow');
    
    const isVisible = dropdown.classList.contains('opacity-100');

    if (isVisible) {
        closeProfileDropdown();
    } else {
        // Close other dropdowns if any (placeholder for future use)
        // closeNotificationDropdown(); 
        
        dropdown.classList.remove('opacity-0', 'scale-95', 'pointer-events-none');
        dropdown.classList.add('opacity-100', 'scale-100', 'pointer-events-auto');
        if (arrow) {
            arrow.classList.add('rotate-180');
        }
    }
}

/**
 * Sets the active class on the sidebar link matching the current URL.
 */
function setActiveLink() {
    const currentPath = window.location.pathname.split('/').pop();
    const links = document.querySelectorAll('.sidebar-link');
    links.forEach(link => {
        const href = link.getAttribute('href').split('/').pop();
        if (href === currentPath || (currentPath === '' && href === 'dashboard.php')) {
            link.classList.add('active');
        } else {
            link.classList.remove('active');
        }
    });
}

// Global listener to close dropdowns when clicking outside
document.addEventListener('click', function(event) {
    const dropdown = document.getElementById('profile-dropdown');
    const button = document.getElementById('profile-icon-button');
    
    // Check if the click is outside the profile dropdown and its button
    if (dropdown && button && !dropdown.contains(event.target) && !button.contains(event.target)) {
        closeProfileDropdown();
    }
});


// ==========================================
// 2. DASHBOARD DATA FETCHING (AJAX)
// ==========================================

async function fetchDashboardStats() {
    try {
        // This path is correct relative to the JS file location
        const res = await fetch('../../../backend/staff-backend/dashboard_backend.php?action=stats');
        if (!res.ok) {
            console.error('Failed to fetch stats');
            return;
        }
        const stats = await res.json();
        document.getElementById('dashboard-total-bookings').textContent = stats.total_bookings ?? '0';
        document.getElementById('dashboard-monthly-revenue').textContent = '₱' + (stats.monthly_revenue ?? '0');
        document.getElementById('dashboard-active-clients').textContent = stats.active_clients ?? '0';
        document.getElementById('dashboard-pending-payments').textContent = stats.pending_payments ?? '0';
    } catch (error) {
        console.error('Error fetching stats:', error);
    }
}

async function fetchRecentBookings() {
    try {
        const res = await fetch('../../../backend/staff-backend/dashboard_backend.php?action=recent_bookings');
        const list = document.getElementById('dashboard-bookings-list');
        list.innerHTML = '';
        if (!res.ok) {
            list.innerHTML = `<tr><td class="p-4 text-center text-red-400" colspan="4">Error loading bookings.</td></tr>`;
            return;
        }
        const bookings = await res.json();
        if (bookings.length === 0) {
            list.innerHTML = `<tr>
            <td class="p-4 text-center text-secondary" colspan="4">No recent booking activity.</td>
        </tr>`;
            return;
        }
        for (const b of bookings) {
            list.innerHTML += `<tr class="border-b border-border-color/20 last:border-b-0 hover:bg-bg-light transition duration-100">
            <td class="p-4 text-text-main font-semibold">${b.client ?? ''}</td>
            <td class="p-4 text-secondary">${b.service ?? 'N/A'}</td>
            <td class="p-4 text-secondary">${b.appointment_date?.split(' ')[0] ?? ''}</td>
            <td class="p-4 text-secondary">${b.appointment_date?.split(' ')[1]?.slice(0,5) ?? ''}</td>
        </tr>`;
        }
    } catch (error) {
        console.error('Error fetching bookings:', error);
        document.getElementById('dashboard-bookings-list').innerHTML = `<tr><td class="p-4 text-center text-red-400" colspan="4">Error loading bookings.</td></tr>`;
    }
}

async function fetchRecentPayments() {
    try {
        const res = await fetch('../../../backend/staff-backend/dashboard_backend.php?action=recent_payments');
        const list = document.getElementById('dashboard-payments-list');
        list.innerHTML = '';
        if (!res.ok) {
             list.innerHTML = `<tr><td class="p-4 text-center text-red-400" colspan="5">Error loading payments.</td></tr>`;
            return;
        }
        const payments = await res.json();
        if (payments.length === 0) {
            list.innerHTML = `<tr>
            <td class="p-4 text-center text-secondary" colspan="5">No recent payment transactions.</td>
        </tr>`;
            return;
        }
        for (const p of payments) {
            list.innerHTML += `<tr class="border-b border-border-color/20 last:border-b-0 hover:bg-bg-light transition duration-100">
            <td class="p-4 text-secondary font-mono text-xs">${p.id}</td>
            <td class="p-4 text-text-main font-semibold">${p.client ?? ''}</td>
            <td class="p-4 text-primary font-bold">₱${p.amount ?? '0'}</td>
            <td class="p-4 text-secondary">${p.purchase_type ?? ''}</td>
            <td class="p-4 text-secondary">${p.appointment_date?.split(' ')[0] ?? ''}</td>
        </tr>`;
        }
    } catch (error) {
        console.error('Error fetching payments:', error);
        document.getElementById('dashboard-payments-list').innerHTML = `<tr><td class="p-4 text-center text-red-400" colspan="5">Error loading payments.</td></tr>`;
    }
}

async function refreshDashboard() {
    document.getElementById('dashboard-total-bookings').textContent = '...';
    document.getElementById('dashboard-monthly-revenue').textContent = '...';
    document.getElementById('dashboard-active-clients').textContent = '...';
    document.getElementById('dashboard-pending-payments').textContent = '...';
    document.getElementById('dashboard-bookings-list').innerHTML = `<tr><td class="p-4 text-center text-secondary" colspan="4">Loading...</td></tr>`;
    document.getElementById('dashboard-payments-list').innerHTML = `<tr><td class="p-4 text-center text-secondary" colspan="5">Loading...</td></tr>`;
    
    await fetchDashboardStats();
    await fetchRecentBookings();
    await fetchRecentPayments();
}


// ==========================================
// 3. PROFILE DATA FETCHING (MODIFIED)
// ==========================================

/**
 * Fetches the logged-in user's profile data and updates the dashboard header.
 * --- MODIFIED: This now points to settings.php ---
 */
async function loadDashboardProfileData() {
    console.log("Dashboard.js: Loading profile data...");
    try {
        // UPDATED FETCH URL: Points to settings.php for profile data
        const res = await fetch('../../pages/settings.php?action=get_profile');
        
        if (!res.ok) {
            if (res.status === 401) {
                // Not logged in
                const nameEl = document.getElementById('dashboard-user-name');
                if (nameEl) nameEl.textContent = 'Welcome, Guest';
            } else {
                // Other server error
                const nameEl = document.getElementById('dashboard-user-name');
                if (nameEl) nameEl.textContent = 'Welcome (Error)';
            }
            console.error("Failed to fetch profile:", res.status);
            return;
        }

        const data = await res.json();

        if (data.error) {
            console.error("Backend error:", data.error);
            document.getElementById('dashboard-user-name').textContent = 'Welcome (Error)';
            return;
        }

        // --- Success: Populate Header ---
        
        // Update Welcome Message
        const nameEl = document.getElementById('dashboard-user-name');
        if (nameEl) {
            // Use fullname, fallback to email, then to 'User'
            const displayName = data.fullname || data.email || 'User';
            nameEl.textContent = `Welcome, ${displayName.split(' ')[0]}`; // Show first name
        }

        // Update Avatar
        const avatarEl = document.getElementById('dashboard-user-avatar');
        if (avatarEl) {
            const defaultAvatar = 'https://placehold.co/32x32/0a192f/00e5ff?text=S';
            const profilePic = data.preferences?.profilePictureUrl;
            
            // Use profile pic if available, otherwise generate placeholder
            if (profilePic) {
                avatarEl.src = profilePic;
            } else {
                // Create a placeholder with initials
                const initials = (data.fullname || 'S').charAt(0).toUpperCase();
                avatarEl.src = `https://placehold.co/32x32/0a192f/00e5ff?text=${initials}`;
            }
            
            // Fallback in case the loaded image fails
            avatarEl.onerror = () => {
                avatarEl.src = defaultAvatar;
                avatarEl.onerror = null; // Prevent infinite error loops
            };
        }
        
        // Update theme based on user preference
        const isDark = data.preferences?.isDarkMode === true;
        document.documentElement.classList.toggle('dark', isDark);

    } catch (e) {
        console.error("Error in loadDashboardProfileData:", e);
        const nameEl = document.getElementById('dashboard-user-name');
        if (nameEl) {
            nameEl.textContent = 'Welcome (Error)';
        }
    }
}

// Expose functions to global scope (needed for HTML onclick attributes and external calls)
window.loadDashboardProfileData = loadDashboardProfileData;
window.toggleProfileDropdown = toggleProfileDropdown;
window.closeProfileDropdown = closeProfileDropdown;
// Note: fetchDashboardStats etc are internal to this script's initialization, usually not needed globally.


// ==========================================
// 4. INITIALIZATION
// ==========================================

window.onload = setActiveLink;

document.addEventListener('DOMContentLoaded', function() {
    // Load Dashboard Stats
    refreshDashboard();
    
    // Load User Profile Header
    loadDashboardProfileData();

    // Set up Refresh Button Listener
    const refreshBtn = document.getElementById('refresh-data-button');
    if (refreshBtn) {
        refreshBtn.addEventListener('click', refreshDashboard);
    }
});