
<?php
require_once 'config.php';

$user = require_login($pdo);
$pageTitle = 'Home';

$stats = [
    'dashboards' => 0,
    'datasets' => 0,
    'favorites' => 0
];

// DASHBOARD STATISTICS
$stmt = $pdo->prepare(
    'SELECT COUNT(*) FROM dashboards
     WHERE user_id = ? AND deleted_at IS NULL'
);
$stmt->execute([$user['id']]);
$stats['dashboards'] = (int)$stmt->fetchColumn();

// DATASET STATISTICS
$stmt = $pdo->prepare(
    'SELECT COUNT(*) FROM datasets WHERE user_id = ?'
);
$stmt->execute([$user['id']]);
$stats['datasets'] = (int)$stmt->fetchColumn();

// FAVOURITE DASHBOARDS
$stmt = $pdo->prepare(
    'SELECT COUNT(*) FROM dashboards
     WHERE user_id = ?
     AND is_favorite = 1
     AND deleted_at IS NULL'
);
$stmt->execute([$user['id']]);
$stats['favorites'] = (int)$stmt->fetchColumn();

// RECENT DASHBOARDS
$stmt = $pdo->prepare(
    'SELECT id, title, template_key, updated_at, is_favorite
     FROM dashboards
     WHERE user_id = ? AND deleted_at IS NULL
     ORDER BY updated_at DESC
     LIMIT 4'
);
$stmt->execute([$user['id']]);
$recentDashboards = $stmt->fetchAll(PDO::FETCH_ASSOC);

// RECENT DATASETS
// Use actual database column names.
$stmt = $pdo->prepare(
    'SELECT id, file_name, data_type, source_type,
            row_count, created_at
     FROM datasets
     WHERE user_id = ?
     ORDER BY created_at DESC
     LIMIT 4'
);
$stmt->execute([$user['id']]);
$recentDatasets = $stmt->fetchAll(PDO::FETCH_ASSOC);

require 'partials_header.php';
?>

<link rel="stylesheet" href="assets/dashboard.css">

