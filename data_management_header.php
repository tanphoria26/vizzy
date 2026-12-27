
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
</head>
<body>

<div class="vizzy-shell">
    <aside class="side-nav">

        <a class="side-brand" href="dashboard.php">
            VIZZY<span>.</span>
        </a>

        <div class="side-label">WORKSPACE</div>

        <?php foreach ($navItems as $item): ?>
            <a class="side-link <?= $currentPage === $item['file'] ? 'active' : '' ?>"
               href="<?= e($item['file']) ?>">
                <span><?= e($item['icon']) ?></span>
                <?= e($item['label']) ?>
            </a>
        <?php endforeach; ?>

        <div class="side-label">ACCOUNT</div>

        <a class="side-link <?= $currentPage === 'profile.php' ? 'active' : '' ?>"
           href="profile.php">
            <span>◎</span> My Profile
        </a>

        <a class="side-link <?= $currentPage === 'notifications.php' ? 'active' : '' ?>"
           href="notifications.php">
            <span>♧</span> Notifications
        </a>

        <a class="side-link" href="logout.php">
            <span>↗</span> Logout
        </a>

        <div class="side-help">
            <strong>Need a hand?</strong>
            <p>Build clear insights from your business data.</p>
            <a href="templates.php">Explore templates →</a>
        </div>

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
