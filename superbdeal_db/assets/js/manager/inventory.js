const selectionModal = document.getElementById('tyre-selection-modal');
const entryModal = document.getElementById('stock-entry-modal');
const entryForm = document.getElementById('stock-entry-form');
const tyreListContainer = document.getElementById('tyre-selection-list');

// --- NEW: INVENTORY FILTER ELEMENTS ---
const stockFilter = document.getElementById('stock-filter');
const searchInput = document.getElementById('inventory-search');
const inventoryTableBody = document.getElementById('inventory-table-body');
// -------------------------------------


// --- 1. CORE MODAL HELPER FUNCTIONS (GLOBAL) ---

/**
 * Generic function to show any modal.
 * @param {HTMLElement} modalElement - The DOM element of the modal.
 */
window.showModal = function(modalElement) {
    if (modalElement) {
        modalElement.classList.remove('opacity-0', 'pointer-events-none');
        modalElement.classList.add('opacity-100', 'pointer-events-auto');
    }
};

/**
 * Generic function to hide any modal.
 * @param {HTMLElement} modalElement - The DOM element of the modal.
 */
window.hideModal = function(modalElement) {
    if (modalElement) {
        modalElement.classList.remove('opacity-100', 'pointer-events-auto');
        modalElement.classList.add('opacity-0', 'pointer-events-none');
    }
};


// --- 2. TYRE DATA AND SELECTION LOGIC (Modal 1) ---

// Dummy data: In a real app, this would be fetched from a PHP/API endpoint
const TYRE_DATA = [
    { id: 'T001', spec: '205/55 R16 (All-Season)', brand: 'Michelin Energy Saver' },
    { id: 'T002', spec: '265/70 R17 (Off-Road)', brand: 'BFGoodrich KO2' },
    { id: 'T003', spec: '175/65 R14 (Economy)', brand: 'Yokohama BlueEarth' },
    { id: 'T004', spec: '225/45 R18 (HP)', brand: 'Pirelli P Zero' },
    { id: 'T005', spec: '185/60 R15 (Mid-Range)', brand: 'Bridgestone Turanza' },
    { id: 'T006', spec: '245/40 R19 (UHP)', brand: 'Continental ExtremeContact' },
];


/**
 * Populates the list inside the selection modal based on filtered data.
 */
function populateTyreList(data) {
    tyreListContainer.innerHTML = ''; // Clear previous list
    
    if (data.length === 0) {
        tyreListContainer.innerHTML = '<p class="text-center text-secondary py-4">No matching tyre types found. Try a different search.</p>';
        return;
    }

    data.forEach(tyre => {
        const listItem = document.createElement('div');
        listItem.className = 'p-3 card cursor-pointer hover:bg-bg-light/75 transition duration-150 border-2 border-transparent hover:border-primary/50';
        listItem.innerHTML = `
            <p class="font-bold text-text-main">${tyre.spec}</p>
            <p class="text-sm text-secondary">${tyre.brand}</p>
        `;
        // Attach click handler to move to Modal 2, passing the tyre object
        listItem.addEventListener('click', () => {
            moveToStockEntry(tyre);
        });
        tyreListContainer.appendChild(listItem);
    });
}

/**
 * The function called by the "Add New Tyre Stock" button. (GLOBAL)
 */
window.showSelectionModal = function() {
    populateTyreList(TYRE_DATA); // Populate with all initial data
    window.showModal(selectionModal);
};

// Add search functionality for Modal 1
document.getElementById('tyre-list-search').addEventListener('input', function(e) {
    const searchTerm = e.target.value.toLowerCase();
    const filteredData = TYRE_DATA.filter(tyre => 
        tyre.spec.toLowerCase().includes(searchTerm) || tyre.brand.toLowerCase().includes(searchTerm)
    );
    populateTyreList(filteredData);
});


// --- 3. STOCK ENTRY LOGIC (Modal 2) ---

/**
 * Hides Modal 1 and shows Modal 2, pre-populating it with data.
 * @param {object} tyre - The selected tyre object.
 */
