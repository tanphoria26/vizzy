
<?php
// ========================================
// GET LOGGED-IN USER INFORMATION
// ========================================

$currentUserName = 'User';

if (isset($_SESSION['user_id'])) {

    $stmt = $pdo->prepare("
        SELECT name
        FROM users
        WHERE id = ?
        LIMIT 1
    ");

    $stmt->execute([$_SESSION['user_id']]);

    $currentUser = $stmt->fetch();

    if ($currentUser && !empty($currentUser['name'])) {
        $currentUserName = $currentUser['name'];
    }
}

$currentUserInitial = strtoupper(substr($currentUserName, 0, 1));


// ========================================
// PAGE INFORMATION
// ========================================

$pageTitle = $pageTitle ?? 'Data Management';
$currentPage = basename($_SERVER['PHP_SELF']);

$navItems = [
    [
        'label' => 'Overview',
        'icon' => '⌂',
        'url' => 'dashboard.php',
        'pages' => ['dashboard.php']
    ],
    [
        'label' => 'Upload Dataset',
        'icon' => '⇧',
        'url' => 'data_upload.php',
        'pages' => ['data_upload.php']
    ],
    [
        'label' => 'Data Preparation',
        'icon' => '⚙',
        'url' => 'data_preparation.php',
        'pages' => ['data_preparation.php']
    ],
];

$isDataSection = in_array($currentPage, [
    'data_upload.php',
    'data_preparation.php',
    'dataset_preview.php',
    'export_dataset.php'
], true);
?>

<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">

    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title><?= e($pageTitle) ?> | VIZZY</title>

    <link rel="preconnect" href="https://fonts.googleapis.com">

    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>

    <link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700;800&family=Manrope:wght@500;600;700;800&display=swap" rel="stylesheet">

    <link rel="stylesheet" href="data_management.css">

    <script src="data_management.js" defer></script>

</head>

<body class="vizzy-app">

<div class="vizzy-layout">

    <!-- SIDEBAR -->

    <aside class="vizzy-sidebar" id="vizzySidebar">

        <div class="sidebar-brand">

            <a href="dashboard.php" class="vizzy-logo">
                VIZZY<span>.</span>
            </a>

            <div class="brand-caption">
                BUSINESS ANALYTICS
            </div>

            <button
                type="button"
                class="sidebar-close"
                id="sidebarClose"
                aria-label="Close navigation"
            >
                ×
            </button>

        </div>


        <!-- WORKSPACE -->

        <div class="sidebar-workspace">

            <div class="workspace-avatar">V</div>

            <div class="workspace-info">
                <strong>My Workspace</strong>
                <small>Personal workspace</small>
            </div>

            <span class="workspace-dots">•••</span>

        </div>


        <div class="sidebar-section-label">
            WORKSPACE
        </div>


        <!-- NAVIGATION -->

        <nav class="sidebar-nav">

            <?php foreach ($navItems as $item): ?>

                <?php
                $active = in_array(
                    $currentPage,
                    $item['pages'],
                    true
                );
                ?>

                <a
                    href="<?= e($item['url']) ?>"
                    class="sidebar-link <?= $active ? 'active' : '' ?>"
                >

                    <span class="sidebar-icon">
                        <?= e($item['icon']) ?>
                    </span>

                    <span>
                        <?= e($item['label']) ?>
                    </span>

                    <?php if ($active): ?>

                        <span class="active-indicator"></span>

                    <?php endif; ?>

                </a>

            <?php endforeach; ?>


            <div class="sidebar-divider"></div>


            <div class="sidebar-section-label">
                DATA TOOLS
            </div>


            <a
                href="data_upload.php"
                class="sidebar-link <?= $currentPage === 'data_upload.php' ? 'active' : '' ?>"
            >

                <span class="sidebar-icon">▤</span>

                <span>My Datasets</span>

            </a>


            <a
                href="data_preparation.php"
                class="sidebar-link <?= $currentPage === 'data_preparation.php' ? 'active' : '' ?>"
            >

                <span class="sidebar-icon">✣</span>

                <span>Clean & Prepare</span>

            </a>


            <a href="dashboard.php" class="sidebar-link">

                <span class="sidebar-icon">▥</span>

                <span>Dashboard Builder</span>

                <span class="coming-soon">↗</span>

            </a>

        </nav>


        <!-- SIDEBAR BOTTOM -->

        <div class="sidebar-bottom">

            <div class="sidebar-help">

                <div class="help-icon">✦</div>

                <strong>Need some help?</strong>

                <p>
                    Manage your data with confidence.
                </p>

            </div>


            <!-- USER PROFILE -->

            <a href="profile.php" class="sidebar-profile">

                <div class="profile-avatar">
                    <?= e($currentUserInitial) ?>
                </div>

                <div class="profile-info">

                    <strong>
                        <?= e($currentUserName) ?>
                    </strong>

                    <small>Account settings</small>

                </div>

                <span class="profile-arrow">›</span>

            </a>

        </div>

    </aside>


    <div class="sidebar-overlay" id="sidebarOverlay"></div>


    <!-- MAIN CONTENT -->

    <div class="vizzy-main">


        <!-- TOP NAVBAR -->

        <header class="vizzy-topbar">

            <div class="topbar-left">

                <button
                    type="button"
                    class="menu-toggle"
                    id="menuToggle"
                    aria-label="Open navigation"
                >
                    ☰
                </button>

                <div>

                    <div class="topbar-breadcrumb">
                        VIZZY <span>/</span> DATA MANAGEMENT
                    </div>

                    <h1 class="topbar-title">
                        <?= e($pageTitle) ?>
                    </h1>

                </div>

            </div>


            <div class="topbar-right">

                <a
                    href="notifications.php"
                    class="topbar-icon"
                    title="Notifications"
                >
                    ♡
                </a>


                <!-- USER ACCOUNT -->

                <a href="profile.php" class="topbar-user">

                    <div class="topbar-avatar">
                        <?= e($currentUserInitial) ?>
                    </div>

                    <span>
                        <?= e($currentUserName) ?>
                    </span>

                    <span class="user-chevron">⌄</span>

                </a>

            </div>

        </header>


        <!-- PAGE CONTENT -->

        <main class="vizzy-content">
