
<?php
require_once 'config.php';

$user = require_login($pdo);

$id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
$format = $_GET['format'] ?? 'html';

if (!$id || !in_array($format, ['html', 'pdf'], true)) {
    http_response_code(400);
    exit('Invalid download request.');
}

// GET SAVED DASHBOARD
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

function export_escape($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

function export_number($value) {
    $value = preg_replace('/[^0-9.\-]/', '', (string)$value);
    return is_numeric($value) ? (float)$value : 0;
}

function export_find_column($headers, $keywords) {
    foreach ($keywords as $keyword) {
        foreach ($headers as $header) {
            if (stripos((string)$header, $keyword) !== false) {
                return $header;
            }
        }
    }
    return null;
}

// READ CONFIGURATION
$config = json_decode($dashboard['dashboard_config'] ?? '{}', true);

if (!is_array($config)) {
    $config = [];
}

$datasetId = $config['dataset_id'] ?? null;
$chartConfig = $config['main_chart'] ?? [];

$title = $dashboard['title'];
$description = $dashboard['description'] ?: 'Business Analytics Dashboard';

// GET CONNECTED DATASET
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

// READ CSV
$rows = [];
$headers = [];

if ($dataset) {

    $possiblePaths = [];

    if (!empty($dataset['file_path'])) {
        $savedPath = $dataset['file_path'];

        if (preg_match('/^(?:[A-Za-z]:[\/\\\\]|\/)/', $savedPath)) {
            $possiblePaths[] = $savedPath;
        } else {
            $possiblePaths[] = __DIR__ . DIRECTORY_SEPARATOR . $savedPath;
        }
    }

    if (!empty($dataset['stored_filename'])) {
        $possiblePaths[] =
            __DIR__ . DIRECTORY_SEPARATOR .
            'uploads' . DIRECTORY_SEPARATOR .
            'datasets' . DIRECTORY_SEPARATOR .
            basename($dataset['stored_filename']);
    }

    $csvPath = null;

    foreach ($possiblePaths as $path) {
        if (is_file($path) && is_readable($path)) {
            $csvPath = $path;
            break;
        }
    }

    if ($csvPath && strtolower(pathinfo($csvPath, PATHINFO_EXTENSION)) === 'csv') {

        $handle = fopen($csvPath, 'r');

        if ($handle) {

            $headers = fgetcsv($handle, 0, ',', '"', '\\');

            if (is_array($headers)) {

                $headers[0] = preg_replace('/^\xEF\xBB\xBF/', '', $headers[0]);

                $headers = array_map(function ($header) {
                    return trim((string)$header);
                }, $headers);

                while (($data = fgetcsv($handle, 0, ',', '"', '\\')) !== false) {

                    if (count($data) === 1 && trim((string)$data[0]) === '') {
                        continue;
                    }

                    $row = [];

                    foreach ($headers as $index => $header) {
                        if ($header !== '') {
                            $row[$header] = $data[$index] ?? '';
                        }
                    }

                    if ($row) {
                        $rows[] = $row;
                    }
                }
            }

            fclose($handle);
        }
    }

    // FALLBACK TO JSON DATA
    if (!$rows && !empty($dataset['content_json'])) {

        $decoded = json_decode($dataset['content_json'], true);

        if (is_array($decoded)) {

            if (isset($decoded['rows']) && is_array($decoded['rows'])) {
                $rows = $decoded['rows'];
                $headers = $decoded['headers'] ?? [];
            } elseif (array_is_list($decoded)) {
                $rows = $decoded;
            }

            if ($rows && is_array($rows[0])) {

                if (array_is_list($rows[0]) && $headers) {

                    foreach ($rows as &$row) {
                        $row = array_combine(
                            array_slice($headers, 0, count($row)),
                            array_slice($row, 0, count($headers))
                        ) ?: [];
                    }

                    unset($row);

                } elseif (!array_is_list($rows[0])) {
                    $headers = array_keys($rows[0]);
                }
            }
        }
    }
}

// AUTOMATIC DATA ANALYSIS
$productCol = export_find_column($headers, [
    'product', 'item', 'product name'
]);

$regionCol = export_find_column($headers, [
    'region', 'state', 'location', 'city'
]);

$categoryCol = export_find_column($headers, [
    'category', 'type'
]);

$dateCol = export_find_column($headers, [
    'date', 'month', 'time'
]);

$quantityCol = export_find_column($headers, [
    'quantity', 'units', 'qty'
]);

$revenueCol = export_find_column($headers, [
    'total sales',
    'total revenue',
    'net sales',
    'revenue',
    'sales',
    'total amount',
    'amount',
    'grand total'
]);

if (!$revenueCol) {
    foreach ($headers as $header) {
        if ($header === $quantityCol) continue;

        foreach ($rows as $row) {
            $value = $row[$header] ?? '';

            if ($value !== '' && is_numeric(
                preg_replace('/[^0-9.\-]/', '', (string)$value)
            )) {
                $revenueCol = $header;
                break 2;
            }
        }
    }
}

$orderCol = export_find_column($headers, [
    'order id', 'transaction id', 'invoice id'
]);

$totalRevenue = 0;
$totalQuantity = 0;

$orderIds = [];
$productQuantity = [];
$productSales = [];
$regionData = [];
$categoryData = [];
$dateSales = [];

foreach ($rows as $row) {

    if (!is_array($row)) continue;

    $revenue = $revenueCol
        ? export_number($row[$revenueCol] ?? 0)
        : 0;

    $quantity = $quantityCol
        ? export_number($row[$quantityCol] ?? 0)
        : 0;

    $totalRevenue += $revenue;
    $totalQuantity += $quantity;

    if ($orderCol) {
        $orderId = trim((string)($row[$orderCol] ?? ''));
        if ($orderId !== '') $orderIds[$orderId] = true;
    }

    $product = trim((string)($row[$productCol] ?? 'Other')) ?: 'Other';
    $region = trim((string)($row[$regionCol] ?? 'Other')) ?: 'Other';
    $category = trim((string)($row[$categoryCol] ?? 'Other')) ?: 'Other';
    $date = trim((string)($row[$dateCol] ?? 'Other')) ?: 'Other';

    $productQuantity[$product] =
        ($productQuantity[$product] ?? 0) + $quantity;

    $productSales[$product] =
        ($productSales[$product] ?? 0) + $revenue;

    $regionData[$region][$category] =
        ($regionData[$region][$category] ?? 0) + $revenue;

    $categoryData[$category] =
        ($categoryData[$category] ?? 0) + $revenue;

    $dateSales[$date] =
        ($dateSales[$date] ?? 0) + $revenue;
}

$totalOrders = $orderCol ? count($orderIds) : count($rows);

$averageOrderValue = $totalOrders > 0
    ? $totalRevenue / $totalOrders
    : 0;

arsort($categoryData);
$topCategory = $categoryData ? array_key_first($categoryData) : '—';

arsort($productQuantity);
$productQuantityLabels = array_slice(array_keys($productQuantity), 0, 8);
$productQuantityValues = array_map(
    fn($label) => $productQuantity[$label],
    $productQuantityLabels
);

arsort($productSales);
$productSalesLabels = array_slice(array_keys($productSales), 0, 8);
$productSalesValues = array_map(
    fn($label) => $productSales[$label],
    $productSalesLabels
);

ksort($dateSales);
$dateLabels = array_keys($dateSales);
$dateValues = array_values($dateSales);

// REGION CHART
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

// MAIN CHART
$builderLabels = $chartConfig['labels'] ?? [];
$builderValues = $chartConfig['values'] ?? [];

$mainLabels = $builderLabels ?: $productSalesLabels;
$mainValues = $builderValues ?: $productSalesValues;

$savedType = $chartConfig['type'] ?? 'bar';

$mainType = in_array($savedType, ['bar', 'line', 'pie', 'area', 'donut'], true)
    ? $savedType
    : 'bar';

$chartType = $mainType === 'area' ? 'line' :
    ($mainType === 'donut' ? 'doughnut' : $mainType);

$regionChartDatasets = [];

$palette = [
    '#9f2457',
    '#ed86b0',
    '#d9a6d5',
    '#f0c28d',
    '#8ecdc9',
    '#d88da9',
    '#b5a4e8',
    '#a3c8dc'
];

foreach ($regionDatasets as $index => $item) {
    $regionChartDatasets[] = [
        'label' => $item['label'],
        'data' => $item['data'],
        'backgroundColor' => $palette[$index % count($palette)]
    ];
}

$charts = [
    [
        'id' => 'mainChart',
        'title' => $chartConfig['title'] ?? 'Automatically Generated Sales Chart',
        'type' => $chartType,
        'labels' => $mainLabels,
        'values' => $mainValues,
        'color' => '#9f2457',
        'fill' => $mainType === 'area'
    ],
    [
        'id' => 'quantityChart',
        'title' => 'Total Quantity Sold by Product',
        'type' => 'bar',
        'labels' => $productQuantityLabels,
        'values' => $productQuantityValues,
        'color' => '#ed86b0'
    ],
    [
        'id' => 'dateChart',
        'title' => 'Total Sales Over Time',
        'type' => 'line',
        'labels' => $dateLabels,
        'values' => $dateValues,
        'color' => '#9f2457',
        'fill' => true
    ],
    [
        'id' => 'productChart',
        'title' => 'Total Sales by Product',
        'type' => 'bar',
        'labels' => $productSalesLabels,
        'values' => $productSalesValues,
        'color' => '#ed86b0'
    ]
];

$hasData = !empty($rows);

$safeName = preg_replace('/[^a-zA-Z0-9_-]/', '_', $title);
$safeName = trim($safeName, '_') ?: 'dashboard';

?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">

<title><?= export_escape($title) ?> - VIZZY</title>

<script src="https://cdn.jsdelivr.net/npm/chart.js"></script>

<style>
* { box-sizing: border-box; }

body {
    margin: 0;
    padding: 30px;
    background: #f7f3f6;
    color: #493d48;
    font-family: Arial, sans-serif;
}

.report {
    max-width: 1100px;
    margin: auto;
    padding: 35px;
    background: white;
    border-radius: 16px;
}

.brand {
    color: #b56d91;
    font-size: 25px;
    font-weight: bold;
}

h1 { margin-bottom: 8px; }

.subtitle { color: #897d87; }

.section { margin-top: 30px; }

.section h2 {
    font-size: 18px;
    border-bottom: 1px solid #eee4eb;
    padding-bottom: 10px;
}

.kpi-grid {
    display: grid;
    grid-template-columns: repeat(4, 1fr);
    gap: 15px;
}

.kpi {
    padding: 20px;
    border: 1px solid #eadce5;
    border-radius: 12px;
    background: #fffafd;
}

.kpi small {
    display: block;
    margin-bottom: 10px;
    color: #897d87;
}

.kpi strong {
    display: block;
    color: #a45f83;
    font-size: 22px;
    overflow-wrap: anywhere;
}

.chart-grid {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 18px;
}

.chart-box {
    min-width: 0;
    padding: 20px;
    border: 1px solid #eadce5;
    border-radius: 12px;
    background: #fffafd;
}

.chart-box.wide { grid-column: 1 / -1; }

.chart-box h3 {
    font-size: 16px;
    margin-top: 0;
}

.chart-box canvas {
    width: 100% !important;
    max-height: 330px;
}

.table-wrap { overflow-x: auto; }

table {
    width: 100%;
    border-collapse: collapse;
    font-size: 12px;
}

th, td {
    padding: 10px;
    border-bottom: 1px solid #eee4eb;
    text-align: left;
}

th {
    background: #fff0f6;
    color: #9f2457;
}

.footer {
    margin-top: 40px;
    color: #988b95;
    font-size: 12px;
    text-align: center;
}

.download-actions {
    max-width: 1100px;
    margin: 20px auto;
    text-align: right;
}

button {
    padding: 12px 20px;
    border: 0;
    border-radius: 8px;
    background: #b56d91;
    color: white;
    cursor: pointer;
    font-weight: bold;
}

@media(max-width: 750px) {
    body { padding: 10px; }
    .report { padding: 18px; }
    .kpi-grid { grid-template-columns: repeat(2, 1fr); }
    .chart-grid { grid-template-columns: 1fr; }
    .chart-box.wide { grid-column: auto; }
}

@media print {
    @page { size: landscape; margin: 12mm; }

    body {
        padding: 0;
        background: white;
    }

    .report {
        max-width: none;
        padding: 10px;
        border-radius: 0;
    }

    .download-actions { display: none; }

    .kpi, .chart-box {
        break-inside: avoid;
    }

    .chart-box canvas {
        max-height: 260px;
    }
}
</style>
</head>

<body>

<?php if ($format === 'pdf'): ?>
<div class="download-actions">
    <button onclick="window.print()">Save as PDF / Print</button>
</div>
<?php endif; ?>

<div class="report">

    <div class="brand">VIZZY.</div>

    <h1><?= export_escape($title) ?></h1>
    <p class="subtitle"><?= export_escape($description) ?></p>

    <div class="section">
        <h2>Dashboard Information</h2>

        <p><strong>Dashboard ID:</strong> <?= (int)$dashboard['id'] ?></p>
        <p><strong>Category:</strong> <?= export_escape($dashboard['template_key']) ?></p>
        <p><strong>Records Analysed:</strong> <?= count($rows) ?></p>
        <p><strong>Last Updated:</strong>
            <?= export_escape(date('d M Y', strtotime($dashboard['updated_at']))) ?>
        </p>
    </div>

    <?php if ($hasData): ?>

    <div class="section">
        <h2>Business Performance Overview</h2>

        <div class="kpi-grid">

            <div class="kpi">
                <small>Total Orders</small>
                <strong><?= number_format($totalOrders) ?></strong>
            </div>

            <div class="kpi">
                <small>Total Sales</small>
                <strong>RM <?= number_format($totalRevenue, 2) ?></strong>
            </div>

            <div class="kpi">
                <small>Top Category</small>
                <strong><?= export_escape($topCategory) ?></strong>
            </div>

            <div class="kpi">
                <small>Average Sales / Order</small>
                <strong>RM <?= number_format($averageOrderValue, 2) ?></strong>
            </div>

        </div>
    </div>

    <div class="section">
        <h2>Sales Analytics</h2>

        <div class="chart-grid">

            <?php foreach ($charts as $chart): ?>
                <?php if (!empty($chart['labels']) && !empty($chart['values'])): ?>

                <div class="chart-box <?= $chart['id'] === 'mainChart' || $chart['id'] === 'productChart' ? 'wide' : '' ?>">
                    <h3><?= export_escape($chart['title']) ?></h3>
                    <canvas id="<?= export_escape($chart['id']) ?>"></canvas>
                </div>

                <?php endif; ?>
            <?php endforeach; ?>

            <?php if ($regionLabels && $regionChartDatasets): ?>
            <div class="chart-box wide">
                <h3>Sales by Region and Category</h3>
                <canvas id="regionChart"></canvas>
            </div>
            <?php endif; ?>

        </div>
    </div>

    <div class="section">
        <h2>Dataset Preview</h2>

        <div class="table-wrap">
            <table>
                <thead>
                    <tr>
                        <?php foreach ($headers as $header): ?>
                            <th><?= export_escape($header) ?></th>
                        <?php endforeach; ?>
                    </tr>
                </thead>

                <tbody>
                    <?php foreach (array_slice($rows, 0, 10) as $row): ?>
                    <tr>
                        <?php foreach ($headers as $header): ?>
                            <td><?= export_escape($row[$header] ?? '') ?></td>
                        <?php endforeach; ?>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>

    <?php else: ?>

    <div class="section">
        <h2>Dataset Information</h2>
        <p>No readable dataset records were found for this dashboard.</p>
    </div>

    <?php endif; ?>

    <div class="footer">
        Generated by VIZZY Dashboard Builder.
    </div>

</div>

<?php if ($hasData): ?>
<script>
document.addEventListener('DOMContentLoaded', function () {

    const palette = <?= json_encode($palette) ?>;

    const chartDefinitions = <?= json_encode(
        $charts,
        JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT
    ) ?>;

    const instances = [];

    chartDefinitions.forEach(function (item) {

        const canvas = document.getElementById(item.id);

        if (!canvas || !item.labels.length || !item.values.length) {
            return;
        }

        const isCircular =
            item.type === 'pie' || item.type === 'doughnut';

        const chart = new Chart(canvas, {
            type: item.type,

            data: {
                labels: item.labels,

                datasets: [{
                    label: item.title,
                    data: item.values,

                    backgroundColor: isCircular
                        ? palette
                        : item.color,

                    borderColor: item.color,
                    borderWidth: 2,
                    borderRadius: item.type === 'bar' ? 5 : 0,
                    fill: item.fill || false,
                    tension: 0.3
                }]
            },

            options: {
                responsive: true,
                maintainAspectRatio: true,

                animation: {
                    duration: 0
                },

                plugins: {
                    legend: {
                        display: isCircular,
                        position: 'bottom'
                    }
                },

                scales: isCircular ? {} : {
                    y: { beginAtZero: true }
                }
            }
        });

        instances.push(chart);
    });

    <?php if ($regionLabels && $regionChartDatasets): ?>

    const regionCanvas = document.getElementById('regionChart');

    if (regionCanvas) {
        const regionChart = new Chart(regionCanvas, {
            type: 'bar',

            data: {
                labels: <?= json_encode($regionLabels) ?>,
                datasets: <?= json_encode($regionChartDatasets) ?>
            },

            options: {
                responsive: true,
                animation: { duration: 0 },

                plugins: {
                    legend: { position: 'bottom' }
                },

                scales: {
                    x: { stacked: true },
                    y: {
                        stacked: true,
                        beginAtZero: true
                    }
                }
            }
        });

        instances.push(regionChart);
    }

    <?php endif; ?>

    <?php if ($format === 'pdf'): ?>
    setTimeout(function () {
        window.print();
    }, 1000);
    <?php endif; ?>

});
</script>
<?php endif; ?>

</body>
</html>