function moveToStockEntry(tyre) {
    window.hideModal(selectionModal); // Hide Modal 1
    
    // 1. Populate Modal 2 fields with selected data
    document.getElementById('selected-tyre-id').value = tyre.id;
    document.getElementById('tyre-display-spec').textContent = tyre.spec;
    document.getElementById('tyre-display-brand').textContent = tyre.brand;
    
    // 2. Clear previous form values
    entryForm.reset(); 

    window.showModal(entryModal); // Show Modal 2
}

/**
 * Handles the final form submission in Modal 2.
 */
entryForm.addEventListener('submit', function(e) {
    e.preventDefault(); 
    
    const tyreId = document.getElementById('selected-tyre-id').value;
    const quantity = document.getElementById('tyre-quantity').value;
    const price = document.getElementById('purchase-price').value;
    
    const spec = document.getElementById('tyre-display-spec').textContent;
    const brand = document.getElementById('tyre-display-brand').textContent;

    // --- FINAL DATA PROCESSING / API CALL ---
    console.log('--- FINAL STOCK ENTRY SUBMITTED ---');
    console.log(`Tyre ID: ${tyreId}`);
    console.log(`Tyre: ${spec} (${brand})`);
    console.log(`Quantity: ${quantity}`);
    console.log(`Unit Purchase Price: ₱${price}`);

    // Show a success message (assumes showCustomMessage is available)
    if (typeof showCustomMessage === 'function') {
        showCustomMessage('Stock Added', `${quantity} units of ${spec} recorded.`, 'success');
    } else {
        console.log("Stock successfully recorded.");
    }
    
    window.hideModal(entryModal); // Hide Modal 2 after successful submission
    
    // In a real application, you would also refresh the table data here.
    // For this example, we'll manually re-run the filter to ensure data consistency
    // if the table was updated.
    filterInventoryTable();
});


// --- 4. INVENTORY TABLE FILTERING LOGIC (NEW) ---

/**
 * Filters the main inventory table in real-time based on the selected stock level
 * and the text entered in the search bar.
 */
function filterInventoryTable() {
    // 1. Get current filter states
    if (!stockFilter || !searchInput || !inventoryTableBody) {
        console.error("Filter elements not found.");
        return;
    }
    
    const filterTerm = stockFilter.value; // e.g., 'low-stock', 'all'
    const searchTerm = searchInput.value.toLowerCase().trim();
    
    // 2. Get all inventory rows (tr elements)
    const rows = inventoryTableBody.querySelectorAll('tr');

    // 3. Loop through rows and apply filters
    rows.forEach(row => {
        // We use the data attributes for efficient filtering
        const rowStockLevel = row.getAttribute('data-stock-level');
        const rowSearchText = row.getAttribute('data-search-text')?.toLowerCase() || '';
        
        // Match 1: Stock Level Filter
        // True if 'all' is selected OR the row's stock level matches the selected filter
        const filterMatch = filterTerm === 'all' || rowStockLevel === filterTerm;
        
        // Match 2: Real-time Search Text
        // True if the row's searchable text contains the input text
        const searchMatch = rowSearchText.includes(searchTerm);
        
        // If both conditions pass, display the row, otherwise hide it.
        if (filterMatch && searchMatch) {
            row.style.display = ''; // Show row
        } else {
            row.style.display = 'none'; // Hide row
        }
    });
}

/**
 * Initializes the event listeners for the main inventory table filters.
 */
function initMainFilters() {
    // Trigger filter when the dropdown selection changes
    if (stockFilter) {
        stockFilter.addEventListener('change', filterInventoryTable);
    }
    
    // Trigger filter on every key press for real-time searching
    if (searchInput) {
        searchInput.addEventListener('input', filterInventoryTable);
    }
    
    // Initial run to ensure the default 'all' state is rendered correctly on load
    filterInventoryTable();
}

// Ensure filters are initialized once the script loads
initMainFilters();
