
document.addEventListener('DOMContentLoaded', function () {

    const data = window.analyticsData;

    if (!data) {
        return;
    }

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

    let monthlyChart = null;

    function createMonthlyChart(type) {

        if (!monthlyCanvas || typeof Chart === 'undefined') {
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

                        showMessage(
                            data.months[index] +
                            ' recorded ' +
                            formatRM(data.revenue[index]) +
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

    if (monthlyCanvas && typeof Chart !== 'undefined') {
        createMonthlyChart('bar');
    }

    // CHANGE CHART TYPE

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

    // CATEGORY REVENUE CHART

    const categoryCanvas = document.getElementById(
        'categoryRevenueChart'
    );

    if (categoryCanvas && typeof Chart !== 'undefined') {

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

                        showMessage(
                            data.categories[index] +
                            ' category generated ' +
                            formatRM(data.categoryRevenue[index]) +
                            ' in completed sales revenue.'
                        );
                    }
                }
            }
        });
    }

    // PDF AND PNG EXPORT

    const exportArea = document.getElementById(
        'analyticsExportArea'
    );

    const exportPdfButton = document.getElementById('exportPdf');
    const exportPngButton = document.getElementById('exportPng');

    const reportHeading = document.querySelector(
        '.export-report-heading'
    );

    async function captureDashboard() {

        if (typeof html2canvas === 'undefined') {
            throw new Error('The image export library could not be loaded.');
        }

        if (!exportArea) {
            throw new Error('Dashboard export area was not found.');
        }

        // Ensure charts are fully drawn before capture.
        if (monthlyChart) {
            monthlyChart.update('none');
        }

        await new Promise(function (resolve) {
            requestAnimationFrame(function () {
                requestAnimationFrame(resolve);
            });
        });

        const originalDisplay = reportHeading
            ? reportHeading.style.display
            : '';

        if (reportHeading) {
            reportHeading.style.display = 'block';
        }

        try {

            const canvas = await html2canvas(exportArea, {

                scale: 2,
                useCORS: true,
                backgroundColor: '#fff8fb',
                logging: false,

                windowWidth: Math.max(
                    document.documentElement.clientWidth,
                    exportArea.scrollWidth
                )
            });

            return canvas;

        } finally {

            if (reportHeading) {
                reportHeading.style.display = originalDisplay;
            }
        }
    }

    // PNG DOWNLOAD

    if (exportPngButton) {

        exportPngButton.addEventListener('click', async function () {

            const button = this;
            const originalText = button.textContent;

            try {

                button.disabled = true;
                button.textContent = 'Preparing PNG...';

                const canvas = await captureDashboard();

                const image = canvas.toDataURL('image/png');

                const link = document.createElement('a');

                link.href = image;
                link.download = 'VIZZY_Analytics_Report.png';

                document.body.appendChild(link);
                link.click();
                link.remove();

                showMessage('Your PNG dashboard report has been downloaded.');

            } catch (error) {

                console.error('PNG export error:', error);

                alert(
                    'Unable to export PNG. Please check your internet connection and try again.'
                );

            } finally {

                button.disabled = false;
                button.textContent = originalText;
            }
        });
    }

    // PDF DOWNLOAD

    if (exportPdfButton) {

        exportPdfButton.addEventListener('click', async function () {

            const button = this;
            const originalText = button.textContent;

            try {

                if (!window.jspdf || !window.jspdf.jsPDF) {
                    throw new Error('PDF library could not be loaded.');
                }

                button.disabled = true;
                button.textContent = 'Preparing PDF...';

                const canvas = await captureDashboard();

                const imageData = canvas.toDataURL('image/png');

                const jsPDF = window.jspdf.jsPDF;

                const pdf = new jsPDF({
                    orientation: 'portrait',
                    unit: 'mm',
                    format: 'a4'
                });

                const pageWidth = pdf.internal.pageSize.getWidth();
                const pageHeight = pdf.internal.pageSize.getHeight();

                const margin = 10;
                const printableWidth = pageWidth - (margin * 2);

                const imageHeight =
                    (canvas.height * printableWidth) / canvas.width;

                let position = 0;
                let remainingHeight = imageHeight;

                // Add the dashboard image across multiple PDF pages.
                while (remainingHeight > 0) {

                    if (position > 0) {
                        pdf.addPage();
                    }

                    pdf.addImage(
                        imageData,
                        'PNG',
                        margin,
                        margin - position,
                        printableWidth,
                        imageHeight
                    );

                    position += pageHeight - (margin * 2);
                    remainingHeight -= pageHeight - (margin * 2);
                }

                pdf.save('VIZZY_Analytics_Report.pdf');

                showMessage('Your PDF dashboard report has been downloaded.');

            } catch (error) {

                console.error('PDF export error:', error);

                alert(
                    'Unable to export PDF. Please check your internet connection and try again.'
                );

            } finally {

                button.disabled = false;
                button.textContent = originalText;
            }
        });
    }

});
