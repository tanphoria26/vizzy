
<?php
$pageTitle = $pageTitle ?? APP_NAME;
$currentPage = basename($_SERVER['PHP_SELF']);
?>

<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">

    <title><?= e($pageTitle) ?> | VIZZY</title>

    <link rel="stylesheet" href="style.css">
    <link rel="stylesheet" href="analytics.css">

<style>

/* =========================================
   VIZZY STANDARD SIDEBAR
========================================= */

.analytics-sidebar {
    position: fixed !important;
    top: 0 !important;
    left: 0 !important;
    width: 292px !important;
    height: 100vh !important;
    padding: 30px 24px !important;
    box-sizing: border-box !important;
    display: flex !important;
    flex-direction: column !important;
    background: #ffffff !important;
    border-right: 1px solid #f0e9ed !important;
    overflow-y: auto !important;
    z-index: 99999 !important;
    font-family: 'DM Sans', sans-serif;
}

.analytics-sidebar::-webkit-scrollbar {
    width: 4px;
}

.analytics-sidebar::-webkit-scrollbar-thumb {
    background: #ead5df;
    border-radius: 10px;
}

/* =========================================
   VIZZY LOGO
========================================= */

.analytics-brand {
    display: flex !important;
    align-items: center !important;
    justify-content: flex-start !important;
    width: 100% !important;
    min-height: 100px !important;
    padding: 0 0 22px 8px !important;
    margin: 0 0 35px 0 !important;
    box-sizing: border-box !important;
    border-bottom: 1px solid #f2e8ed !important;
    text-decoration: none !important;
    flex-shrink: 0 !important;
}

.analytics-brand img {
    display: block !important;
    width: 195px !important;
    height: 85px !important;
    object-fit: contain !important;
    object-position: left center !important;
}

@media (max-width: 768px) {
    .analytics-brand {
        min-height: 85px !important;
        margin-bottom: 25px !important;
    }

    .analytics-brand img {
        width: 155px !important;
        height: 70px !important;
    }
}

/* SECTION LABEL */

.analytics-nav-label {
    margin: 0 0 16px 15px !important;
    color: #aaa0a5 !important;
    font-size: 10px !important;
    font-weight: 800 !important;
    letter-spacing: 2px !important;
    text-transform: uppercase !important;
}

.analytics-account-label {
    margin-top: 24px !important;
}

/* NAVIGATION */

.analytics-nav-link {
    display: flex !important;
    align-items: center !important;
    gap: 16px !important;
    width: 100% !important;
    min-height: 46px !important;
    padding: 12px 17px !important;
    margin-bottom: 7px !important;
    box-sizing: border-box !important;
    border-radius: 12px !important;
    background: transparent !important;
    color: #756970 !important;
    font-size: 13px !important;
    font-weight: 600 !important;
    text-decoration: none !important;
    transition: all 0.25s ease !important;
}

.analytics-nav-icon {
    display: flex !important;
    align-items: center !important;
    justify-content: center !important;
    width: 19px !important;
    min-width: 19px !important;
    font-size: 17px !important;
    color: #8c7d85 !important;
}

.analytics-nav-link:hover {
    background: #fff5f8 !important;
    color: #9f2457 !important;
    transform: translateX(3px);
}

.analytics-nav-link:hover .analytics-nav-icon {
    color: #9f2457 !important;
}

.analytics-nav-link.active {
    background: #fff0f5 !important;
    color: #9f2457 !important;
    font-weight: 700 !important;
    box-shadow: 0 3px 10px rgba(159, 36, 87, 0.04);
}

.analytics-nav-link.active .analytics-nav-icon {
    color: #9f2457 !important;
}

/* HELP CARD */

.analytics-sidebar-help {
    margin-top: auto !important;
    padding: 19px !important;
    background: #fffafb !important;
    border: 1px solid #eadde3 !important;
    border-radius: 17px !important;
    box-shadow: 0 3px 12px rgba(80, 30, 50, 0.04) !important;
}

