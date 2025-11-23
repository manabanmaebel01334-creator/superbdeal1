// staff-dashboard/animations.js

// Function to toggle the profile dropdown
window.toggleProfileDropdown = (event) => {
    // Stop event propagation to prevent immediate closing from the document click handler
    event.stopPropagation(); 
    const dropdown = document.getElementById('profile-dropdown');
    const arrow = document.getElementById('profile-arrow');

    if (dropdown.classList.contains('opacity-100')) {
        // Hide Dropdown
        dropdown.classList.remove('opacity-100', 'scale-100', 'pointer-events-auto');
        dropdown.classList.add('opacity-0', 'scale-95', 'pointer-events-none');
        arrow.style.transform = 'rotate(0deg)';
    } else {
        // Show Dropdown
        dropdown.classList.add('opacity-100', 'scale-100', 'pointer-events-auto');
        dropdown.classList.remove('opacity-0', 'scale-95', 'pointer-events-none');
        arrow.style.transform = 'rotate(180deg)';
    }
};

document.addEventListener('DOMContentLoaded', () => {
    // ----------------------------------------------------
    // 1. Initial Load Animations (Sidebar and Header)
    // ----------------------------------------------------

    const sidebar = document.querySelector('.sidebar-layout');
    const header = document.querySelector('.header-bar');
    const mainContent = document.querySelector('main');
    
    // Animate Sidebar slide-in
    if (sidebar) {
        sidebar.style.transform = 'translateX(-100%)';
        sidebar.style.transition = 'transform 0.4s ease-out';
        setTimeout(() => {
            sidebar.style.transform = 'translateX(0)';
        }, 50); // Small delay to ensure render tree sees the initial state
    }

    // Animate Header fade-in
    if (header) {
        header.style.opacity = '0';
        // Note: I increased the delay to 0.5s to give the sidebar time to finish
        header.style.transition = 'opacity 0.5s ease-in 0.5s'; 
        setTimeout(() => {
            header.style.opacity = '1';
        }, 550);
    }

    // Close dropdown when clicking anywhere else on the document
    document.addEventListener('click', (event) => {
        const dropdown = document.getElementById('profile-dropdown');
        const iconButton = document.getElementById('profile-icon-button');

        // Check if the click is outside the dropdown and the icon button
        if (dropdown && iconButton && 
            !dropdown.contains(event.target) && 
            !iconButton.contains(event.target) && 
            dropdown.classList.contains('opacity-100')) {
            
            // This is the same logic as the hide part in toggleProfileDropdown
            dropdown.classList.remove('opacity-100', 'scale-100', 'pointer-events-auto');
            dropdown.classList.add('opacity-0', 'scale-95', 'pointer-events-none');
            document.getElementById('profile-arrow').style.transform = 'rotate(0deg)';
        }
    });

    // ----------------------------------------------------
    // 2. Scroll-Based Animations (Cards and Tables)
    // ----------------------------------------------------

    const elementsToAnimate = [
        ...document.querySelectorAll('.stat-card'),
        ...document.querySelectorAll('.table-container')
    ];

    // CSS class to apply for the entry animation
    const animateClass = 'animate-slide-up'; 

    // Define the animation keyframes (we need to inject CSS for this)
    const style = document.createElement('style');
    style.innerHTML = `
        .icon-button {
            border-radius: 9999px;
            padding: 0.5rem;
            transition: background-color 0.2s;
        }
        .icon-button:hover {
            background-color: var(--bg-card); /* Lighter background on hover */
        }
        .hidden-element { 
            opacity: 0; 
            transform: translateY(20px); 
            transition: opacity 0.5s ease-out, transform 0.5s ease-out;
        }
        .${animateClass} {
            opacity: 1 !important;
            transform: translateY(0) !important;
        }
    `;
    document.head.appendChild(style);

    // Initial state: hide elements
    elementsToAnimate.forEach(el => {
        el.classList.add('hidden-element');
    });

    // Intersection Observer callback
    const observerCallback = (entries, observer) => {
        entries.forEach(entry => {
            if (entry.isIntersecting) {
                // When element comes into view
                entry.target.classList.add(animateClass);
                // Stop observing once animated
                observer.unobserve(entry.target);
            }
        });
    };

    // Create the Intersection Observer
    const observerOptions = {
        root: null, // viewport
        rootMargin: '0px',
        threshold: 0.1 // trigger when 10% of the element is visible
    };

    const observer = new IntersectionObserver(observerCallback, observerOptions);

    // Start observing the elements
    elementsToAnimate.forEach(el => observer.observe(el));
});
