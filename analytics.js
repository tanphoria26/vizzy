
document.addEventListener('DOMContentLoaded', function () {

    const data = window.analyticsData;

    if (!data || typeof Chart === 'undefined') {
        return;
    }

    let monthlyChart = null;

    const chartMessage = document.getElementById(
        'chartInteractionMessage'
    );

    function showMessage(message) {
        if (chartMessage) {
            chartMessage.textContent = message;
        }
    }

    function formatRM(value) {
        return 'RM ' + Number(value).toLocaleString('en-MY', {
            minimumFractionDigits: 2,
            maximumFractionDigits: 2
        });
    }

    const chartFont = {
        family: 'Arial, sans-serif'
    };

    // MONTHLY REVENUE CHART

    const monthlyCanvas = document.getElementById(
        'monthlyRevenueChart'
    );

    function createMonthlyChart(type) {

        if (!monthlyCanvas) {
            return;
        }

        if (monthlyChart) {
            monthlyChart.destroy();
        }

        monthlyChart = new Chart(monthlyCanvas, {

            type: type,

            data: {
                labels: data.months,

                datasets: [{
                    label: 'Revenue (RM)',
                    data: data.revenue,

                    backgroundColor: type === 'line'
                        ? 'rgba(217, 138, 170, 0.18)'
                        : '#d98aaa',

                    borderColor: '#bd6489',
                    borderWidth: 2,

                    borderRadius: type === 'bar' ? 7 : 0,

                    fill: type === 'line',
                    tension: 0.35,

                    pointBackgroundColor: '#bd6489',
                    pointBorderColor: '#ffffff',
                    pointBorderWidth: 2,
                    pointRadius: 5,
                    pointHoverRadius: 8
                }]
            },

            options: {

                responsive: true,
                maintainAspectRatio: false,

                interaction: {
                    mode: 'nearest',
                    intersect: true
                },

                plugins: {

                    legend: {
                        display: false
                    },

                    tooltip: {

                        backgroundColor: '#493441',
                        padding: 12,

                        callbacks: {

                            label: function (context) {
                                return 'Revenue: ' + formatRM(context.raw);
                            }
                        }
                    }
                },

                onClick: function (event, elements) {

                    if (elements.length > 0) {

                        const index = elements[0].index;
                        const month = data.months[index];
                        const revenue = data.revenue[index];

                        showMessage(
                            month + ' recorded ' +
                            formatRM(revenue) +
                            ' in completed sales revenue.'
                        );
                    }
                },

                scales: {

                    y: {
                        beginAtZero: true,

                        ticks: {
                            callback: function (value) {
                                return 'RM ' + Number(value).toLocaleString();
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

    if (monthlyCanvas) {
        createMonthlyChart('bar');
    }

    // CHANGE BAR CHART TO LINE CHART

    const chartTypeSelector = document.getElementById(
        'chartTypeSelector'
    );

    if (chartTypeSelector) {

        chartTypeSelector.addEventListener('change', function () {

            createMonthlyChart(this.value);

            showMessage(
                'Monthly revenue chart changed to ' +
                this.value + ' view.'
            );
        });
    }

    // CATEGORY REVENUE DOUGHNUT CHART

    const categoryCanvas = document.getElementById(
        'categoryRevenueChart'
    );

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

                    borderWidth: 3,
                    borderColor: '#ffffff',
                    hoverOffset: 12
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
                    },

                    tooltip: {

                        backgroundColor: '#493441',
                        padding: 12,

                        callbacks: {

                            label: function (context) {

                                return context.label + ': ' +
                                    formatRM(context.raw);
                            }
                        }
                    }
                },

                onClick: function (event, elements) {

                    if (elements.length > 0) {

                        const index = elements[0].index;
                        const category = data.categories[index];
                        const revenue = data.categoryRevenue[index];

                        showMessage(
                            category + ' category generated ' +
                            formatRM(revenue) +
                            ' in completed sales revenue.'
                        );
                    }
                }
            }
        });
    }

});
