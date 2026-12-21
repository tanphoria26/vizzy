
document.addEventListener("DOMContentLoaded", function () {

    const data = window.analyticsData;

    if (!data || typeof Chart === "undefined") {
        return;
    }

    // Monthly revenue chart
    new Chart(document.getElementById("revenueChart"), {
        type: "bar",

        data: {
            labels: data.months,

            datasets: [{
                label: "Revenue (RM)",
                data: data.revenue,
                backgroundColor: "#d98aaa",
                borderRadius: 7,
                barThickness: 28
            }]
        },

        options: {
            responsive: true,
            maintainAspectRatio: true,

            plugins: {
                legend: {
                    display: false
                }
            },

            scales: {
                y: {
                    beginAtZero: true,
                    ticks: {
                        callback: value => "RM " + value
                    }
                }
            }
        }
    });

    // Sales by category chart
    new Chart(document.getElementById("categoryChart"), {
        type: "doughnut",

        data: {
            labels: data.categories,

            datasets: [{
                data: data.categoryValues,

                backgroundColor: [
                    "#c46b91",
                    "#df9bb7",
                    "#efc2d4",
                    "#ad597f"
                ],

                borderWidth: 3,
                borderColor: "#ffffff"
            }]
        },

        options: {
            responsive: true,

            plugins: {
                legend: {
                    position: "bottom"
                }
            }
        }
    });

});
