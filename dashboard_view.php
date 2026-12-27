
<?php
require_once 'config.php';

$user = require_login($pdo);

$id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);

if (!$id) {
    exit('Invalid dashboard ID.');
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

// READ DASHBOARD CONFIGURATION
$config = json_decode($dashboard['dashboard_config'] ?? '{}', true);

if (!is_array($config)) {
    $config = [];
}

$datasetId = $config['dataset_id'] ?? null;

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

// ==================================================
// READ DATASET FROM CSV FILE
// ==================================================

$rows = [];
$headers = [];
$fileAvailable = false;

if ($dataset) {

    $projectRoot = __DIR__;
    $possiblePaths = [];

    // First: use saved file_path.
    if (!empty($dataset['file_path'])) {
        $savedPath = $dataset['file_path'];

        if (preg_match('/^(?:[A-Za-z]:[\/\\\\]|\/)/', $savedPath)) {
            $possiblePaths[] = $savedPath;
        } else {
            $possiblePaths[] = $projectRoot . DIRECTORY_SEPARATOR . $savedPath;
        }
    }

    // Second: use stored filename.
    if (!empty($dataset['stored_filename'])) {
        $possiblePaths[] =
            $projectRoot . DIRECTORY_SEPARATOR .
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

    // READ CSV FILE
    if ($csvPath && strtolower(pathinfo($csvPath, PATHINFO_EXTENSION)) === 'csv') {

        $handle = fopen($csvPath, 'r');

        if ($handle) {

            $headers = fgetcsv($handle, 0, ',', '"', '\\');

            if (is_array($headers)) {

                // Remove UTF-8 BOM.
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
                        if ($header === '') {
                            continue;
                        }

                        $row[$header] = $data[$index] ?? '';
                    }

                    if ($row) {
                        $rows[] = $row;
                    }
                }
            }

            fclose($handle);
        }

        $fileAvailable = !empty($headers);
    }

    // FALLBACK: READ content_json IF AVAILABLE.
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

            $fileAvailable = !empty($headers);
        }
    }
}

// ==================================================
// AUTOMATIC DATA ANALYSIS
// ==================================================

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

    if ($value === null || trim((string)$value) === '') {
        return 0;
    }

    $value = preg_replace('/[^0-9.\-]/', '', (string)$value);

    return is_numeric($value) ? (float)$value : 0;
}

$productCol = findColumn($headers, [
    'product', 'item', 'product name'
]);

$regionCol = findColumn($headers, [
    'region', 'state', 'location', 'city'
]);

$categoryCol = findColumn($headers, [
    'category', 'type'
]);

$dateCol = findColumn($headers, [
    'date', 'month', 'time'
]);

$quantityCol = findColumn($headers, [
    'quantity', 'units', 'qty'
]);

// Prioritise actual sales/revenue columns.
$revenueCol = findColumn($headers, [
    'total sales',
    'total revenue',
    'net sales',
    'revenue',
    'sales',
    'total amount',
    'amount',
    'grand total'
]);

