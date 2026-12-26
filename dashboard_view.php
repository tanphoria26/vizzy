
<?php
require_once 'config.php';

$user = require_login($pdo);

$id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);

if (!$id) {
    exit('Invalid dashboard ID.');
}

// Get dashboard belonging to logged-in user.
$stmt = $pdo->prepare("
    SELECT *
    FROM dashboards
    WHERE id = ?
      AND user_id = ?
      AND deleted_at IS NULL
    LIMIT 1
");
$stmt->execute([$id, $user['id']]);
$dashboard = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$dashboard) {
    http_response_code(404);
    exit('Dashboard not found.');
}

// Read saved dashboard configuration.
$config = json_decode($dashboard['dashboard_config'] ?? '{}', true);

if (!is_array($config)) {
    $config = [];
}

$datasetId = $config['dataset_id'] ?? null;

// Get the exact dataset selected when creating this dashboard.
$dataset = false;

if ($datasetId) {
    $stmt = $pdo->prepare("
        SELECT *
        FROM datasets
        WHERE id = ? AND user_id = ?
        LIMIT 1
    ");
    $stmt->execute([$datasetId, $user['id']]);
    $dataset = $stmt->fetch(PDO::FETCH_ASSOC);
}

$rows = [];

if ($dataset && !empty($dataset['content_json'])) {
    $decoded = json_decode($dataset['content_json'], true);

    if (is_array($decoded)) {
        if (isset($decoded['rows']) && is_array($decoded['rows'])) {
            $rows = $decoded['rows'];
        } elseif (array_is_list($decoded)) {
            $rows = $decoded;
        }
    }
}

// Normalize rows into associative arrays.
$headers = [];

if ($rows && is_array($rows[0])) {
    if (array_is_list($rows[0])) {
        $headers = $decoded['headers'] ?? [];

        if (is_array($headers) && $headers) {
            foreach ($rows as &$row) {
                $row = array_combine(
                    array_slice($headers, 0, count($row)),
                    array_slice($row, 0, count($headers))
                ) ?: [];
            }
            unset($row);
        }
    } else {
        $headers = array_keys($rows[0]);
    }
}

// Find columns automatically using common business terms.
function findColumn($headers, $keywords) {
    foreach ($keywords as $keyword) {
        foreach ($headers as $header) {
            if (stripos((string)$header, $keyword) !== false) {
                return $header;
            }
        }
    }
    return null;
}

function numberValue($value) {
    if ($value === null || $value === '') {
        return 0;
    }

    $value = preg_replace('/[^0-9.\-]/', '', (string)$value);

    return is_numeric($value) ? (float)$value : 0;
}

$productCol = findColumn($headers, ['product', 'item', 'name']);
$regionCol = findColumn($headers, ['region', 'state', 'location', 'city']);
$categoryCol = findColumn($headers, ['category', 'type']);
$dateCol = findColumn($headers, ['date', 'month', 'time']);
$quantityCol = findColumn($headers, ['quantity', 'units', 'qty']);
$revenueCol = findColumn($headers, ['revenue', 'sales', 'amount', 'total']);

if (!$revenueCol) {
    foreach ($headers as $header) {
        if ($header !== $quantityCol) {
            foreach ($rows as $row) {
                if (isset($row[$header]) && is_numeric(numberValue($row[$header]))) {
                    $revenueCol = $header;
                    break 2;
                }
            }
        }
    }
}

$totalRevenue = 0;
$totalQuantity = 0;
$totalOrders = count($rows);

$regionData = [];
$categoryData = [];
$productQuantity = [];
$productSales = [];
$dateSales = [];

foreach ($rows as $row) {
    if (!is_array($row)) continue;

    $revenue = $revenueCol ? numberValue($row[$revenueCol] ?? 0) : 0;
    $quantity = $quantityCol ? numberValue($row[$quantityCol] ?? 0) : 0;

    $totalRevenue += $revenue;
    $totalQuantity += $quantity;

    $product = $productCol ? (string)($row[$productCol] ?? 'Other') : 'Other';
    $region = $regionCol ? (string)($row[$regionCol] ?? 'Other') : 'Other';
    $category = $categoryCol ? (string)($row[$categoryCol] ?? 'Other') : 'Other';
    $date = $dateCol ? (string)($row[$dateCol] ?? 'Other') : 'Other';

    if ($product === '') $product = 'Other';
    if ($region === '') $region = 'Other';
    if ($category === '') $category = 'Other';

    $regionData[$region][$category] =
        ($regionData[$region][$category] ?? 0) + $revenue;

    $productQuantity[$product] =
        ($productQuantity[$product] ?? 0) + $quantity;

    $productSales[$product] =
        ($productSales[$product] ?? 0) + $revenue;

    $dateSales[$date] =
        ($dateSales[$date] ?? 0) + $revenue;
}

$averageOrderValue = $totalOrders > 0
    ? $totalRevenue / $totalOrders
    : 0;

$regionLabels = array_keys($regionData);
$categories = [];

foreach ($regionData as $region) {
    foreach ($region as $category => $value) {
        if (!in_array($category, $categories, true)) {
            $categories[] = $category;
        }
    }
}

$regionDatasets = [];

foreach ($categories as $category) {
    $values = [];

    foreach ($regionLabels as $region) {
        $values[] = $regionData[$region][$category] ?? 0;
    }

    $regionDatasets[] = [
        'label' => $category,
        'data' => $values
    ];
}

arsort($productQuantity);
arsort($productSales);

$productQuantityLabels = array_slice(array_keys($productQuantity), 0, 8);
$productQuantityValues = [];

foreach ($productQuantityLabels as $label) {
    $productQuantityValues[] = $productQuantity[$label];
}

$productSalesLabels = array_slice(array_keys($productSales), 0, 8);
$productSalesValues = [];

foreach ($productSalesLabels as $label) {
    $productSalesValues[] = $productSales[$label];
}

ksort($dateSales);

$dateLabels = array_keys($dateSales);
$dateValues = array_values($dateSales);

$chartConfig = $config['main_chart'] ?? [];
$chartType = $chartConfig['type'] ?? 'bar';

$pageTitle = $dashboard['title'];

require 'partials_header.php';
?>

<link rel="stylesheet" href="assets/dashboard.css">

<style>
.analytics-dashboard {
    padding: 10px 0 40px;
}

.analytics-header {
    padding: 22px;
    margin-bottom: 14px;
    border-radius: 12px;
    background: #dce1ff;
    color: #6675d8;
    text-align: center;
}

.analytics-header h2 {
    margin: 0;
    font-size: 23px;
}

.analytics-kpis {
    display: grid;
    grid-template-columns: repeat(4, minmax(0, 1fr));
    gap: 12px;
    margin-bottom: 14px;
}

.analytics-kpi {
    background: white;
    padding: 20px 12px;
    text-align: center;
    border: 1px solid #eee8ef;
    border-radius: 12px;
    box-shadow: 0 2px 8px rgba(0,0,0,.04);
}

.analytics-kpi small {
    display: block;
    color: #827b88;
    margin-bottom: 10px;
}

.analytics-kpi strong {
    display: block;
    color: #858ee6;
    font-size: 25px;
}

.analytics-kpi:nth-child(1) strong {
    color: #6cbd9a;
}

.analytics-kpi:nth-child(4) strong {
    color: #db91ae;
}

.analytics-grid {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 14px;
}

.analytics-chart {
    min-width: 0;
    background: white;
    border: 1px solid #eee8ef;
    border-radius: 12px;
    padding: 18px;
    box-shadow: 0 2px 8px rgba(0,0,0,.04);
}

.analytics-chart.wide {
    grid-column: 1 / -1;
}

.analytics-chart h3 {
    color: #514957;
    font-size: 16px;
    margin: 0 0 14px;
}

.analytics-chart canvas {
    width: 100% !important;
    max-height: 300px;
}

.analytics-table {
    width: 100%;
    border-collapse: collapse;
    font-size: 13px;
}

.analytics-table th,
.analytics-table td {
    padding: 11px;
    border-bottom: 1px solid #eee8ef;
    text-align: left;
    white-space: nowrap;
}

.analytics-table th {
    background: #f0f1ff;
    color: #646fcb;
}

.analytics-table-wrap {
    overflow-x: auto;
}

@media(max-width: 800px) {
    .analytics-kpis {
        grid-template-columns: repeat(2, minmax(0, 1fr));
    }

    .analytics-grid {
        grid-template-columns: 1fr;
    }

    .analytics-chart.wide {
        grid-column: auto;
    }
}

@media print {
    .side-nav,
    .dash-topline .btn-outline,
    .crumb {
        display: none !important;
    }

    .vizzy-shell {
        display: block !important;
    }

    .analytics-chart,
    .analytics-kpi {
        break-inside: avoid;
    }
}
</style>

<div class="vizzy-shell">

    <aside class="side-nav">
        <a class="side-brand" href="dashboard.php">VIZZY<span>.</span></a>

        <div class="side-label">WORKSPACE</div>
        <a class="side-link" href="dashboard.php">⌂ Home</a>
        <a class="side-link active" href="my_dashboards.php">▦ My Dashboards</a>
        <a class="side-link" href="templates.php">▧ Templates</a>
        <a class="side-link" href="google_sheets.php">↗ Google Sheets</a>
        <a class="side-link" href="recycle_bin.php">♲ Recycle Bin</a>
    </aside>

    <main class="dash-main">

        <div class="dash-topline">
            <div>
                <span class="crumb">MY DASHBOARDS / VIEW</span>
                <h1><?= e($dashboard['title']) ?></h1>
                <p class="subheading">
                    <?= e($dashboard['description'] ?: 'Business analytics dashboard') ?>
                </p>
            </div>

            <a href="my_dashboards.php" class="btn-outline">
                ← Back to dashboards
            </a>
        </div>

        <?php if (!$dataset): ?>

            <div class="empty-panel">
                <strong>Dataset not connected</strong>
                <p>
                    This dashboard does not have a saved dataset connection.
                    Please create and save a new dashboard after updating the builder.
                </p>
                <a href="create_dashboard.php" class="btn-primary">
                    Create Dashboard
                </a>
            </div>

        <?php elseif (!$rows): ?>

            <div class="empty-panel">
                <strong>No readable dataset records</strong>
                <p>
                    The selected dataset does not contain readable records
                    in its content_json field.
                </p>
            </div>

        <?php else: ?>

            <div class="analytics-dashboard">

                <div class="analytics-header">
                    <h2><?= e($dashboard['title']) ?></h2>
                </div>

                <div class="analytics-kpis">

                    <article class="analytics-kpi">
                        <small>Total Units Sold</small>
                        <strong><?= number_format($totalQuantity) ?></strong>
                    </article>

                    <article class="analytics-kpi">
                        <small>Total Revenue</small>
                        <strong><?= number_format($totalRevenue, 2) ?></strong>
                    </article>

                    <article class="analytics-kpi">
                        <small>Total Orders</small>
                        <strong><?= number_format($totalOrders) ?></strong>
                    </article>

                    <article class="analytics-kpi">
                        <small>Average Order Value</small>
                        <strong><?= number_format($averageOrderValue, 2) ?></strong>
                    </article>

                </div>

                <div class="analytics-grid">

                    <section class="analytics-chart wide">
                        <h3>Sales by Region and Category</h3>
                        <canvas id="regionChart"></canvas>
                    </section>

                    <section class="analytics-chart">
                        <h3>Total Quantity Sold by Product</h3>
                        <canvas id="quantityChart"></canvas>
                    </section>

                    <section class="analytics-chart">
                        <h3>Total Sales Over Date</h3>
                        <canvas id="dateChart"></canvas>
                    </section>

                    <section class="analytics-chart wide">
                        <h3>Total Sales by Product</h3>
                        <canvas id="productChart"></canvas>
                    </section>

                    <section class="analytics-chart wide">
                        <h3>Dataset Preview</h3>

                        <div class="analytics-table-wrap">
                            <table class="analytics-table">
                                <thead>
                                    <tr>
                                        <?php foreach ($headers as $header): ?>
                                            <th><?= e($header) ?></th>
                                        <?php endforeach; ?>
                                    </tr>
                                </thead>

                                <tbody>
                                    <?php foreach (array_slice($rows, 0, 10) as $row): ?>
                                        <tr>
                                            <?php foreach ($headers as $header): ?>
                                                <td><?= e($row[$header] ?? '') ?></td>
                                            <?php endforeach; ?>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    </section>

                </div>
            </div>

            <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>

            <script>
            const palette = [
                '#aebaf1',
                '#a9df91',
                '#d9a6d5',
                '#f0c28d',
                '#8ecdc9',
                '#d88da9',
                '#b5a4e8',
                '#a3c8dc'
            ];

            const commonOptions = {
                responsive: true,
                maintainAspectRatio: true,
                plugins: {
                    legend: {
                        position: 'bottom'
                    }
                }
            };

            new Chart(document.getElementById('regionChart'), {
                type: 'bar',
                data: {
                    labels: <?= json_encode($regionLabels) ?>,
                    datasets: <?= json_encode(array_map(function($dataset, $index) use ($palette) {
                        return [
                            'label' => $dataset['label'],
                            'data' => $dataset['data'],
                            'backgroundColor' => $palette[$index % count($palette)]
                        ];
                    }, $regionDatasets, array_keys($regionDatasets))) ?>
                },
                options: {
                    ...commonOptions,
                    scales: {
                        x: { stacked: true },
                        y: { stacked: true, beginAtZero: true }
                    }
                }
            });

            new Chart(document.getElementById('quantityChart'), {
                type: 'bar',
                data: {
                    labels: <?= json_encode($productQuantityLabels) ?>,
                    datasets: [{
                        label: 'Total Quantity',
                        data: <?= json_encode($productQuantityValues) ?>,
                        backgroundColor: '#aebaf1',
                        borderRadius: 5
                    }]
                },
                options: {
                    ...commonOptions,
                    plugins: {
                        legend: { display: false }
                    }
                }
            });

            new Chart(document.getElementById('dateChart'), {
                type: 'line',
                data: {
                    labels: <?= json_encode($dateLabels) ?>,
                    datasets: [{
                        label: 'Total Sales',
                        data: <?= json_encode($dateValues) ?>,
                        borderColor: '#aebaf1',
                        backgroundColor: 'rgba(174,186,241,.2)',
                        fill: true,
                        tension: 0.3
                    }]
                },
                options: commonOptions
            });

            new Chart(document.getElementById('productChart'), {
                type: 'bar',
                data: {
                    labels: <?= json_encode($productSalesLabels) ?>,
                    datasets: [{
                        label: 'Total Sales',
                        data: <?= json_encode($productSalesValues) ?>,
                        backgroundColor: '#aebaf1',
                        borderRadius: 5
                    }]
                },
                options: {
                    ...commonOptions,
                    indexAxis: 'y'
                }
            });
            </script>

        <?php endif; ?>

    </main>
</div>

<?php require 'partials_footer.php'; ?>
