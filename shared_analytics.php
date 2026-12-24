
<?php
require_once 'config.php';

$token = $_GET['token'] ?? '';
$share = null;
$snapshot = null;

if (
    is_string($token) &&
    preg_match('/^[a-f0-9]{64}$/', $token)
) {
    $tokenHash = hash('sha256', $token);

    $stmt = $pdo->prepare(
        'SELECT snapshot, expires_at
         FROM dashboard_shares
         WHERE token_hash = ?
         AND is_active = 1
         AND expires_at > NOW()
         LIMIT 1'
    );

    $stmt->execute([$tokenHash]);
    $share = $stmt->fetch(PDO::FETCH_ASSOC);

    if ($share) {
        $snapshot = json_decode($share['snapshot'], true);

        if (!is_array($snapshot)) {
            $share = null;
            $snapshot = null;
        }
    }
}

$pageTitle = 'Shared Analytics';
require 'partials_header.php';
?>

<style>
.shared-page {
    padding: 30px 0 45px;
    color: #382631;
}

.shared-heading {
    margin-bottom: 25px;
}

.shared-heading h1 {
    font-size: 29px;
    color: #493441;
    margin: 5px 0 8px;
}

.shared-heading p {
    color: #907d87;
    font-size: 13px;
}

.shared-label {
    display: inline-block;
    background: #faeaf1;
    color: #a95076;
    padding: 7px 12px;
    border-radius: 20px;
    font-size: 11px;
    font-weight: 700;
    margin-bottom: 10px;
}

.shared-stats {
    display: grid;
    grid-template-columns: repeat(4, 1fr);
    gap: 16px;
    margin-bottom: 22px;
}

.shared-stat {
    background: white;
    border: 1px solid #f1dce5;
    border-radius: 15px;
    padding: 21px;
    box-shadow: 0 5px 18px rgba(87,48,66,.04);
}

.shared-stat p {
    color: #907d87;
    font-size: 12px;
    margin: 0 0 10px;
}

.shared-stat h2 {
    color: #a95076;
    font-size: 23px;
    margin: 0;
}

.shared-panel {
    background: white;
    border: 1px solid #f1dce5;
    border-radius: 15px;
    padding: 23px;
    margin-bottom: 20px;
}

.shared-panel h2 {
    font-size: 18px;
    color: #493441;
    margin: 0 0 16px;
}

.shared-table {
    width: 100%;
    border-collapse: collapse;
    font-size: 13px;
}

.shared-table th {
    text-align: left;
    background: #fff5f9;
    color: #80536a;
    padding: 13px;
}

.shared-table td {
    padding: 13px;
    border-bottom: 1px solid #f1e5eb;
    color: #604b57;
}

.shared-note {
    background: #fff5f9;
    color: #80536a;
    padding: 14px;
    border-radius: 9px;
    font-size: 12px;
    line-height: 1.6;
    margin-top: 20px;
}

.shared-error {
    background: white;
    border: 1px solid #f1dce5;
    border-radius: 16px;
    padding: 35px;
    text-align: center;
}

.shared-error h1 {
    color: #a95076;
}

.shared-error p {
    color: #907d87;
    line-height: 1.6;
}

@media(max-width:800px) {
    .shared-stats {
        grid-template-columns: repeat(2, 1fr);
    }
}

@media(max-width:500px) {
    .shared-stats {
        grid-template-columns: 1fr;
    }

    .shared-stat {
        padding: 18px;
    }

    .shared-panel {
        padding: 16px;
    }
}
</style>

<div class="shared-page">

<?php if (!$share || !$snapshot): ?>

    <section class="shared-error">
        <h1>Sharing Link Unavailable</h1>

        <p>
            This dashboard link is invalid, has expired, or has been
            revoked by its owner.
        </p>
    </section>

<?php else: ?>

    <div class="shared-heading">
        <span class="shared-label">READ-ONLY SHARED DASHBOARD</span>

        <h1><?= e($snapshot['title'] ?? 'VIZZY Analytics Dashboard') ?></h1>

        <p>
            This is a shared snapshot of the VIZZY business analytics.
            Visitors can view the information but cannot edit it.
        </p>
    </div>

    <div class="shared-stats">

        <div class="shared-stat">
            <p>Total Revenue</p>
            <h2>
                RM <?= number_format((float)$snapshot['revenue'], 2) ?>
            </h2>
        </div>

        <div class="shared-stat">
            <p>Completed Sales</p>
            <h2>
                <?= number_format((int)$snapshot['total_sales']) ?>
            </h2>
        </div>

        <div class="shared-stat">
            <p>Total Products</p>
            <h2>
                <?= number_format((int)$snapshot['total_products']) ?>
            </h2>
        </div>

        <div class="shared-stat">
            <p>Low Stock Products</p>
            <h2>
                <?= number_format((int)$snapshot['low_stock']) ?>
            </h2>
        </div>

    </div>

    <section class="shared-panel">
        <h2>Business Performance Summary</h2>

        <table class="shared-table">
            <tbody>
                <tr>
                    <th>Average Sales Value</th>
                    <td>
                        RM <?= number_format((float)$snapshot['average_sales'], 2) ?>
                    </td>
                </tr>

                <tr>
                    <th>Best-Selling Product</th>
                    <td><?= e($snapshot['best_product']) ?></td>
                </tr>

                <tr>
                    <th>Highest Revenue Category</th>
                    <td><?= e($snapshot['top_category']) ?></td>
                </tr>

                <tr>
                    <th>Highest Revenue Month</th>
                    <td><?= e($snapshot['highest_month']) ?></td>
                </tr>
            </tbody>
        </table>
    </section>

    <section class="shared-panel">
        <h2>Monthly Revenue</h2>

        <table class="shared-table">
            <thead>
                <tr>
                    <th>Month</th>
                    <th>Revenue (RM)</th>
                </tr>
            </thead>

            <tbody>
                <?php foreach (($snapshot['monthly_revenue'] ?? []) as $month => $revenue): ?>
                    <tr>
                        <td><?= e($month) ?></td>
                        <td><?= number_format((float)$revenue, 2) ?></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </section>

    <div class="shared-note">
        This dashboard is shared for viewing purposes only.
        It contains a saved snapshot and does not update automatically
        when the original dashboard changes.

        <br><br>

        <strong>Snapshot created:</strong>
        <?= e($snapshot['shared_at'] ?? 'Not available') ?>

        <br>

        <strong>Link expires:</strong>
        <?= e($share['expires_at']) ?>
    </div>

<?php endif; ?>

</div>

<?php require 'partials_footer.php'; ?>