// Fallback to another numeric column, excluding quantity.
if (!$revenueCol) {

    foreach ($headers as $header) {

        if ($header === $quantityCol) {
            continue;
        }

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

// Identify order ID.
$orderCol = findColumn($headers, [
    'order id',
    'transaction id',
    'invoice id'
]);

$totalRevenue = 0;
$totalQuantity = 0;

$regionData = [];
$categoryData = [];
$productQuantity = [];
$productSales = [];
$dateSales = [];

$orderIds = [];

foreach ($rows as $row) {

    if (!is_array($row)) {
        continue;
    }

    $revenue = $revenueCol
        ? numberValue($row[$revenueCol] ?? 0)
        : 0;

    $quantity = $quantityCol
        ? numberValue($row[$quantityCol] ?? 0)
        : 0;

    $totalRevenue += $revenue;
    $totalQuantity += $quantity;

    if ($orderCol) {
        $orderId = trim((string)($row[$orderCol] ?? ''));

        if ($orderId !== '') {
            $orderIds[$orderId] = true;
        }
    }

    $product = trim((string)($row[$productCol] ?? 'Other'));
    $region = trim((string)($row[$regionCol] ?? 'Other'));
    $category = trim((string)($row[$categoryCol] ?? 'Other'));
    $date = trim((string)($row[$dateCol] ?? 'Other'));

    if ($product === '') $product = 'Other';
    if ($region === '') $region = 'Other';
    if ($category === '') $category = 'Other';
    if ($date === '') $date = 'Other';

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

$totalOrders = $orderCol
    ? count($orderIds)
    : count($rows);

$averageOrderValue = $totalOrders > 0
    ? $totalRevenue / $totalOrders
    : 0;

// TOP CATEGORY
arsort($categoryData);
$topCategory = $categoryData
    ? array_key_first($categoryData)
    : '—';

// REGION CHART DATA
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

// PRODUCT QUANTITY
arsort($productQuantity);

$productQuantityLabels = array_slice(
    array_keys($productQuantity), 0, 8
);

$productQuantityValues = [];

foreach ($productQuantityLabels as $label) {
    $productQuantityValues[] = $productQuantity[$label];
}

// PRODUCT SALES
arsort($productSales);

$productSalesLabels = array_slice(
    array_keys($productSales), 0, 8
);

$productSalesValues = [];

foreach ($productSalesLabels as $label) {
    $productSalesValues[] = $productSales[$label];
}

// SALES OVER TIME
ksort($dateSales);

$dateLabels = array_keys($dateSales);
$dateValues = array_values($dateSales);

// AUTO-GENERATED CHART FROM BUILDER
$chartConfig = $config['main_chart'] ?? [];

$automaticAnalysis = $config['automatic_analysis'] ?? [];

$builderLabels = $chartConfig['labels'] ?? [];
$builderValues = $chartConfig['values'] ?? [];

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
    background: #fff0f6;
    color: #9f2457;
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
    color: #9f2457;
    font-size: 25px;
    overflow-wrap: anywhere;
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
    max-height: 320px;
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
    background: #fff0f6;
    color: #9f2457;
}

.analytics-table-wrap {
    overflow-x: auto;
}

.empty-panel {
    background: white;
    border: 1px solid #eee8ef;
    border-radius: 14px;
    padding: 45px 20px;
    text-align: center;
    margin-top: 20px;
}

.empty-panel strong {
    font-size: 18px;
    color: #514957;
}

.empty-panel p {
    color: #827b88;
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
/* DASHBOARD CUSTOMIZATION PANEL */

.customize-panel {
    background: #fff;
    border: 1px solid #f0dce7;
    border-radius: 14px;
    padding: 24px;
    margin-bottom: 20px;
    box-shadow: 0 3px 12px rgba(159,36,87,.06);
}

.customize-panel h3 {
    color: #9f2457;
    margin-bottom: 20px;
}

.customize-panel label {
    display: block;
    font-weight: 600;
    color: #514957;
    margin: 14px 0 7px;
}

.customize-panel input,
.customize-panel select {
    width: 100%;
    padding: 11px;
    border: 1px solid #e8dce4;
    border-radius: 8px;
    background: #fffafd;
}

.customize-panel input[type="color"] {
    height: 45px;
    cursor: pointer;
}

.customize-panel button {
    margin-top: 18px;
    padding: 11px 20px;
    border: none;
    border-radius: 8px;
    background: #9f2457;
    color: white;
    cursor: pointer;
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

           <div class="dashboard-toolbar">
    <button type="button" class="btn-outline" id="customizeBtn">
        ⚙ Customize
    </button>

    <button type="button" class="btn-outline" id="addChartBtn">
        + Add Chart
    </button>

    <button type="button" class="btn-outline" id="addKpiBtn">
        + Add KPI
    </button>

    <button type="button" class="btn-outline" id="saveChangesBtn">
        Save Changes
    </button>

    <a href="my_dashboards.php" class="btn-outline">
        ← Back
    </a>
</div>
        </div>

        <?php if (!$dataset): ?>

            <div class="empty-panel">
                <strong>Dataset not connected</strong>
                <p>This dashboard does not have a valid saved dataset connection.</p>
            </div>

        <?php elseif (!$rows): ?>

            <div class="empty-panel">
                <strong>No readable dataset records</strong>
                <p>
                    VIZZY could not read records from the selected dataset.
                    Please check that the CSV file exists in uploads/datasets.
                </p>
            </div>

        <?php else: ?>
<div class="customize-panel" id="customizePanel" style="display:none;">

    <h3>Dashboard Customization</h3>

    <label>Dashboard Title</label>
    <input type="text"
           id="editDashboardTitle"
           value="<?= e($dashboard['title']) ?>">

    <label>Chart Type</label>
    <select id="editChartType">
        <option value="bar">Bar Chart</option>
        <option value="line">Line Chart</option>
        <option value="pie">Pie Chart</option>
        <option value="area">Area Chart</option>
        <option value="donut">Donut Chart</option>
    </select>

    <label>Chart Color</label>
    <input type="color"
           id="editChartColor"
           value="<?= e($chartConfig['color'] ?? '#9f2457') ?>">

    <button type="button" id="applyCustomizationBtn">
        Apply Changes
    </button>

</div>
            <div class="analytics-dashboard">
            
                <div class="analytics-header">
                    <h2><?= e($dashboard['title']) ?></h2>
                    <p><?= count($rows) ?> records analysed automatically</p>
                </div>

                <!-- AUTOMATIC KPI CARDS -->
                <div class="analytics-kpis">

                    <article class="analytics-kpi">
                        <small>Total Orders</small>
                        <strong><?= number_format($totalOrders) ?></strong>
                    </article>

                    <article class="analytics-kpi">
                        <small>Total Sales</small>
                        <strong>RM <?= number_format($totalRevenue, 2) ?></strong>
                    </article>

                    <article class="analytics-kpi">
                        <small>Top Category</small>
                        <strong><?= e($topCategory) ?></strong>
                    </article>

                    <article class="analytics-kpi">
                        <small>Average Sales / Order</small>
                        <strong>RM <?= number_format($averageOrderValue, 2) ?></strong>
                    </article>

                </div>

                <div class="analytics-grid">

                    <section class="analytics-chart wide">
                        <h3>
                            <?= e($chartConfig['title'] ?? 'Automatically Generated Sales Chart') ?>
                        </h3>
                        <canvas id="mainChart"></canvas>
                    </section>

                    <?php if ($productQuantity): ?>
                    <section class="analytics-chart">
                        <h3>Total Quantity Sold by Product</h3>
                        <canvas id="quantityChart"></canvas>
                    </section>
                    <?php endif; ?>

                    <?php if ($dateSales): ?>
                    <section class="analytics-chart">
                        <h3>Total Sales Over Time</h3>
                        <canvas id="dateChart"></canvas>
                    </section>
                    <?php endif; ?>

                    <?php if ($productSales): ?>
                    <section class="analytics-chart wide">
                        <h3>Total Sales by Product</h3>
                        <canvas id="productChart"></canvas>
                    </section>
                    <?php endif; ?>

                    <?php if ($regionData): ?>
                    <section class="analytics-chart wide">
                        <h3>Sales by Region and Category</h3>
                        <canvas id="regionChart"></canvas>
                    </section>
                    <?php endif; ?>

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
document.addEventListener('DOMContentLoaded', function () {
// OPEN AND CLOSE CUSTOMIZATION PANEL
let mainChartInstance = null;
const customizeBtn = document.getElementById('customizeBtn');
const customizePanel = document.getElementById('customizePanel');

if (customizeBtn && customizePanel) {

    customizeBtn.addEventListener('click', function () {

        if (customizePanel.style.display === 'none') {
            customizePanel.style.display = 'block';
            customizeBtn.textContent = '✕ Close Customize';
        } else {
            customizePanel.style.display = 'none';
            customizeBtn.textContent = '⚙ Customize';
        }

    });

}
const savedChartOrder = <?= json_encode(
    $config['chart_order'] ?? []
) ?>;

const chartGrid = document.querySelector('.analytics-grid');

savedChartOrder.forEach(chartId => {
    const canvas = document.getElementById(chartId);

    if (canvas && chartGrid) {
        const section = canvas.closest('.analytics-chart');

        if (section) {
            chartGrid.appendChild(section);
        }
    }
});
    // =====================================
    // VIZZY CHART COLOURS
    // =====================================

   const customChartColor = <?= json_encode(
    $chartConfig['color'] ?? '#9f2457'
) ?>;

const palette = [
    customChartColor,
    '#ed86b0',
    '#d9a6d5',
    '#f0c28d',
    '#8ecdc9',
    '#d88da9',
    '#b5a4e8',
    '#a3c8dc'
];

    // =====================================
    // COMMON CHART OPTIONS
    // =====================================

    const commonOptions = {
        responsive: true,
        maintainAspectRatio: true,
        plugins: {
            legend: {
                position: 'bottom'
            }
        }
    };

    // =====================================
    // MAIN AUTOMATIC CHART
    // =====================================

    const mainLabels = <?= json_encode(
        $builderLabels ?: $productSalesLabels,
        JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT
    ) ?>;

    const mainValues = <?= json_encode(
        $builderValues ?: $productSalesValues,
        JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT
    ) ?>;

    const savedChartType = <?= json_encode(
        $chartConfig['type'] ?? 'bar'
    ) ?>;

    const mainChartType = [
        'bar',
        'line',
        'pie',
        'area',
        'donut'
    ].includes(savedChartType) ? savedChartType : 'bar';

    const chartType =
        mainChartType === 'area' ? 'line' :
        mainChartType === 'donut' ? 'doughnut' :
        mainChartType;

    const mainChartCanvas = document.getElementById('mainChart');

    console.log('Main chart labels:', mainLabels);
    console.log('Main chart values:', mainValues);
    console.log('Main chart type:', chartType);

    if (
        mainChartCanvas &&
        Array.isArray(mainLabels) &&
        Array.isArray(mainValues) &&
        mainLabels.length > 0 &&
        mainValues.length > 0
    ) {

        mainChartInstance = new Chart(mainChartCanvas, {
            type: chartType,

            data: {
                labels: mainLabels,

                datasets: [{
                    label: 'Sales',
                    data: mainValues,

                    backgroundColor:
                        chartType === 'pie' || chartType === 'doughnut'
                            ? palette
                            : 'rgba(159,36,87,0.25)',

                    borderColor: customChartColor,
                    borderWidth: 2,

                    borderRadius:
                        chartType === 'bar' ? 5 : 0,

                    fill: mainChartType === 'area',
                    tension: 0.3
                }]
            },

            options: {
                ...commonOptions,

                plugins: {
                    ...commonOptions.plugins,

                    legend: {
                        display:
                            chartType === 'pie' ||
                            chartType === 'doughnut',

                        position: 'bottom'
                    }
                },

                scales:
                    chartType === 'pie' ||
                    chartType === 'doughnut'
                        ? {}
                        : {
                            y: {
                                beginAtZero: true
                            }
                        }
            }
        });

    } else {
        console.warn(
            'Main chart skipped: Canvas or chart data is empty.',
            mainLabels,
            mainValues
        );
    }


    // =====================================
    // QUANTITY BY PRODUCT
    // =====================================

    <?php if ($productQuantity): ?>

    const quantityCanvas =
        document.getElementById('quantityChart');

    if (quantityCanvas) {

        new Chart(quantityCanvas, {
            type: 'bar',

            data: {
                labels: <?= json_encode($productQuantityLabels) ?>,

                datasets: [{
                    label: 'Quantity Sold',

                    data: <?= json_encode($productQuantityValues) ?>,

                    backgroundColor: customChartColor,
                    borderRadius: 5,
                }]
            },

            options: commonOptions
        });
    }

    <?php endif; ?>


    // =====================================
    // SALES OVER TIME
    // =====================================

    <?php if ($dateSales): ?>

    const dateCanvas =
        document.getElementById('dateChart');

    if (dateCanvas) {

        new Chart(dateCanvas, {
            type: 'line',

            data: {
                labels: <?= json_encode($dateLabels) ?>,

                datasets: [{
                    label: 'Total Sales',

                    data: <?= json_encode($dateValues) ?>,

                    borderColor: '#9f2457',
                    backgroundColor: 'rgba(159,36,87,.15)',

                    fill: true,
                    tension: 0.3
                }]
            },

            options: commonOptions
        });
    }

    <?php endif; ?>


    // =====================================
// SALES BY PRODUCT
// =====================================

<?php if ($productSales): ?>

const productCanvas =
    document.getElementById('productChart');

if (productCanvas) {

    new Chart(productCanvas, {
        type: 'bar',

        data: {
            labels: <?= json_encode($productSalesLabels) ?>,

            datasets: [{
                label: 'Total Sales',

                data: <?= json_encode($productSalesValues) ?>,

                backgroundColor: '#ed86b0',
                borderColor: customChartColor,
                borderWidth: 1,
                borderRadius: 5,
                barThickness: 45
            }]
        },

        options: {
            ...commonOptions,

            indexAxis: 'x',

            scales: {
                x: {
                    beginAtZero: true
                },

                y: {
                    beginAtZero: true
                }
            }
        }
    });
}

<?php endif; ?>
    // =====================================
    // SALES BY REGION AND CATEGORY
    // =====================================

    <?php if ($regionData): ?>

    const regionCanvas =
        document.getElementById('regionChart');

    if (regionCanvas) {

        new Chart(regionCanvas, {
            type: 'bar',

            data: {
                labels: <?= json_encode($regionLabels) ?>,

                datasets: <?= json_encode(array_map(
                    function ($dataset, $index) {

                        $colors = [
                            '#9f2457',
                            '#ed86b0',
                            '#d9a6d5',
                            '#f0c28d',
                            '#8ecdc9',
                            '#d88da9',
                            '#b5a4e8',
                            '#a3c8dc'
                        ];

                        return [
                            'label' => $dataset['label'],

                            'data' => $dataset['data'],

                            'backgroundColor' =>
                                $colors[$index % count($colors)]
                        ];
                    },

                    $regionDatasets,
                    array_keys($regionDatasets)
                )) ?>
            },

            options: {
                ...commonOptions,

                scales: {
                    x: {
                        stacked: true
                    },

                    y: {
                        stacked: true,
                        beginAtZero: true
                    }
                }
            }
        });
    }

    <?php endif; ?>


    // =====================================
    // INITIALIZATION COMPLETE
    // =====================================
    // APPLY DASHBOARD CUSTOMIZATION

const applyBtn = document.getElementById('applyCustomizationBtn');

if (applyBtn) {
    applyBtn.addEventListener('click', function () {

        const newTitle = document.getElementById('editDashboardTitle').value;
        const newType = document.getElementById('editChartType').value;
        const newColor = document.getElementById('editChartColor').value;

        // Update dashboard title
        document.querySelectorAll('.dash-topline h1, .analytics-header h2')
            .forEach(element => {
                element.textContent = newTitle;
            });

        // Update chart title
        const chartHeading = document.querySelector('#mainChart')
            .closest('.analytics-chart')
            .querySelector('h3');

        chartHeading.textContent = newTitle + ' - Sales Chart';

        // Update chart type and colour
        if (mainChartInstance) {

            const chartType =
                newType === 'area' ? 'line' :
                newType === 'donut' ? 'doughnut' :
                newType;

            mainChartInstance.config.type = chartType;

            mainChartInstance.data.datasets[0].backgroundColor =
                (chartType === 'pie' || chartType === 'doughnut')
                    ? [newColor, '#ed86b0', '#d9a6d5', '#f0c28d']
                    : newColor;

            mainChartInstance.data.datasets[0].borderColor = newColor;

            mainChartInstance.data.datasets[0].fill = newType === 'area';

            mainChartInstance.update();
        }

        alert('Dashboard customization applied!');
    });
}
    console.log('VIZZY chart initialization completed.');

});
</script>

<?php endif; ?>


    </main>
</div>

<?php require 'partials_footer.php'; ?>
