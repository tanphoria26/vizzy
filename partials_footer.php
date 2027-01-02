
</main>

<footer class="footer">
    © <?= date('Y') ?> VIZZY. All rights reserved.
</footer>

<script>
document.addEventListener("DOMContentLoaded", function () {

    const themeToggle = document.getElementById("themeToggle");
    const themeText = document.getElementById("themeText");

    // Load saved theme
    let savedTheme = localStorage.getItem("vizzy-theme") || "light";

    // Apply theme
    function applyTheme(theme) {

        document.body.setAttribute("data-theme", theme);

        // Update toggle position
        if (themeToggle) {
            themeToggle.checked = (theme === "dark");
        }

        // Update label
        if (themeText) {
            themeText.textContent =
                theme === "dark" ? "Light Mode" : "Dark Mode";
        }

        // Remember user's selection
        localStorage.setItem("vizzy-theme", theme);
    }

    // Apply saved theme when website opens
    applyTheme(savedTheme);

    // Toggle between dark and light
    if (themeToggle) {

        themeToggle.addEventListener("change", function () {

            if (this.checked) {
                applyTheme("dark");
            } else {
                applyTheme("light");
            }

        });

    }

});
</script>

</body>
</html>