.analytics-sidebar-help strong {
    display: block !important;
    margin-bottom: 12px !important;
    color: #382631 !important;
    font-size: 14px !important;
    font-weight: 700 !important;
}

.analytics-sidebar-help p {
    margin: 0 0 13px !important;
    color: #92838b !important;
    font-size: 12px !important;
    line-height: 1.7 !important;
}

.analytics-sidebar-help a {
    color: #9f2457 !important;
    font-size: 12px !important;
    font-weight: 700 !important;
    text-decoration: none !important;
}

.analytics-sidebar-help a:hover {
    color: #76183f !important;
}

/* MAIN CONTENT */

.container {
    margin-left: 292px !important;
    width: calc(100% - 292px) !important;
    max-width: none !important;
    box-sizing: border-box !important;
}

/* RESPONSIVE */

@media (max-width: 768px) {
    .analytics-sidebar {
        width: 220px !important;
        padding: 25px 15px !important;
    }

    .analytics-brand img {
        width: 130px !important;
    }

    .analytics-nav-link {
        padding: 12px !important;
        font-size: 12px !important;
    }

    .container {
        margin-left: 220px !important;
        width: calc(100% - 220px) !important;
    }
}

/* ==========================================
   DARK MODE SIDEBAR
========================================== */

body[data-theme="dark"] .analytics-sidebar {
    background: #211d25 !important;
    border-right-color: #403541 !important;
}

body[data-theme="dark"] .analytics-brand {
    border-bottom-color: #403541 !important;
}

body[data-theme="dark"] .analytics-nav-label {
    color: #a99aa5 !important;
}

body[data-theme="dark"] .analytics-nav-link {
    color: #c8bdc5 !important;
}

body[data-theme="dark"] .analytics-nav-icon {
    color: #c8a9ba !important;
}

body[data-theme="dark"] .analytics-nav-link:hover {
    background: #39303b !important;
    color: #f5a5c6 !important;
}

body[data-theme="dark"] .analytics-nav-link.active {
    background: #493342 !important;
    color: #f5a5c6 !important;
}

body[data-theme="dark"] .analytics-sidebar-help {
    background: #302832 !important;
    border-color: #51404f !important;
}

body[data-theme="dark"] .analytics-sidebar-help strong {
    color: #f5edf2 !important;
}

body[data-theme="dark"] .analytics-sidebar-help p {
    color: #b5a7b1 !important;
}



/* THEME SWITCH POSITION */

.theme-switch-container {
    display: flex !important;
    align-items: center !important;
    justify-content: space-between !important;
    width: 100% !important;
    box-sizing: border-box !important;
    padding: 12px 15px !important;
    margin: -18px 0 22px !important;
    background: #fff0f5 !important;
    border: 1px solid #f0dce6 !important;
    border-radius: 12px !important;
    color: #9f2457 !important;
    font-size: 13px !important;
    font-weight: 700 !important;
}

.theme-switch {
    position: relative !important;
    display: inline-block !important;
    width: 48px !important;
    height: 26px !important;
    min-width: 48px !important;
    margin: 0 !important;
    cursor: pointer !important;
}

/* Hide the original checkbox completely */

.theme-switch input[type="checkbox"] {
    position: absolute !important;
    opacity: 0 !important;
    width: 1px !important;
    height: 1px !important;
    margin: 0 !important;
    padding: 0 !important;
    appearance: none !important;
}

/* Sliding background */

.theme-slider {
    position: absolute !important;
    inset: 0 !important;
    background: #c9bdc4 !important;
    border-radius: 30px !important;
    transition: 0.3s ease !important;
    cursor: pointer !important;
}

/* White sliding circle */

.theme-slider:before {
    content: "" !important;
    position: absolute !important;
    width: 20px !important;
    height: 20px !important;
    left: 3px !important;
    top: 3px !important;
    background: #ffffff !important;
    border-radius: 50% !important;
    transition: 0.3s ease !important;
}

