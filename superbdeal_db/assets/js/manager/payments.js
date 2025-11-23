// Utility function to format numbers as Philippine Pesos (₱)
const formatCurrency = (value) => {
    return new Intl.NumberFormat('en-PH', {
        style: 'currency',
        currency: 'PHP',
        minimumFractionDigits: 0
    }).format(value);
};

// --- Mock Data ---
const monthlyRevenueData = {
    labels: ['Nov 23', 'Dec 23', 'Jan 24', 'Feb 24', 'Mar 24', 'Apr 24', 'May 24', 'Jun 24', 'Jul 24', 'Aug 24', 'Sep 24', 'Oct 24'],
    datasets: [{
        label: 'Monthly Revenue (PHP)',
        data: [1200000, 1500000, 1350000, 1450000, 1600000, 1750000, 1680000, 1800000, 1790000, 1950000, 1900000, 2050000],
        borderColor: '#00e5ff',
        backgroundColor: 'rgba(0, 229, 255, 0.2)',
        tension: 0.4,
        fill: true,
        pointBackgroundColor: '#00e5ff',
        pointBorderColor: '#0a192f',
        pointHoverRadius: 6,
        borderWidth: 3,
    }]
};

const paymentMethodData = {
    labels: ['Card (Visa/MC)', 'Cash', 'Online Wallet (Gcash/PayMaya)', 'Bank Transfer'],
    data: [45, 25, 20, 10], // Percentages
    colors: ['#00e5ff', '#10b981', '#f59e0b', '#ef4444']
};

// --- Chart Drawing Functions ---

let revenueChartInstance = null;
let modalRevenueChartInstance = null;
let methodChartInstance = null;

// 1. Monthly Revenue Chart (Main Dashboard View)
function drawMonthlyRevenueChart(canvasId) {
    const ctx = document.getElementById(canvasId);
    if (!ctx) return;

    if (revenueChartInstance) {
        revenueChartInstance.destroy();
    }

    revenueChartInstance = new Chart(ctx, {
        type: 'line',
        data: monthlyRevenueData,
        options: {
            responsive: true,
            maintainAspectRatio: false,
            plugins: {
                legend: {
                    display: false
                },
                tooltip: {
                    callbacks: {
                        label: function(context) {
                            let label = context.dataset.label || '';
                            if (label) {
                                label += ': ';
                            }
                            label += formatCurrency(context.raw);
                            return label;
                        }
                    },
                    backgroundColor: 'rgba(26, 42, 68, 0.9)', // bg-card
                    titleColor: '#00e5ff', // primary
                    bodyColor: '#c9d1d9', // text-main
                    borderColor: '#00e5ff',
                    borderWidth: 1,
                    cornerRadius: 8,
                }
            },
            scales: {
                y: {
                    beginAtZero: false,
                    grid: {
                        color: 'rgba(0, 229, 255, 0.1)', // border-color
                        borderColor: 'rgba(0, 229, 255, 0.3)',
                    },
                    ticks: {
                        color: '#8899a8', // text-secondary
                        callback: function(value) {
                            return '₱' + (value / 1000000).toFixed(1) + 'M';
                        }
                    },
                    title: {
                        display: true,
                        text: 'Revenue (PHP)',
                        color: '#00e5ff',
                        font: { size: 14 }
                    }
                },
                x: {
                    grid: {
                        display: false,
                    },
                    ticks: {
                        color: '#8899a8', // text-secondary
                    }
                }
            }
        }
    });
}

// 2. Monthly Revenue Chart (Modal Full View)
window.drawModalMonthlyRevenueChart = function() {
    const ctx = document.getElementById('modalMonthlyRevenueChart');
    if (!ctx) return;

    if (modalRevenueChartInstance) {
        modalRevenueChartInstance.destroy();
    }

    // Reuse the same data and slightly modified options for a cleaner look in the modal
    modalRevenueChartInstance = new Chart(ctx, {
        type: 'line',
        data: monthlyRevenueData,
        options: {
            responsive: true,
            maintainAspectRatio: false,
            plugins: {
                legend: { display: true, labels: { color: '#c9d1d9' } },
                tooltip: {
                    callbacks: {
                        label: (context) => formatCurrency(context.raw),
                    },
                    backgroundColor: 'rgba(26, 42, 68, 0.9)',
                    titleColor: '#00e5ff',
                    bodyColor: '#c9d1d9',
                    borderColor: '#00e5ff',
                    borderWidth: 1,
                    cornerRadius: 8,
                }
            },
            scales: {
                y: {
                    beginAtZero: false,
                    grid: { color: 'rgba(0, 229, 255, 0.15)' },
                    ticks: {
                        color: '#8899a8',
                        callback: function(value) {
                            return '₱' + (value / 1000).toFixed(0) + 'k';
                        }
                    },
                    title: { display: true, text: 'Revenue (PHP)', color: '#00e5ff', font: { size: 16 } }
                },
                x: {
                    grid: { display: false },
                    ticks: { color: '#8899a8' }
                }
            }
        }
    });
}

// 3. Payment Method Distribution Chart
function drawPaymentMethodChart(canvasId) {
    const ctx = document.getElementById(canvasId);
    if (!ctx) return;

    if (methodChartInstance) {
        methodChartInstance.destroy();
    }

    methodChartInstance = new Chart(ctx, {
        type: 'doughnut',
        data: {
            labels: paymentMethodData.labels,
            datasets: [{
                data: paymentMethodData.data,
                backgroundColor: paymentMethodData.colors,
                hoverOffset: 8,
                borderColor: '#0a192f', // bg-main to create a separation effect
                borderWidth: 2
            }]
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            cutout: '60%', // Creates the doughnut effect
            plugins: {
                legend: {
                    position: 'bottom',
                    labels: {
                        color: '#c9d1d9', // text-main
                        boxWidth: 20,
                        padding: 15,
                        font: {
                            family: 'Roboto, sans-serif'
                        }
                    }
                },
                tooltip: {
                    callbacks: {
                        label: function(context) {
                            const label = context.label || '';
                            const value = context.parsed;
                            return `${label}: ${value}%`;
                        }
                    },
                    backgroundColor: 'rgba(26, 42, 68, 0.9)',
                    titleColor: '#00e5ff',
                    bodyColor: '#c9d1d9',
                    borderColor: '#00e5ff',
                    borderWidth: 1,
                    cornerRadius: 8,
                }
            }
        }
    });
}

// --- Initialization ---
window.onload = function() {
    drawMonthlyRevenueChart('monthlyRevenueChart');
    drawPaymentMethodChart('paymentMethodChart');
};
