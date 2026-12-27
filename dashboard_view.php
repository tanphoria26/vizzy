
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

    if (!empty($dataset['file_path'])) {
        $savedPath = $dataset['file_path'];

        if (preg_match('/^(?:[A-Za-z]:[\/\\\\]|\/)/', $savedPath)) {
            $possiblePaths[] = $savedPath;
        } else {
            $possiblePaths[] = $projectRoot . DIRECTORY_SEPARATOR . $savedPath;
        }
    }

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

    // FALLBACK: content_json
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

// BUILDER CONFIGURATION
$chartConfig = $config['main_chart'] ?? [];

$builderLabels = $chartConfig['labels'] ?? [];
$builderValues = $chartConfig['values'] ?? [];

$pageTitle = $dashboard['title'];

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
    transition: outline .15s ease;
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
    cursor: pointer;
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

/* CUSTOMIZATION PANEL */

.customize-panel {
    position: relative;
    z-index: 10;
    pointer-events: auto;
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

.customize-panel h4 {
    color: #514957;
    margin-top: 18px;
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
    padding: 4px;
}

.customize-panel button {
    position: relative;
    z-index: 11;
    pointer-events: auto;
    margin-top: 18px;
    padding: 11px 20px;
    border: none;
    border-radius: 8px;
    background: #9f2457;
    color: white;
    cursor: pointer;
}

.customize-panel button:hover {
    background: #7f1d46;
}

#chartSelectionMessage {
    color: #827b88;
    margin-top: 15px;
}

