
<?php
require_once 'config.php';

$user = require_login($pdo);

$pageTitle = 'Dashboard Sharing';
$message = '';
$error = '';
$shareUrl = '';

function createShareSnapshot() {
    // Temporary sample figures used by the current VIZZY dashboard.
    // Replace these with database-driven figures after team integration.
    return [
        'title' => 'VIZZY Analytics Dashboard',
        'shared_at' => date('Y-m-d H:i:s'),
        'revenue' => 24400,
        'total_sales' => 6,
        'total_products' => 7,
        'low_stock' => 3,
        'average_sales' => 4066.67,
        'best_product' => 'Product A',
        'top_category' => 'Food',
        'highest_month' => 'July',
        'monthly_revenue' => [
            'July' => 9100,
            'August' => 3200,
            'September' => 2800,
            'October' => 0,
            'November' => 5200,
            'December' => 4100
        ]
    ];
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();

    $action = $_POST['action'] ?? '';

    if ($action === 'create') {
        try {
            $token = bin2hex(random_bytes(32));
            $tokenHash = hash('sha256', $token);
            $snapshot = json_encode(
                createShareSnapshot(),
                JSON_THROW_ON_ERROR
            );

            $expiry = date('Y-m-d H:i:s', strtotime('+7 days'));

            $stmt = $pdo->prepare(
                'INSERT INTO dashboard_shares
                (user_id, token_hash, snapshot, expires_at, is_active)
                VALUES (?, ?, ?, ?, 1)'
            );

            $stmt->execute([
                $user['id'],
                $tokenHash,
                $snapshot,
                $expiry
            ]);

            $shareUrl = rtrim(BASE_URL, '/') .
                '/shared_analytics.php?token=' . urlencode($token);

            $message = 'Your dashboard sharing link has been created.';

        } catch (Throwable $e) {
            $error = 'Unable to create the sharing link. Please check that the database table exists.';
        }
    }

    if ($action === 'revoke') {
        $shareId = (int)($_POST['share_id'] ?? 0);

        $stmt = $pdo->prepare(
            'UPDATE dashboard_shares
             SET is_active = 0
             WHERE id = ? AND user_id = ?'
        );

        $stmt->execute([$shareId, $user['id']]);

        $message = 'The sharing link has been revoked.';
    }
}

$stmt = $pdo->prepare(
    'SELECT id, created_at, expires_at, is_active
     FROM dashboard_shares
     WHERE user_id = ?
     ORDER BY created_at DESC'
);

$stmt->execute([$user['id']]);
$shares = $stmt->fetchAll(PDO::FETCH_ASSOC);

require 'partials_header.php';
?>

<style>
.share-page {
    padding: 30px 0 45px;
    color: #382631;
}

.share-heading {
    margin-bottom: 25px;
}

.share-heading h1 {
    color: #493441;
    margin: 5px 0 8px;
}

.share-heading p {
    color: #907d87;
    line-height: 1.6;
}

.share-panel {
    background: #fff;
    border: 1px solid #f1dce5;
    border-radius: 17px;
    padding: 25px;
    margin-bottom: 22px;
    box-shadow: 0 5px 18px rgba(87,48,66,.05);
}

.share-panel h2 {
    color: #493441;
    font-size: 18px;
    margin: 0 0 10px;
}

.share-panel p {
    color: #907d87;
    font-size: 13px;
    line-height: 1.6;
}

.share-button {
    display: inline-block;
    border: none;
    border-radius: 9px;
    padding: 12px 18px;
    background: #bd6489;
    color: white;
    font-weight: 700;
    font-family: inherit;
    cursor: pointer;
    text-decoration: none;
}

.share-button:hover {
    background: #a95076;
}

.share-button.danger {
    background: #fff0f3;
    color: #a52f50;
    border: 1px solid #f1ccd7;
    padding: 8px 12px;
}

.share-message {
    padding: 13px 16px;
    border-radius: 9px;
    margin-bottom: 18px;
    font-size: 13px;
    background: #effaf2;
    color: #287442;
}

.share-error {
    background: #fff0f3;
    color: #a52f50;
}

.share-link-box {
    margin-top: 18px;
    padding: 15px;
    background: #fff5f9;
    border: 1px solid #f1dce5;
    border-radius: 10px;
    overflow-wrap: anywhere;
}

.share-link-box a {
    color: #a95076;
    font-size: 13px;
    font-weight: 600;
}

.share-table-wrapper {
    overflow-x: auto;
}

.share-table {
    width: 100%;
    border-collapse: collapse;
    font-size: 13px;
}

