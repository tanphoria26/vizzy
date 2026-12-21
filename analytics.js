
document.addEventListener('DOMContentLoaded', function () {
    const data = window.analyticsData;

    if (!data || typeof Chart === 'undefined') {
        return;
    }

    const chartFont = {
        family: 'Arial, sans-serif'
    };

    // MONTHLY REVENUE CHART
    const monthlyCanvas = document.getElementById('monthlyRevenueChart');

    if (monthlyCanvas) {
        new Chart(monthlyCanvas, {
            type: 'bar',
            data: {
                labels: data.months,
                datasets: [{
                    label: 'Revenue (RM)',
                    data: data.revenue,
                    backgroundColor: '#d98aaa',
                    borderColor: '#bd6489',
                    borderWidth: 1,
                    borderRadius: 7
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: {
                    legend: {
                        display: false
                    }
                },
                scales: {
                    y: {
                        beginAtZero: true,
                        ticks: {
                            callback: function (value) {
                                return 'RM ' + value.toLocaleString();
                            },
                            font: chartFont
                        },
                        grid: {
                            color: '#f5eaf0'
                        }
                    },
                    x: {
                        grid: {
                            display: false
                        },
                        ticks: {
                            font: chartFont
                        }
                    }
                }
            }
        });
    }

    // CATEGORY REVENUE CHART
    const categoryCanvas = document.getElementById('categoryRevenueChart');

    if (categoryCanvas) {
        new Chart(categoryCanvas, {
            type: 'doughnut',
            data: {
                labels: data.categories,
                datasets: [{
                    data: data.categoryRevenue,
                    backgroundColor: [
                        '#bd6489',
                        '#d98aaa',
                        '#edb8cc',
                        '#f5dce6'
                    ],
                    borderWidth: 2,
                    borderColor: '#ffffff'
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: {
                    legend: {
                        position: 'bottom',
                        labels: {
                            padding: 18,
                            usePointStyle: true,
                            font: chartFont
                        }
                    }
                }
            }
        });
    }
});
