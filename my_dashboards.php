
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

<div class="vizzy-shell">

    <aside class="side-nav">
        <a class="side-brand" href="dashboard.php">VIZZY<span>.</span></a>

        <div class="side-label">WORKSPACE</div>
        <a class="side-link" href="dashboard.php"><span>⌂</span> Home</a>
        <a class="side-link active" href="my_dashboards.php"><span>▦</span> My Dashboards</a>
        <a class="side-link" href="templates.php"><span>▧</span> Templates</a>

        <div class="side-label">ACCOUNT</div>
        <a class="side-link" href="profile.php"><span>◎</span> My Profile</a>
        <a class="side-link" href="notifications.php"><span>♧</span> Notifications</a>
        <a class="side-link" href="logout.php"><span>↗</span> Logout</a>
    </aside>

    <main class="dash-main">

        <div class="dash-topline">
            <div>
                <span class="crumb">WORKSPACE / DASHBOARDS</span>
                <h1>My Dashboards</h1>
                <p class="subheading">Organise, access and manage all your dashboards.</p>
            </div>

            <a class="btn-primary" href="templates.php">＋ Create dashboard</a>
        </div>

        <?php show_flash(); ?>

        <div class="manage-toolbar">
            <div class="search-wrap">
                <span>⌕</span>
                <input id="dashboardSearch" type="search" placeholder="Search dashboards...">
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

        <?php if ($dashboards): ?>

            <div class="dashboard-card-grid" id="dashboardGrid">

                <?php foreach ($dashboards as $d): ?>

                    <article
                        class="manage-card"
                        data-title="<?= e(strtolower($d['title'])) ?>"
                        data-date="<?= strtotime($d['updated_at']) ?>"
                        data-favorite="<?= (int)$d['is_favorite'] ?>"
                    >

                        <div class="manage-preview <?= e($d['template_key']) ?>">
                            <div class="mock-kpis">
                                <i></i><i></i><i></i>
                            </div>

                            <div class="mock-chart">
                                <span></span><span></span><span></span>
                                <span></span><span></span><span></span><span></span>
                            </div>

                            <div class="mock-pie"></div>
                        </div>

                        <div class="manage-card-body">

                            <div class="manage-card-heading">
                                <div>
                                    <h3><?= e($d['title']) ?></h3>
                                    <p><?= e($d['description'] ?: 'Business analytics dashboard') ?></p>
                                </div>

                                <form method="post" action="dashboard_actions.php">
                                    <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                                    <input type="hidden" name="action" value="favorite">
                                    <input type="hidden" name="id" value="<?= (int)$d['id'] ?>">

                                    <button
                                        class="star-button <?= $d['is_favorite'] ? 'is-favorite' : '' ?>"
                                        title="Toggle favourite"
                                        aria-label="Toggle favourite"
                                    >★</button>
                                </form>
                            </div>

                            <div class="manage-card-footer">

                                <small>
                                    Updated <?= date('d M Y', strtotime($d['updated_at'])) ?>
                                </small>

                                <div class="card-actions">

                                    <a
                                        href="dashboard_view.php?id=<?= (int)$d['id'] ?>"
                                        class="open-link"
                                    >Open</a>

                                    <a
                                        href="download_dashboard.php?id=<?= (int)$d['id'] ?>&format=html"
                                        class="open-link"
                                    >Download HTML</a>

                                    <a
                                        href="download_dashboard.php?id=<?= (int)$d['id'] ?>&format=pdf"
                                        class="open-link"
                                        target="_blank"
                                    >Download PDF</a>

                                    <button
                                        type="button"
                                        class="more-button"
                                        onclick="document.getElementById('menu-<?= (int)$d['id'] ?>').classList.toggle('show')"
                                    >•••</button>

                                    <div class="action-menu" id="menu-<?= (int)$d['id'] ?>">

                                        <form method="post" action="dashboard_actions.php" class="rename-form">
                                            <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                                            <input type="hidden" name="action" value="rename">
                                            <input type="hidden" name="id" value="<?= (int)$d['id'] ?>">
                                            <input name="title" required maxlength="150" value="<?= e($d['title']) ?>">
                                            <button>Rename</button>
                                        </form>

                                        <form method="post" action="dashboard_actions.php">
                                            <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                                            <input type="hidden" name="action" value="duplicate">
                                            <input type="hidden" name="id" value="<?= (int)$d['id'] ?>">
                                            <button>Duplicate</button>
                                        </form>

                                        <form method="post" action="dashboard_actions.php"
                                              onsubmit="return confirm('Move this dashboard to Recycle Bin?');">
                                            <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                                            <input type="hidden" name="action" value="delete">
                                            <input type="hidden" name="id" value="<?= (int)$d['id'] ?>">
                                            <button class="danger-action">Move to Recycle Bin</button>
                                        </form>

                                    </div>
                                </div>
                            </div>
                        </div>
                    </article>

                <?php endforeach; ?>

            </div>

            <div class="empty-panel" id="noSearchResults" hidden>
                <strong>No matching dashboards</strong>
                <p>Try another search term or change the sorting.</p>
            </div>

        <?php else: ?>

            <div class="empty-panel">
                <div class="empty-symbol">▦</div>
                <strong>Your dashboard space is empty</strong>
                <p>Create a dashboard from a template to start exploring your business data.</p>
                <a class="btn-primary" href="templates.php">Browse templates</a>
            </div>

        <?php endif; ?>

    </main>
</div>

<script src="assets/dashboard.js"></script>

<?php require 'partials_footer.php'; ?>