.dashboard-toolbar {
    display: flex;
    flex-wrap: wrap;
    gap: 8px;
    align-items: center;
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

@media(max-width: 550px) {
    .dashboard-toolbar {
        width: 100%;
    }
}

@media print {
    .side-nav,
    .dashboard-toolbar,
    .crumb,
    .customize-panel {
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

                <div id="chartOptions" style="display:none;">

                    <hr>

                    <h4>Selected Chart</h4>
                    <p id="selectedChartName">No chart selected</p>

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
                           value="#9f2457">

                    <button type="button" id="applyCustomizationBtn">
                        Apply Changes
                    </button>

                </div>

                <p id="chartSelectionMessage">
                    Click any chart to customize its appearance.
                </p>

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

    // =====================================
    // GLOBAL VARIABLES
    // =====================================

    let selectedChartCanvas = null;

    const chartInstances = {};

    const savedChartSettings = <?= json_encode(
        (object)($config['chart_settings'] ?? []),
        JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT
    ) ?>;

    const savedChartOrder = <?= json_encode(
        $config['chart_order'] ?? [],
        JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT
    ) ?>;

    const dashboardId = <?= json_encode((int)$dashboard['id']) ?>;

    const originalConfig = <?= json_encode(
        $config ?? [],
        JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT
    ) ?>;

    const dashboardDescription = <?= json_encode(
        $dashboard['description'] ?? '',
        JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT
    ) ?>;

    const dashboardCategory = <?= json_encode(
        $dashboard['template_key'] ?? 'sales'
    ) ?>;

    const chartInstancesPalette = [
        '#9f2457',
        '#ed86b0',
        '#d9a6d5',
        '#f0c28d',
        '#8ecdc9',
        '#d88da9',
        '#b5a4e8',
        '#a3c8dc'
    ];

    const defaultColor = <?= json_encode(
        $chartConfig['color'] ?? '#9f2457'
    ) ?>;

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
    // GET SAVED SETTINGS
    // =====================================

    function getChartSettings(chartId, defaultType) {

        const setting = savedChartSettings[chartId] || {};

        return {
            type: setting.type || defaultType,
            color: setting.color || defaultColor
        };
    }

    // =====================================
    // CONVERT CHART TYPE
    // =====================================

    function convertChartType(type) {

        if (type === 'area') return 'line';
        if (type === 'donut') return 'doughnut';

        return type;
    }

    // =====================================
    // GENERATE DOUGHNUT / PIE COLOURS
    // =====================================

    function getMultiChartColors(color, count) {

        const colors = [];

        for (let i = 0; i < count; i++) {

            if (i === 0) {
                colors.push(color);
            } else {
                colors.push(
                    chartInstancesPalette[
                        (i - 1) % chartInstancesPalette.length
                    ]
                );
            }
        }

        return colors;
    }

    // =====================================
    // APPLY CHART APPEARANCE
    // =====================================

    function applyChartAppearance(chart, type, color) {

        const convertedType = convertChartType(type);

        chart.config.type = convertedType;

        chart.data.datasets.forEach(dataset => {

            if (
                convertedType === 'pie' ||
                convertedType === 'doughnut'
            ) {

                dataset.backgroundColor = getMultiChartColors(
                    color,
                    chart.data.labels.length
                );

                dataset.borderColor = '#ffffff';
                dataset.borderWidth = 2;

            } else {

                dataset.backgroundColor =
                    type === 'area' ? color + '40' : color;

                dataset.borderColor = color;
                dataset.borderWidth = 2;
                dataset.fill = type === 'area';
            }

        });

        if (
            convertedType === 'pie' ||
            convertedType === 'doughnut'
        ) {

            chart.options.scales = {};

            chart.options.plugins.legend.display = true;

        } else {

            chart.options.scales = {
                x: {
                    stacked: chart.canvas.id === 'regionChart'
                },
                y: {
                    beginAtZero: true,
                    stacked: chart.canvas.id === 'regionChart'
                }
            };

            chart.options.plugins.legend.display =
                chart.canvas.id === 'regionChart';
        }

        chart.update();
    }

    // =====================================
    // CUSTOMIZATION PANEL
    // =====================================

    const customizeBtn = document.getElementById('customizeBtn');
    const customizePanel = document.getElementById('customizePanel');

    if (customizeBtn && customizePanel) {

        customizeBtn.addEventListener('click', function () {

            const isHidden =
                customizePanel.style.display === 'none' ||
                getComputedStyle(customizePanel).display === 'none';

            customizePanel.style.display =
                isHidden ? 'block' : 'none';

            customizeBtn.textContent =
                isHidden ? '✕ Close Customize' : '⚙ Customize';

        });
    }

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

    const mainSaved = getChartSettings(
        'mainChart',
        <?= json_encode($chartConfig['type'] ?? 'bar') ?>
    );

    const mainCanvas = document.getElementById('mainChart');

    if (
        mainCanvas &&
        Array.isArray(mainLabels) &&
        Array.isArray(mainValues) &&
        mainLabels.length > 0 &&
        mainValues.length > 0
    ) {

        const mainType = convertChartType(mainSaved.type);

        chartInstances.mainChart = new Chart(mainCanvas, {

            type: mainType,

            data: {
                labels: mainLabels,

                datasets: [{
                    label: 'Sales',
                    data: mainValues,

                    backgroundColor:
                        mainType === 'pie' || mainType === 'doughnut'
                            ? getMultiChartColors(
                                mainSaved.color,
                                mainLabels.length
                            )
                            : mainSaved.type === 'area'
                                ? mainSaved.color + '40'
                                : mainSaved.color,

                    borderColor:
                        mainType === 'pie' || mainType === 'doughnut'
                            ? '#ffffff'
                            : mainSaved.color,

                    borderWidth: 2,
                    borderRadius: mainType === 'bar' ? 5 : 0,
                    fill: mainSaved.type === 'area',
                    tension: 0.3
                }]
            },

            options: {
                ...commonOptions,

                plugins: {
                    ...commonOptions.plugins,
                    legend: {
                        display:
                            mainType === 'pie' ||
                            mainType === 'doughnut',
                        position: 'bottom'
                    }
                },

                scales:
                    mainType === 'pie' || mainType === 'doughnut'
                        ? {}
                        : {
                            y: {
                                beginAtZero: true
                            }
                        }
            }
        });
    }

    // =====================================
    // QUANTITY BY PRODUCT
    // =====================================

    <?php if ($productQuantity): ?>

    const quantitySaved = getChartSettings('quantityChart', 'bar');

    const quantityCanvas =
        document.getElementById('quantityChart');

    if (quantityCanvas) {

        const quantityLabels = <?= json_encode($productQuantityLabels) ?>;
        const quantityValues = <?= json_encode($productQuantityValues) ?>;

        const quantityType = convertChartType(quantitySaved.type);

        chartInstances.quantityChart = new Chart(quantityCanvas, {

            type: quantityType,

            data: {
                labels: quantityLabels,

                datasets: [{
                    label: 'Quantity Sold',
                    data: quantityValues,

                    backgroundColor:
                        quantityType === 'pie' || quantityType === 'doughnut'
                            ? getMultiChartColors(
                                quantitySaved.color,
                                quantityLabels.length
                            )
                            : quantitySaved.type === 'area'
                                ? quantitySaved.color + '40'
                                : quantitySaved.color,

                    borderColor:
                        quantityType === 'pie' || quantityType === 'doughnut'
                            ? '#ffffff'
                            : quantitySaved.color,

                    borderWidth: 2,
                    borderRadius: 5,
                    fill: quantitySaved.type === 'area',
                    tension: 0.3
                }]
            },

            options: {
                ...commonOptions,

                plugins: {
                    ...commonOptions.plugins,
                    legend: {
                        display:
                            quantityType === 'pie' ||
                            quantityType === 'doughnut',
                        position: 'bottom'
                    }
                },

                scales:
                    quantityType === 'pie' || quantityType === 'doughnut'
                        ? {}
                        : { y: { beginAtZero: true } }
            }
        });
    }

    <?php endif; ?>

    // =====================================
    // SALES OVER TIME
    // =====================================

    <?php if ($dateSales): ?>

    const dateSaved = getChartSettings('dateChart', 'line');

    const dateCanvas = document.getElementById('dateChart');

    if (dateCanvas) {

        const dateLabels = <?= json_encode($dateLabels) ?>;
        const dateValues = <?= json_encode($dateValues) ?>;

        const dateType = convertChartType(dateSaved.type);

        chartInstances.dateChart = new Chart(dateCanvas, {

            type: dateType,

            data: {
                labels: dateLabels,

                datasets: [{
                    label: 'Total Sales',
                    data: dateValues,

                    borderColor: dateSaved.color,

                    backgroundColor:
                        dateType === 'pie' || dateType === 'doughnut'
                            ? getMultiChartColors(
                                dateSaved.color,
                                dateLabels.length
                            )
                            : dateSaved.type === 'area'
                                ? dateSaved.color + '40'
                                : dateSaved.color,

                    borderWidth: 2,
                    fill: dateSaved.type === 'area',
                    tension: 0.3
                }]
            },

            options: {
                ...commonOptions,

                plugins: {
                    ...commonOptions.plugins,
                    legend: {
                        display:
                            dateType === 'pie' ||
                            dateType === 'doughnut',
                        position: 'bottom'
                    }
                },

                scales:
                    dateType === 'pie' || dateType === 'doughnut'
                        ? {}
                        : { y: { beginAtZero: true } }
            }
        });
    }

    <?php endif; ?>

    // =====================================
    // SALES BY PRODUCT
    // =====================================

    <?php if ($productSales): ?>

    const productSaved = getChartSettings('productChart', 'bar');

    const productCanvas =
        document.getElementById('productChart');

    if (productCanvas) {

        const productLabels = <?= json_encode($productSalesLabels) ?>;
        const productValues = <?= json_encode($productSalesValues) ?>;

        const productType = convertChartType(productSaved.type);

        chartInstances.productChart = new Chart(productCanvas, {

            type: productType,

            data: {
                labels: productLabels,

                datasets: [{
                    label: 'Total Sales',
                    data: productValues,

                    backgroundColor:
                        productType === 'pie' || productType === 'doughnut'
                            ? getMultiChartColors(
                                productSaved.color,
                                productLabels.length
                            )
                            : productSaved.type === 'area'
                                ? productSaved.color + '40'
                                : productSaved.color,

                    borderColor:
                        productType === 'pie' || productType === 'doughnut'
                            ? '#ffffff'
                            : productSaved.color,

                    borderWidth: 2,
                    borderRadius: 5,
                    barThickness: 45,
                    fill: productSaved.type === 'area',
                    tension: 0.3
                }]
            },

            options: {
                ...commonOptions,

                indexAxis: 'x',

                plugins: {
                    ...commonOptions.plugins,
                    legend: {
                        display:
                            productType === 'pie' ||
                            productType === 'doughnut',
                        position: 'bottom'
                    }
                },

                scales:
                    productType === 'pie' || productType === 'doughnut'
                        ? {}
                        : {
                            x: { beginAtZero: true },
                            y: { beginAtZero: true }
                        }
            }
        });
    }

    <?php endif; ?>

    // =====================================
    // SALES BY REGION AND CATEGORY
    // =====================================

    <?php if ($regionData): ?>

    const regionSaved = getChartSettings('regionChart', 'bar');

    const regionCanvas =
        document.getElementById('regionChart');

    if (regionCanvas) {

        const regionLabels = <?= json_encode($regionLabels) ?>;

        const regionType = convertChartType(regionSaved.type);

        const regionDatasets = <?= json_encode(array_map(
            function ($dataset) {
                return [
                    'label' => $dataset['label'],
                    'data' => $dataset['data']
                ];
            },
            $regionDatasets
        )) ?>;

        regionDatasets.forEach((dataset, index) => {

            if (
                regionType === 'pie' ||
                regionType === 'doughnut'
            ) {

                dataset.backgroundColor = getMultiChartColors(
                    regionSaved.color,
                    regionLabels.length
                );

                dataset.borderColor = '#ffffff';
                dataset.borderWidth = 2;

            } else {

                dataset.backgroundColor =
                    chartInstancesPalette[
                        index % chartInstancesPalette.length
                    ];

                dataset.borderColor = dataset.backgroundColor;
            }
        });

        chartInstances.regionChart = new Chart(regionCanvas, {

            type: regionType,

            data: {
                labels: regionLabels,
                datasets: regionDatasets
            },

            options: {
                ...commonOptions,

                plugins: {
                    ...commonOptions.plugins,
                    legend: {
                        display: true,
                        position: 'bottom'
                    }
                },

                scales:
                    regionType === 'pie' || regionType === 'doughnut'
                        ? {}
                        : {
                            x: { stacked: true },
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
    // RESTORE SAVED CHART ORDER
    // =====================================

    const chartGrid = document.querySelector('.analytics-grid');

    if (chartGrid && Array.isArray(savedChartOrder)) {

        savedChartOrder.forEach(chartId => {

            const canvas = document.getElementById(chartId);

            if (canvas) {

                const section = canvas.closest('.analytics-chart');

                if (section) {
                    chartGrid.appendChild(section);
                }
            }
        });
    }

    // =====================================
    // SELECT CHART
    // =====================================

    document.querySelectorAll('.analytics-chart canvas')
        .forEach(canvas => {

            canvas.addEventListener('click', function () {

                const chart = Chart.getChart(this);

                if (!chart) return;

                selectedChartCanvas = this;

                document.querySelectorAll('.analytics-chart')
                    .forEach(section => {
                        section.style.outline = 'none';
                    });

                const section = this.closest('.analytics-chart');

                section.style.outline = '2px solid #9f2457';
                section.style.borderRadius = '12px';

                const chartOptions =
                    document.getElementById('chartOptions');

                if (chartOptions) {
                    chartOptions.style.display = 'block';
                }

                const selectedName =
                    document.getElementById('selectedChartName');

                if (selectedName) {
                    selectedName.textContent =
                        section.querySelector('h3')?.textContent ||
                        'Selected Chart';
                }

                const selectionMessage =
                    document.getElementById('chartSelectionMessage');

                if (selectionMessage) {
                    selectionMessage.style.display = 'none';
                }

                const setting = savedChartSettings[this.id] || {};

                const currentType =
                    setting.type ||
                    (chart.config.type === 'doughnut'
                        ? 'donut'
                        : chart.config.type);

                document.getElementById('editChartType').value =
                    currentType;

                const currentColor =
                    setting.color ||
                    chart.data.datasets[0].borderColor ||
                    defaultColor;

                if (/^#[0-9a-f]{6}$/i.test(currentColor)) {
                    document.getElementById('editChartColor').value =
                        currentColor;
                }

            });
        });

    // =====================================
    // APPLY CUSTOMIZATION
    // =====================================

    const applyBtn =
        document.getElementById('applyCustomizationBtn');

    if (applyBtn) {

        applyBtn.addEventListener('click', function (event) {

            event.preventDefault();

            const titleInput =
                document.getElementById('editDashboardTitle');

            const newTitle = titleInput.value.trim();

            if (newTitle !== '') {

                document.querySelectorAll(
                    '.dash-topline h1, .analytics-header h2'
                ).forEach(element => {
                    element.textContent = newTitle;
                });
            }

            if (!selectedChartCanvas) {
                alert('Please select a chart first.');
                return;
            }

            const chart = Chart.getChart(selectedChartCanvas);

            if (!chart) {
                alert('Selected chart could not be found.');
                return;
            }

            const newType =
                document.getElementById('editChartType').value;

            const newColor =
                document.getElementById('editChartColor').value;

            // Save selected chart settings in memory.
            savedChartSettings[selectedChartCanvas.id] = {
                type: newType,
                color: newColor
            };

            // Apply the selected chart settings.
            applyChartAppearance(chart, newType, newColor);

            alert('Selected chart updated successfully!');
        });
    }

    // =====================================
    // SAVE DASHBOARD CHANGES
    // =====================================

    const saveChangesBtn =
        document.getElementById('saveChangesBtn');

    if (saveChangesBtn) {

        saveChangesBtn.addEventListener('click', async function () {

            const title =
                document.getElementById('editDashboardTitle').value.trim();

            if (!title) {
                alert('Please enter a dashboard title.');
                return;
            }

            const chartOrder = Array.from(
                document.querySelectorAll(
                    '.analytics-grid .analytics-chart'
                )
            ).map(section => {

                const canvas = section.querySelector('canvas');

                return canvas ? canvas.id : null;

            }).filter(Boolean);

            const payload = {

                dashboard_id: dashboardId,

                title: title,

                description: dashboardDescription,

                category: dashboardCategory,

                config: {
                    ...originalConfig,
                    chart_settings: savedChartSettings,
                    chart_order: chartOrder
                }
            };

            saveChangesBtn.disabled = true;
            saveChangesBtn.textContent = 'Saving...';

            try {

                const response = await fetch('save_dashboard.php', {

                    method: 'POST',

                    headers: {
                        'Content-Type': 'application/json'
                    },

                    body: JSON.stringify(payload)

                });

                const result = await response.json();

                if (!response.ok || !result.success) {
                    throw new Error(
                        result.message || 'Unable to save dashboard.'
                    );
                }

                alert('Dashboard changes saved successfully!');

            } catch (error) {

                console.error('Save error:', error);

                alert('Save failed: ' + error.message);

            } finally {

                saveChangesBtn.disabled = false;
                saveChangesBtn.textContent = 'Save Changes';

            }
        });
    }

    console.log('VIZZY chart initialization completed.');

});
</script>



        <?php endif; ?>

    </main>
</div>

<?php require 'partials_footer.php'; ?>
