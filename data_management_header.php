
<?php
$pageTitle = $pageTitle ?? 'Data Preparation';
$currentPage = basename($_SERVER['PHP_SELF']);

$user = $user ?? require_login($pdo);


$navItems = [
    ['file' => 'dashboard.php', 'icon' => '⌂', 'label' => 'Home'],
    ['file' => 'my_dashboards.php', 'icon' => '▦', 'label' => 'My Dashboards'],
    ['file' => 'create_dashboard.php', 'icon' => '✎', 'label' => 'Dashboard Builder'],
    ['file' => 'analytics.php', 'icon' => '▥', 'label' => 'Analytics'],
    ['file' => 'templates.php', 'icon' => '▧', 'label' => 'Templates'],
    ['file' => 'data_upload.php', 'icon' => '⇧', 'label' => 'Upload Dataset'],
    ['file' => 'data_preparation.php', 'icon' => '⚙', 'label' => 'Data Preparation'],
];

?>

<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= e($pageTitle) ?> | VIZZY</title>

    <!-- Sama seperti susunan CSS dashboard.php -->
    <link rel="stylesheet" href="style.css">
    <link rel="stylesheet" href="assets/dashboard.css">
    <style>
        .analytics-sidebar{position:fixed!important;top:0!important;left:0!important;width:292px!important;height:100vh!important;padding:30px 24px!important;box-sizing:border-box!important;display:flex!important;flex-direction:column!important;background:#fff!important;border-right:1px solid #f0e9ed!important;overflow-y:auto!important;z-index:99999!important}
        .analytics-brand{display:flex!important;align-items:center!important;width:100%!important;min-height:100px!important;padding:0 0 22px 8px!important;margin:0 0 35px!important;border-bottom:1px solid #f2e8ed!important}
        .analytics-brand img{display:block!important;width:195px!important;height:85px!important;object-fit:contain!important}
        .analytics-nav-label{margin:0 0 16px 15px!important;color:#aaa0a5!important;font-size:10px!important;font-weight:800!important;letter-spacing:2px!important;text-transform:uppercase!important}
        .analytics-account-label{margin-top:24px!important}
        .analytics-nav-link{display:flex!important;align-items:center!important;gap:16px!important;width:100%!important;min-height:46px!important;padding:12px 17px!important;margin-bottom:7px!important;border-radius:12px!important;color:#756970!important;font-size:13px!important;font-weight:600!important;text-decoration:none!important}
        .analytics-nav-icon{display:flex!important;align-items:center!important;justify-content:center!important;width:19px!important;min-width:19px!important;color:#8c7d85!important}
        .analytics-nav-link:hover,.analytics-nav-link.active{background:#fff0f5!important;color:#9f2457!important}
        .analytics-nav-link.active{font-weight:700!important}
        .analytics-nav-link.active .analytics-nav-icon{color:#9f2457!important}
        .analytics-sidebar-help{margin-top:auto!important;padding:19px!important;background:#fffafb!important;border:1px solid #eadde3!important;border-radius:17px!important}
        .analytics-sidebar-help strong{display:block!important;margin-bottom:12px!important;color:#382631!important;font-size:14px!important}
        .analytics-sidebar-help p{margin:0 0 13px!important;color:#92838b!important;font-size:12px!important;line-height:1.7!important}
        .analytics-sidebar-help a{color:#9f2457!important;font-size:12px!important;font-weight:700!important}
        .vizzy-shell>.dash-main{margin-left:292px!important;width:calc(100% - 292px)!important}
        @media(max-width:768px){.analytics-sidebar{width:220px!important;padding:25px 15px!important}.analytics-brand{min-height:85px!important;margin-bottom:25px!important}.analytics-brand img{width:130px!important;height:70px!important}.vizzy-shell>.dash-main{margin-left:220px!important;width:calc(100% - 220px)!important}}
    </style>
</head>
<body>

<div class="vizzy-shell">
    <aside class="analytics-sidebar" aria-label="Main navigation">
        <a class="analytics-brand" href="dashboard.php"><img src="vizzy-logo.jpeg" alt="VIZZY"></a>
        <div class="analytics-nav-label">WORKSPACE</div>
        <a class="analytics-nav-link <?= $currentPage === 'dashboard.php' ? 'active' : '' ?>" href="dashboard.php"><span class="analytics-nav-icon">⌂</span>Home</a>
        <a class="analytics-nav-link <?= $currentPage === 'my_dashboards.php' ? 'active' : '' ?>" href="my_dashboards.php"><span class="analytics-nav-icon">▦</span>My Dashboard</a>
        <a class="analytics-nav-link <?= $currentPage === 'data_upload.php' ? 'active' : '' ?>" href="data_upload.php"><span class="analytics-nav-icon">⇧</span>Upload Dataset</a>
        <a class="analytics-nav-link <?= $currentPage === 'data_preparation.php' ? 'active' : '' ?>" href="data_preparation.php"><span class="analytics-nav-icon">⚙</span>Data Preparation</a>
        <a class="analytics-nav-link <?= $currentPage === 'create_dashboard.php' ? 'active' : '' ?>" href="create_dashboard.php"><span class="analytics-nav-icon">✎</span>Create Dashboard</a>
        <a class="analytics-nav-link <?= $currentPage === 'analytics.php' ? 'active' : '' ?>" href="analytics.php"><span class="analytics-nav-icon">▥</span>Analytics</a>
        <a class="analytics-nav-link <?= in_array($currentPage, ['sheetview.php', 'google_sheets.php', 'index.php', 'templates.php'], true) ? 'active' : '' ?>" href="sheetview.php"><span class="analytics-nav-icon">▦</span>Google Sheets</a>
        <div class="analytics-nav-label analytics-account-label">ACCOUNT</div>
        <a class="analytics-nav-link" href="profile.php"><span class="analytics-nav-icon">◎</span>My Profile</a>
        <a class="analytics-nav-link" href="notifications.php"><span class="analytics-nav-icon">♧</span>Notifications</a>
        <a class="analytics-nav-link" href="logout.php"><span class="analytics-nav-icon">↗</span>Logout</a>
        <div class="analytics-sidebar-help"><strong>Need a hand?</strong><p>Build clear insights from your business data.</p><a href="templates.php">Explore templates →</a></div>
    </aside>

    <main class="dash-main">

        <div class="dash-topline">
            <div>
                <span class="crumb">
    WORKSPACE / <?= strtoupper(e($pageTitle)) ?>
</span>
                <h1><?= e($pageTitle) ?></h1>
                <p class="subheading">
                    Clean, organize and prepare your datasets for better insights.
                </p>
            </div>
        </div>
