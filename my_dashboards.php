
<?php
require_once 'config.php';

$user = require_login($pdo);
$pageTitle = 'My Dashboards';

$stmt = $pdo->prepare("
    SELECT id, title, description, template_key, is_favorite,
           created_at, updated_at
    FROM dashboards
    WHERE user_id = ? AND deleted_at IS NULL
    ORDER BY updated_at DESC
");

$stmt->execute([$user['id']]);
$dashboards = $stmt->fetchAll();

require 'partials_header.php';
?>

<link rel="stylesheet" href="assets/dashboard.css">

<style>
/* REMOVE LEFT SIDEBAR AND USE FULL WIDTH */

.vizzy-shell.no-side-nav {
    display: block !important;
    width: 100% !important;
    max-width: none !important;
    min-height: 100vh;
}

.vizzy-shell.no-side-nav .dash-main {
    display: block !important;
    width: 100% !important;
    max-width: none !important;
    margin-left: 0 !important;
    grid-column: 1 / -1 !important;
    box-sizing: border-box;
}

/* DELETE BUTTON */

.delete-dashboard-form {
    display: inline-flex;
    margin: 0;
}

.delete-dashboard-button {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 5px;
    padding: 7px 12px;
    border: 1px solid #f0c6d4;
    border-radius: 7px;
    background: #fff5f7;
    color: #b42350;
    font-size: 12px;
    font-weight: 700;
    cursor: pointer;
    transition: .2s ease;
}

.delete-dashboard-button:hover {
    background: #b42350;
    border-color: #b42350;
    color: #fff;
}

/* ACTION MENU */

.action-menu {
    display: none;
}

.action-menu.show {
    display: block;
}

/* RESPONSIVE */

@media (max-width: 768px) {
    .vizzy-shell.no-side-nav .dash-main {
        width: 100% !important;
        padding-left: 18px;
        padding-right: 18px;
    }
}

@media (max-width: 550px) {
    .manage-card-footer {
        flex-wrap: wrap;
        gap: 12px;
    }

    .card-actions {
        flex-wrap: wrap;
        gap: 8px;
    }
}
</style>

<div class="vizzy-shell no-side-nav">

    <main class="dash-main">

        <!-- PAGE HEADER -->

        <div class="dash-topline">

            <div>
                <span class="crumb">WORKSPACE / DASHBOARDS</span>

                <h1>My Dashboards</h1>

                <p class="subheading">
                    Organise, access and manage all your dashboards.
                </p>
            </div>

            <div class="top-actions">
                <a class="btn-primary" href="templates.php">
                    ＋ Create dashboard
                </a>
            </div>

        </div>

        <?php show_flash(); ?>

        <!-- SEARCH AND SORT TOOLBAR -->

        <div class="manage-toolbar">

            <div class="search-wrap">
                <span>⌕</span>

                <input
                    id="dashboardSearch"
                    type="search"
                    placeholder="Search dashboards..."
                >
            </div>

            <select id="dashboardSort" aria-label="Sort dashboards">
                <option value="recent">Recently updated</option>
                <option value="oldest">Oldest first</option>
                <option value="az">Name: A to Z</option>
                <option value="za">Name: Z to A</option>
                <option value="favorites">Favourites first</option>
            </select>

            <span class="result-count" id="resultCount">
                <?= count($dashboards) ?> dashboards
            </span>

        </div>

        <!-- DASHBOARD CARDS -->

        <?php if ($dashboards): ?>

            <div class="dashboard-card-grid" id="dashboardGrid">

                <?php foreach ($dashboards as $d): ?>

                    <article
                        class="manage-card"
                        data-title="<?= e(strtolower($d['title'])) ?>"
                        data-date="<?= strtotime($d['updated_at']) ?>"
                        data-favorite="<?= (int)$d['is_favorite'] ?>"
                    >

                        <!-- DASHBOARD PREVIEW -->

                        <div class="manage-preview <?= e($d['template_key']) ?>">

                            <div class="mock-kpis">
                                <i></i>
                                <i></i>
                                <i></i>
                            </div>

                            <div class="mock-chart">
                                <span></span>
                                <span></span>
                                <span></span>
                                <span></span>
                                <span></span>
                                <span></span>
                                <span></span>
                            </div>

                            <div class="mock-pie"></div>

                        </div>

                        <!-- CARD BODY -->

                        <div class="manage-card-body">

                            <div class="manage-card-heading">

                                <div>
                                    <h3><?= e($d['title']) ?></h3>

                                    <p>
                                        <?= e($d['description'] ?: 'Business analytics dashboard') ?>
                                    </p>
                                </div>

                                <!-- FAVOURITE -->

                                <form method="post" action="dashboard_actions.php">

                                    <input
                                        type="hidden"
                                        name="csrf_token"
                                        value="<?= e(csrf_token()) ?>"
                                    >

                                    <input
                                        type="hidden"
                                        name="action"
                                        value="favorite"
                                    >

                                    <input
                                        type="hidden"
                                        name="id"
                                        value="<?= (int)$d['id'] ?>"
                                    >

                                    <button
                                        class="star-button <?= $d['is_favorite'] ? 'is-favorite' : '' ?>"
                                        title="Toggle favourite"
                                        aria-label="Toggle favourite"
                                    >★</button>

                                </form>

                            </div>

                            <!-- CARD FOOTER -->

                            <div class="manage-card-footer">

                                <small>
                                    Updated
                                    <?= date('d M Y', strtotime($d['updated_at'])) ?>
                                </small>

                                <div class="card-actions">

                                    <a
                                        href="dashboard_view.php?id=<?= (int)$d['id'] ?>"
                                        class="open-link"
                                    >Open</a>

                                    <a
                                        href="dashboard_customize.php?id=<?= (int)$d['id'] ?>"
                                        class="open-link"
                                    >Customize</a>

                                    <a
                                        href="download_dashboard.php?id=<?= (int)$d['id'] ?>&format=html"
                                        class="open-link"
                                    >Download HTML</a>

                                    <a
                                        href="download_dashboard.php?id=<?= (int)$d['id'] ?>&format=pdf"
                                        class="open-link"
                                        target="_blank"
                                    >Download PDF</a>

                                    <!-- DIRECT DELETE BUTTON -->

                                    <form
                                        method="post"
                                        action="dashboard_actions.php"
                                        class="delete-dashboard-form"
                                        onsubmit="return confirm('Are you sure you want to move this dashboard to Recycle Bin?');"
                                    >

                                        <input
                                            type="hidden"
                                            name="csrf_token"
                                            value="<?= e(csrf_token()) ?>"
                                        >

                                        <input
                                            type="hidden"
                                            name="action"
                                            value="delete"
                                        >

                                        <input
                                            type="hidden"
                                            name="id"
                                            value="<?= (int)$d['id'] ?>"
                                        >

                                        <button
                                            type="submit"
                                            class="delete-dashboard-button"
                                            title="Move dashboard to Recycle Bin"
                                        >
                                            🗑 Delete
                                        </button>

                                    </form>

                                    <!-- MORE ACTIONS -->

                                    <button
                                        type="button"
                                        class="more-button"
                                        onclick="document.getElementById('menu-<?= (int)$d['id'] ?>').classList.toggle('show')"
                                    >•••</button>

                                    <div
                                        class="action-menu"
                                        id="menu-<?= (int)$d['id'] ?>"
                                    >

                                        <!-- RENAME -->

                                        <form
                                            method="post"
                                            action="dashboard_actions.php"
                                            class="rename-form"
                                        >

                                            <input
                                                type="hidden"
                                                name="csrf_token"
                                                value="<?= e(csrf_token()) ?>"
                                            >

                                            <input
                                                type="hidden"
                                                name="action"
                                                value="rename"
                                            >

                                            <input
                                                type="hidden"
                                                name="id"
                                                value="<?= (int)$d['id'] ?>"
                                            >

                                            <input
                                                name="title"
                                                required
                                                maxlength="150"
                                                value="<?= e($d['title']) ?>"
                                            >

                                            <button>Rename</button>

                                        </form>

                                        <!-- DUPLICATE -->

                                        <form
                                            method="post"
                                            action="dashboard_actions.php"
                                        >

                                            <input
                                                type="hidden"
                                                name="csrf_token"
                                                value="<?= e(csrf_token()) ?>"
                                            >

                                            <input
                                                type="hidden"
                                                name="action"
                                                value="duplicate"
                                            >

                                            <input
                                                type="hidden"
                                                name="id"
                                                value="<?= (int)$d['id'] ?>"
                                            >

                                            <button>Duplicate</button>

                                        </form>

                                    </div>

                                </div>

                            </div>

                        </div>

                    </article>

                <?php endforeach; ?>

            </div>

            <!-- NO SEARCH RESULTS -->

            <div class="empty-panel" id="noSearchResults" hidden>
                <strong>No matching dashboards</strong>
                <p>Try another search term or change the sorting.</p>
            </div>

        <?php else: ?>

            <!-- EMPTY DASHBOARD STATE -->

            <div class="empty-panel">

                <div class="empty-symbol">▦</div>

                <strong>Your dashboard space is empty</strong>

                <p>
                    Create a dashboard from a template to start
                    exploring your business data.
                </p>

                <a class="btn-primary" href="templates.php">
                    Browse templates
                </a>

            </div>

        <?php endif; ?>

    </main>

</div>

<script src="assets/dashboard.js"></script>

<?php require 'partials_footer.php'; ?>
