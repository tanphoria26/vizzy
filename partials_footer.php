```php
</main>

<footer class="footer">
    © <?= date('Y') ?> VIZZY. All rights reserved.
</footer>

<script>
document.addEventListener("DOMContentLoaded", function () {

    const themeButton = document.getElementById("themeToggle");
    const themeIcon = document.getElementById("themeIcon");
    const themeText = document.getElementById("themeText");

    // Get previously saved theme
    let savedTheme = localStorage.getItem("vizzy-theme") || "light";

    // Apply theme
    function applyTheme(theme) {

        document.body.setAttribute("data-theme", theme);

        // Update button only if it exists
        if (themeIcon && themeText) {

            if (theme === "dark") {

                themeIcon.textContent = "☀️";
                themeText.textContent = "Light Mode";

            } else {

                themeIcon.textContent = "🌙";
                themeText.textContent = "Dark Mode";

            }

        }

        // Save selected theme
        localStorage.setItem("vizzy-theme", theme);
    }

    // Apply saved theme when page loads
    applyTheme(savedTheme);

    // Switch theme when button is clicked
    if (themeButton) {

        themeButton.addEventListener("click", function () {

            const currentTheme =
                document.body.getAttribute("data-theme");

            const newTheme =
                currentTheme === "dark" ? "light" : "dark";

            applyTheme(newTheme);

        });

    }

});
</script>

</body>
</html>
```