<div class="vizzy-shell">

    
<?php
$currentPage = basename($_SERVER['PHP_SELF']);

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

    <a class="side-link <?= $currentPage === 'profile.php' ? 'active' : '' ?>" href="profile.php">
        <span>◎</span> My Profile
    </a>

    <a class="side-link <?= $currentPage === 'notifications.php' ? 'active' : '' ?>" href="notifications.php">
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
                <span class="crumb">WORKSPACE / HOME</span>

                <h1>
                    Good day, <?= e($user['name']) ?> 👋
                </h1>

                <p class="subheading">
                    Here’s what’s happening with your analytics workspace.
                </p>
            </div>

            <div class="top-actions">

                <a class="btn-outline" href="data_upload.php">
                    ⇧ Upload dataset
                </a>

                <a class="btn-outline" href="templates.php">
                    Browse templates
                </a>

                <a class="btn-primary" href="my_dashboards.php">
                    ＋ New dashboard
                </a>

            </div>

        </div>

        <?php show_flash(); ?>

        <!-- WELCOME SECTION -->

        <section class="welcome-strip">

            <div>

                <span class="eyebrow">
                    YOUR ANALYTICS WORKSPACE
                </span>

                <h2>Turn your data into decisions.</h2>

                <p>
                    Bring your sales records, product performance
                    and revenue data together in one place.
                </p>

                <a class="welcome-link" href="templates.php">
                    Start with a template <span>→</span>
                </a>

            </div>

            <div class="welcome-art">

                <div class="art-circle"></div>

                <div class="art-card">

                    <span>Revenue overview</span>

                    <strong>RM 48,290</strong>

                    <small>↗ 12.8% this month</small>

                    <div class="art-bars">
                        <i></i>
                        <i></i>
                        <i></i>
                        <i></i>
                        <i></i>
                        <i></i>
                        <i></i>
                    </div>

                </div>

            </div>

        </section>

        <!-- KPI STATISTICS -->

        <section class="kpi-grid">

            <article class="kpi-card">

                <div class="kpi-head">
                    <span>Total dashboards</span>
                    <span class="kpi-icon">▦</span>
                </div>

                <strong>
                    <?= number_format($stats['dashboards']) ?>
                </strong>

                <small>Your saved analytics views</small>

            </article>

            <article class="kpi-card">

                <div class="kpi-head">
                    <span>Uploaded datasets</span>
                    <span class="kpi-icon pink">⇧</span>
                </div>

                <strong>
                    <?= number_format($stats['datasets']) ?>
                </strong>

                <small>Files in your workspace</small>

            </article>

            <article class="kpi-card">

                <div class="kpi-head">
                    <span>Favourites</span>
                    <span class="kpi-icon gold">☆</span>
                </div>

                <strong>
                    <?= number_format($stats['favorites']) ?>
                </strong>

                <small>Dashboards marked important</small>

            </article>

            <article class="kpi-card">

                <div class="kpi-head">
                    <span>Workspace status</span>
                    <span class="kpi-icon green">✓</span>
                </div>

                <strong class="status-value">Ready</strong>

                <small>Your workspace is available</small>

            </article>

        </section>

        <!-- RECENT DASHBOARDS -->

        <section class="section-block">

            <div class="section-title">

                <div>
                    <h2>Recent dashboards</h2>
                    <p>Pick up where you left off.</p>
                </div>

                <a href="my_dashboards.php" class="text-link">
                    View all dashboards →
                </a>

            </div>

            <?php if ($recentDashboards): ?>

                <div class="recent-grid">

                    <?php foreach ($recentDashboards as $d): ?>

                        <a class="recent-card" href="my_dashboards.php">

                            <div class="recent-preview <?= e($d['template_key']) ?>">

                                <div class="preview-bars">
                                    <i></i>
                                    <i></i>
                                    <i></i>
                                    <i></i>
                                    <i></i>
                                    <i></i>
                                </div>

                                <div class="preview-donut"></div>

                            </div>

                            <div class="recent-meta">

                                <div>

                                    <strong>
                                        <?= e($d['title']) ?>
                                    </strong>

                                    <small>
                                        Updated
                                        <?= date('d M Y', strtotime($d['updated_at'])) ?>
                                    </small>

                                </div>

                                <span>↗</span>

                            </div>

                        </a>

                    <?php endforeach; ?>

                </div>

            <?php else: ?>

                <div class="empty-panel">

                    <div class="empty-symbol">▦</div>

                    <strong>No dashboards yet</strong>

                    <p>
                        Create your first dashboard or choose
                        a ready-made template.
                    </p>

                    <a class="btn-primary" href="templates.php">
                        Explore templates
                    </a>

                </div>

            <?php endif; ?>

        </section>

        <!-- RECENT DATASETS -->

        <section class="section-block">

            <div class="section-title">

                <div>
                    <h2>Recent datasets</h2>
                    <p>Your latest uploaded business data.</p>
                </div>

                <a href="data_upload.php" class="text-link">
                    Manage datasets →
                </a>

            </div>

            <div class="dataset-panel">

                <?php if ($recentDatasets): ?>

                    <?php foreach ($recentDatasets as $ds): ?>

                        <?php
                        $extension = strtolower(
                            pathinfo($ds['file_name'], PATHINFO_EXTENSION)
                        );
                        ?>

                        <div class="dataset-row">

                            <div class="file-icon">
                                <?= strtoupper(e($extension ?: 'FILE')) ?>
                            </div>

                            <div class="dataset-info">

                                <strong>
                                    <?= e($ds['file_name']) ?>
                                </strong>

                                <small>
                                    <?= number_format((int)$ds['row_count']) ?>
                                    records
                                </small>

                            </div>

                            <time>
                                <?= date('d M Y', strtotime($ds['created_at'])) ?>
                            </time>

                        </div>

                    <?php endforeach; ?>

                <?php else: ?>

                    <div class="empty-inline">

                        No datasets uploaded yet.
                        Your sales records, product sales and monthly
                        revenue files will appear here.

                    </div>

                <?php endif; ?>

            </div>

        </section>

    </main>

</div>

<?php require 'partials_footer.php'; ?>
