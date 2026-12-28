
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
    <link rel="stylesheet" href="style.css">
<link rel="stylesheet" href="analytics.css">


<style>

/* =========================================
   VIZZY ANALYTICS SIDEBAR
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

/* SIDEBAR SCROLLBAR */

.analytics-sidebar::-webkit-scrollbar {
    width: 4px;
}

.analytics-sidebar::-webkit-scrollbar-thumb {
    background: #ead5df;
    border-radius: 10px;
}

/* =========================================
   LOGO
========================================= */

.analytics-brand {
    display: flex !important;
    align-items: center !important;

    margin: 5px 0 58px 15px !important;

    text-decoration: none !important;
}

.analytics-brand img {
    width: 155px !important;
    height: auto !important;
    object-fit: contain !important;
}

/* =========================================
   SECTION LABEL
========================================= */

.analytics-nav-label {
    margin: 0 0 16px 15px !important;

    color: #aaa0a5 !important;

    font-size: 10px !important;
    font-weight: 800 !important;
    letter-spacing: 2px !important;
    text-transform: uppercase !important;
}

/* ACCOUNT LABEL */

.analytics-sidebar .analytics-nav-label:nth-of-type(2) {
    margin-top: 24px !important;
}

/* =========================================
   NAVIGATION LINKS
========================================= */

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

/* ICON */

.analytics-nav-icon {
    display: flex !important;
    align-items: center !important;
    justify-content: center !important;

    width: 19px !important;
    min-width: 19px !important;

    font-size: 17px !important;
    color: #8c7d85 !important;
}

/* HOVER */

.analytics-nav-link:hover {
    background: #fff5f8 !important;
    color: #9f2457 !important;

    transform: translateX(3px);
}

.analytics-nav-link:hover .analytics-nav-icon {
    color: #9f2457 !important;
}

/* ACTIVE */

.analytics-nav-link.active {
    background: #fff0f5 !important;
    color: #9f2457 !important;

    font-weight: 700 !important;

    box-shadow: 0 3px 10px rgba(159, 36, 87, 0.04);
}

.analytics-nav-link.active .analytics-nav-icon {
    color: #9f2457 !important;
}

/* =========================================
   HELP CARD
========================================= */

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

/* =========================================
   MAIN CONTENT
========================================= */

.container {
    margin-left: 292px !important;

    width: calc(100% - 292px) !important;
    max-width: none !important;

    box-sizing: border-box !important;
}

.analytics-page {
    padding: 35px 40px 50px !important;
}

/* =========================================
   RESPONSIVE
========================================= */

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

    .analytics-page {
        padding: 25px 20px !important;
    }
}

</style>


</head>

<body>

<?php if (!empty($_SESSION['user_id'])): ?>

    <!-- SIDEBAR NAVIGATION -->
    <aside class="analytics-sidebar">

        <!-- ORIGINAL VIZZY LOGO -->
        <a class="analytics-brand" href="dashboard.php">
            <img src="vizzy-logo.webp" alt="VIZZY">
        </a>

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
            My Dashboards
        </a>

        <a href="create_dashboard.php"
           class="analytics-nav-link <?= $currentPage === 'create_dashboard.php' ? 'active' : '' ?>">
            <span class="analytics-nav-icon">▦</span>
            Create Dashboard
        </a>


        <a href="analytics.php"
           class="analytics-nav-link <?= $currentPage === 'analytics.php' ? 'active' : '' ?>">
            <span class="analytics-nav-icon">▥</span>
            Analytics
        </a>

        <a href="templates.php"
           class="analytics-nav-link <?= $currentPage === 'templates.php' ? 'active' : '' ?>">
            <span class="analytics-nav-icon">▧</span>
            Templates
        </a>

        <a href="data_upload.php"
           class="analytics-nav-link <?= $currentPage === 'data_upload.php' ? 'active' : '' ?>">
            <span class="analytics-nav-icon">⇧</span>
            Upload Dataset
        </a>

        <a href="data_preparation.php"
           class="analytics-nav-link <?= $currentPage === 'data_preparation.php' ? 'active' : '' ?>">
            <span class="analytics-nav-icon">▦</span>
            Data Preparation
        </a>

        <a href="analytics_download.php"
           class="analytics-nav-link <?= $currentPage === 'analytics_download.php' ? 'active' : '' ?>">
            <span class="analytics-nav-icon">⇩</span>
            Download Data
        </a>

        <a href="analytics_share.php"
           class="analytics-nav-link <?= $currentPage === 'analytics_share.php' ? 'active' : '' ?>">
            <span class="analytics-nav-icon">↗</span>
            Share Dashboard
        </a>

        <!-- ACCOUNT -->
        <div class="analytics-nav-label">ACCOUNT</div>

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
        <div class="analytics-sidebar-help">
            <strong>Need a hand?</strong>
            <p>Build clear insights from your business data.</p>
            <a href="templates.php">Explore templates →</a>
        </div>

    </aside>

<?php else: ?>

    <!-- LOGO FOR GUEST -->
    <header class="topbar">
        <a class="brand" href="login.php">
            <img src="vizzy-logo.webp" alt="VIZZY">
        </a>
    </header>

<?php endif; ?>

<!-- MAIN CONTENT -->
<main class="container">