/* When switched ON */

.theme-switch input:checked + .theme-slider {
    background: #bd6489 !important;
}

.theme-switch input:checked + .theme-slider:before {
    transform: translateX(22px) !important;
}


</style>
</head>

<body>

<?php if (!empty($_SESSION['user_id'])): ?>

    <!-- STANDARD VIZZY SIDEBAR -->

    <aside class="analytics-sidebar">

        <!-- VIZZY LOGO -->
        <a class="analytics-brand" href="dashboard.php">
            <img src="vizzy-logo.jpeg" alt="VIZZY">
        </a>

        <!-- THEME TOGGLE -->

<div class="theme-switch-container">
    <span id="themeText">Dark Mode</span>

    <label class="theme-switch">
        <input type="checkbox" id="themeToggle">
        <span class="theme-slider"></span>
    </label>
</div>

        <!-- WORKSPACE -->

        <div class="analytics-nav-label">WORKSPACE</div>

        <a href="dashboard.php"
           class="analytics-nav-link <?= $currentPage === 'dashboard.php' ? 'active' : '' ?>">
            <span class="analytics-nav-icon">⌂</span>
            Home
        </a>

        <a href="my_dashboards.php"
           class="analytics-nav-link <?= $currentPage === 'my_dashboards.php' ? 'active' : '' ?>">
            <span class="analytics-nav-icon">▦</span>
            My Dashboard
        </a>

        <a href="data_upload.php"
           class="analytics-nav-link <?= $currentPage === 'data_upload.php' ? 'active' : '' ?>">
            <span class="analytics-nav-icon">⇧</span>
            Upload Dataset
        </a>

        <a href="data_preparation.php"
           class="analytics-nav-link <?= $currentPage === 'data_preparation.php' ? 'active' : '' ?>">
            <span class="analytics-nav-icon">⚙</span>
            Data Preparation
        </a>

        <a href="create_dashboard.php"
           class="analytics-nav-link <?= $currentPage === 'create_dashboard.php' ? 'active' : '' ?>">
            <span class="analytics-nav-icon">✎</span>
            Create Dashboard
        </a>

        <a href="analytics.php"
           class="analytics-nav-link <?= $currentPage === 'analytics.php' ? 'active' : '' ?>">
            <span class="analytics-nav-icon">▥</span>
            Analytics
        </a>

        <!-- SHEETVIEW (NEW MENU) -->

        <a href="sheetview.php"
           class="analytics-nav-link <?= in_array($currentPage, ['sheetview.php', 'google_sheets.php', 'index.php', 'templates.php'], true) ? 'active' : '' ?>">
            <span class="analytics-nav-icon">▦</span>
            Google Sheets
        </a>

        <!-- ACCOUNT -->

        <div class="analytics-nav-label analytics-account-label">
            ACCOUNT
        </div>

        <a href="profile.php"
           class="analytics-nav-link <?= $currentPage === 'profile.php' ? 'active' : '' ?>">
            <span class="analytics-nav-icon">◎</span>
            My Profile
        </a>

        <a href="notifications.php"
           class="analytics-nav-link <?= $currentPage === 'notifications.php' ? 'active' : '' ?>">
            <span class="analytics-nav-icon">♧</span>
            Notifications
        </a>

        <a href="logout.php" class="analytics-nav-link">
            <span class="analytics-nav-icon">↗</span>
            Logout
        </a>

        

<!-- HELP CARD -->

        <!-- HELP CARD -->

        <div class="analytics-sidebar-help">
            <strong>Need a hand?</strong>
            <p>Build clear insights from your business data.</p>
            <a href="templates.php">Explore templates →</a>
        </div>

    </aside>

<?php else: ?>

    <!-- GUEST HEADER -->

    <header class="topbar">
        <a class="brand" href="login.php">
            <img src="vizzy-logo.webp" alt="VIZZY">
        </a>
    </header>

<?php endif; ?>

<!-- MAIN CONTENT -->

<main class="container">