.share-table th {
    background: #fff5f9;
    color: #80536a;
    text-align: left;
    padding: 13px;
}

.share-table td {
    padding: 14px 13px;
    border-bottom: 1px solid #f1e5eb;
    color: #604b57;
}

.share-status {
    display: inline-block;
    border-radius: 20px;
    padding: 6px 10px;
    font-size: 11px;
    background: #eaf8ef;
    color: #287442;
}

.share-status.expired,
.share-status.revoked {
    background: #fff0f3;
    color: #a52f50;
}

.share-empty {
    text-align: center;
    padding: 25px;
    color: #998590;
}

@media(max-width:600px) {
    .share-panel {
        padding: 19px;
    }
}
</style>

<div class="share-page">

    <div class="share-heading">
        <p class="eyebrow">VIZZY ANALYTICS</p>
        <h1>Dashboard Sharing</h1>
        <p>
            Create a secure link to share a read-only snapshot of your
            analytics dashboard with other people.
        </p>
    </div>

    <?php if ($message): ?>
        <div class="share-message">
            <?= e($message) ?>
        </div>
    <?php endif; ?>

    <?php if ($error): ?>
        <div class="share-message share-error">
            <?= e($error) ?>
        </div>
    <?php endif; ?>

    <section class="share-panel">
        <h2>Create a Sharing Link</h2>

        <p>
            Generate a unique link that allows others to view your
            analytics summary without logging into VIZZY.
            Each link expires after seven days.
        </p>

        <form method="POST">
            <input
                type="hidden"
                name="csrf_token"
                value="<?= e(csrf_token()) ?>"
            >

            <input type="hidden" name="action" value="create">

            <button type="submit" class="share-button">
                Generate Sharing Link
            </button>
        </form>

        <?php if ($shareUrl): ?>
            <div class="share-link-box">
                <p><strong>Your sharing link:</strong></p>

                <a href="<?= e($shareUrl) ?>" target="_blank" rel="noopener">
                    <?= e($shareUrl) ?>
                </a>

                <p>
                    Copy this link and share it with the intended viewer.
                </p>

                <button
                    type="button"
                    class="share-button"
                    onclick="copyShareLink()"
                >
                    Copy Link
                </button>
            </div>
        <?php endif; ?>
    </section>

    <section class="share-panel">
        <h2>Your Sharing Links</h2>

        <p>
            Review your previously generated links and revoke any
            links that you no longer want people to access.
        </p>

        <div class="share-table-wrapper">
            <table class="share-table">
                <thead>
                    <tr>
                        <th>Created</th>
                        <th>Expires</th>
                        <th>Status</th>
                        <th>Action</th>
                    </tr>
                </thead>

                <tbody>
                <?php if (!$shares): ?>
                    <tr>
                        <td colspan="4" class="share-empty">
                            No sharing links have been created.
                        </td>
                    </tr>
                <?php else: ?>

                    <?php foreach ($shares as $share): ?>
                        <?php
                        $expired = strtotime($share['expires_at']) <= time();
                        $active = (int)$share['is_active'] === 1 && !$expired;

                        $status = $active
                            ? 'Active'
                            : ($expired ? 'Expired' : 'Revoked');
                        ?>

                        <tr>
                            <td><?= e($share['created_at']) ?></td>

                            <td><?= e($share['expires_at']) ?></td>

                            <td>
                                <span class="share-status <?= $active ? '' : ($expired ? 'expired' : 'revoked') ?>">
                                    <?= e($status) ?>
                                </span>
                            </td>

                            <td>
                                <?php if ($active): ?>
                                    <form method="POST">
                                        <input
                                            type="hidden"
                                            name="csrf_token"
                                            value="<?= e(csrf_token()) ?>"
                                        >

                                        <input type="hidden" name="action" value="revoke">

                                        <input
                                            type="hidden"
                                            name="share_id"
                                            value="<?= (int)$share['id'] ?>"
                                        >

                                        <button
                                            type="submit"
                                            class="share-button danger"
                                            onclick="return confirm('Are you sure you want to revoke this sharing link?')"
                                        >
                                            Revoke
                                        </button>
                                    </form>
                                <?php else: ?>
                                    <span>Unavailable</span>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>

                <?php endif; ?>
                </tbody>
            </table>
        </div>
    </section>

</div>

<script>
function copyShareLink() {
    const link = <?= json_encode($shareUrl) ?>;

    if (!link) return;

    navigator.clipboard.writeText(link)
        .then(() => alert('Sharing link copied successfully.'))
        .catch(() => alert('Unable to copy. Please select and copy the link manually.'));
}
</script>

<?php require 'partials_footer.php'; ?>
