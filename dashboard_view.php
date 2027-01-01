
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

// AUTOMATIC CATEGORY SLICERS (date/time and identifier columns are excluded)
$slicerColumns = [];
foreach ($headers as $header) {
    $headerLower = strtolower(trim((string)$header));
    if ($headerLower === '' || preg_match('/(^|[^a-z])(date|time|month|year|timestamp|id|uuid|email|phone|url|address|description|notes?)([^a-z]|$)/i', $headerLower)) {
        continue;
    }

    $uniqueValues = [];
    $nonEmptyCount = 0;
    $allNumeric = true;
    foreach ($rows as $row) {
        $value = trim((string)($row[$header] ?? ''));
        if ($value === '') continue;
        $nonEmptyCount++;
        $uniqueValues[$value] = true;
        if (!is_numeric(str_replace([',', 'RM', '$', ' '], '', $value))) $allNumeric = false;
        if (count($uniqueValues) > 30) break;
    }

    $uniqueCount = count($uniqueValues);
    if ($uniqueCount >= 2 && $uniqueCount <= 30 && !$allNumeric && $nonEmptyCount > 0 && ($uniqueCount / max(1, $nonEmptyCount)) <= 0.8) {
        $slicerColumns[] = [
            'name' => $header,
            'values' => array_keys($uniqueValues)
        ];
    }
}

// ==================================================
// DYNAMIC CHART DEFINITIONS - BUILT FROM THIS DATASET
// ==================================================
// Each useful dataset field gets its own chart. Identifier-like columns are
// intentionally skipped because charting unique IDs/emails/phone numbers is
// not meaningful. Numeric fields are analysed by a categorical dimension.
$dynamicChartDefinitions = [];
$excludedAnalyticalHeaders = [];
$dimensionCandidates = array_values(array_filter(
    [$productCol, $categoryCol, $regionCol],
    function ($column) { return $column !== null; }
));
$primaryDimension = $dimensionCandidates[0] ?? null;

$costCol = findColumn($headers, [
    'total cost', 'unit cost', 'purchase cost', 'cost of goods', 'cogs', 'cost'
]);
$costIsUnit = $costCol && stripos($costCol, 'unit') !== false;

foreach ($headers as $header) {
    $headerName = trim((string)$header);
    if ($headerName === '') continue;

    // Unique identifiers and contact details are not useful chart dimensions.
    if (preg_match('/(^|[^a-z])(id|uuid|email|phone|mobile|url|address|postcode|postal code)([^a-z]|$)/i', $headerName)) {
        $excludedAnalyticalHeaders[] = $headerName;
        continue;
    }

    $values = [];
    $numericCount = 0;
    $dateCount = 0;
    $nonEmptyCount = 0;
    foreach ($rows as $row) {
        $raw = trim((string)($row[$headerName] ?? ''));
        if ($raw === '') continue;
        $nonEmptyCount++;
        $values[$raw] = true;
        $clean = str_replace([',', 'RM', '$', '£', '€', ' '], '', $raw);
        if ($clean !== '' && is_numeric($clean)) $numericCount++;
        if (preg_match('/\d{1,4}[-\/.]\d{1,2}([-\/.]\d{1,4})?/', $raw) && strtotime($raw) !== false) $dateCount++;
    }

    if ($nonEmptyCount === 0) continue;

    $headerLooksDate = preg_match('/date|month|year|time|timestamp/i', $headerName);
    $isDate = $headerLooksDate || ($dateCount / $nonEmptyCount >= 0.75);
    $isNumeric = !$isDate && ($numericCount / $nonEmptyCount >= 0.75);
    $uniqueCount = count($values);

    if ($isDate) {
        $dynamicChartDefinitions[] = [
            'column' => $headerName,
            'dimension' => $headerName,
            'metric' => $revenueCol,
            'kind' => 'date',
            'title' => ($revenueCol ? 'Sales Trend by ' : 'Records Over ') . $headerName,
            'label' => $revenueCol ? 'Total Sales' : 'Number of Records'
        ];
        continue;
    }

    if ($isNumeric) {
        // Numeric measure chart: sum the measure by the most useful category.
        $dimension = $primaryDimension;
        if (!$dimension) {
            // Fall back to a value-frequency chart for numeric-only datasets.
            $dimension = $headerName;
            $kind = 'numeric_frequency';
        } else {
            $kind = 'numeric_measure';
        }
        $dynamicChartDefinitions[] = [
            'column' => $headerName,
            'dimension' => $dimension,
            'metric' => $headerName,
            'kind' => $kind,
            'title' => $headerName . ($kind === 'numeric_frequency' ? ' Distribution' : ' by ' . $dimension),
            'label' => $kind === 'numeric_frequency' ? 'Number of Records' : 'Total ' . $headerName
        ];
        continue;
    }

    // Categorical fields with excessive unique values are usually free text.
    if ($uniqueCount > 40 || ($uniqueCount / max(1, $nonEmptyCount)) > 0.85) {
        $excludedAnalyticalHeaders[] = $headerName;
        continue;
    }

    $dynamicChartDefinitions[] = [
        'column' => $headerName,
        'dimension' => $headerName,
        'metric' => $revenueCol,
        'kind' => 'category',
        'title' => ($revenueCol ? 'Sales by ' : 'Records by ') . $headerName,
        'label' => $revenueCol ? 'Total Sales' : 'Number of Records'
    ];
}

// Add a real gross sales margin chart only when both sales and cost columns exist.
if ($revenueCol && $costCol) {
    $dynamicChartDefinitions[] = [
        'column' => '__sales_margin__',
        'dimension' => $primaryDimension ?: ($productCol ?: $categoryCol ?: $regionCol),
        'metric' => '__sales_margin__',
        'kind' => 'margin',
        'title' => 'Sales Margin by ' . ($primaryDimension ?: 'Record'),
        'label' => 'Sales Margin (%)'
    ];
}

// BUILDER CONFIGURATION
$chartConfig = $config['main_chart'] ?? [];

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

.analytics-chart .chart-card-header {
    display: flex;
    align-items: flex-start;
    justify-content: space-between;
    gap: 12px;
    margin-bottom: 12px;
}
.analytics-chart .chart-card-header h3 { margin: 0; }
.vizzy-remove-chart {
    flex: 0 0 auto;
    border: 1px solid #f0cbd8;
    background: #fff5f8;
    color: #9f2457;
    border-radius: 7px;
    padding: 6px 10px;
    font-size: 12px;
    font-weight: 600;
    cursor: pointer;
}
.vizzy-remove-chart:hover { background: #9f2457; color: #fff; }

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

/* CSV CATEGORY SLICERS */
.vizzy-slicer-panel {
    background: #fff;
    border: 1px solid #eee8ef;
    border-radius: 12px;
    padding: 18px;
    margin-bottom: 14px;
    box-shadow: 0 2px 8px rgba(0,0,0,.04);
}
.vizzy-slicer-heading {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 12px;
    margin-bottom: 14px;
}
.vizzy-slicer-heading h3 { margin: 0 0 5px; color: #514957; font-size: 16px; }
.vizzy-slicer-heading p { margin: 0; color: #827b88; font-size: 13px; }
.vizzy-slicer-heading button {
    border: 1px solid #9f2457; border-radius: 8px; padding: 9px 13px;
    background: #fff; color: #9f2457; cursor: pointer; white-space: nowrap;
}
.vizzy-slicer-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(180px, 1fr)); gap: 12px; }
.vizzy-slicer { display: block; min-width: 0; }
.vizzy-slicer span { display: block; margin-bottom: 6px; color: #514957; font-size: 13px; font-weight: 600; }
.vizzy-slicer select { width: 100%; padding: 10px; border: 1px solid #e8dce4; border-radius: 8px; background: #fffafd; color: #514957; }

.vizzy-crossfilter-bar {
    display: flex; align-items: center; justify-content: space-between; gap: 12px;
    flex-wrap: wrap; margin: 0 0 16px; padding: 10px 13px;
    border: 1px solid #eadde5; border-radius: 9px; background: #fffafd;
}
.vizzy-crossfilter-bar p { margin: 0; color: #756b77; font-size: 13px; }
.vizzy-crossfilter-bar button {
    border: 1px solid #9f2457; border-radius: 8px; padding: 8px 12px;
    background: #9f2457; color: #fff; cursor: pointer; white-space: nowrap;
}
.vizzy-crossfilter-bar button:disabled { opacity: .45; cursor: not-allowed; }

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
                    <p><span id="filteredRecordCount"><?= count($rows) ?></span> records analysed automatically</p>
                </div>

                <?php if ($slicerColumns): ?>
                <section class="vizzy-slicer-panel" aria-label="Dataset filters">
                    <div class="vizzy-slicer-heading">
                        <div>
                            <h3>Filter your data</h3>
                            <p>Filters are generated automatically from categories in your uploaded CSV.</p>
                        </div>
                        <button type="button" id="resetSlicersBtn">Reset Filters</button>
                    </div>
                    <div class="vizzy-slicer-grid" id="vizzySlicerGrid">
                        <?php foreach ($slicerColumns as $index => $slicer): ?>
                            <label class="vizzy-slicer">
                                <span><?= e($slicer['name']) ?></span>
                                <select class="vizzy-slicer-select" data-column="<?= e($slicer['name']) ?>">
                                    <option value="">All <?= e($slicer['name']) ?></option>
                                    <?php foreach ($slicer['values'] as $value): ?>
                                        <option value="<?= e($value) ?>"><?= e($value) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </label>
                        <?php endforeach; ?>
                    </div>
                </section>
                <?php endif; ?>

                <div class="vizzy-crossfilter-bar" aria-live="polite">
                    <p id="vizzyCrossfilterStatus">Tip: Click a chart segment or bar to filter the whole dashboard.</p>
                    <button type="button" id="clearChartSelectionBtn" disabled>Clear Selection</button>
                </div>

                <!-- AUTOMATIC KPI CARDS -->
                <div class="analytics-kpis">

                    <article class="analytics-kpi">
                        <small>Total Orders</small>
                        <strong id="kpiTotalOrders"><?= number_format($totalOrders) ?></strong>
                    </article>

                    <article class="analytics-kpi">
                        <small>Total Sales</small>
                        <strong id="kpiTotalRevenue">RM <?= number_format($totalRevenue, 2) ?></strong>
                    </article>

                    <article class="analytics-kpi">
                        <small>Top Category</small>
                        <strong id="kpiTopCategory"><?= e($topCategory) ?></strong>
                    </article>

                    <article class="analytics-kpi">
                        <small>Average Sales / Order</small>
                        <strong id="kpiAverageOrder">RM <?= number_format($averageOrderValue, 2) ?></strong>
                    </article>

                </div>

                <div class="analytics-grid">

                    <section class="analytics-chart wide">
                        <h3>
                            <?= e($chartConfig['title'] ?? 'Generated Sales Chart') ?>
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

                    <section class="analytics-chart wide" id="dynamicInsightsPanel">
                        <h3>Automatic Dataset Insights</h3>
                        <p style="color:#827b88;font-size:13px;margin:-5px 0 16px;">
                            VIZZY analyses each useful column in the uploaded file. Charts change automatically when you upload a different dataset.
                        </p>
                        <div class="analytics-grid" id="dynamicChartsGrid">
                            <?php foreach ($dynamicChartDefinitions as $dynamicIndex => $definition): ?>
                                <section class="analytics-chart">
                                    <h3><?= e($definition['title']) ?></h3>
                                    <canvas id="dynamicChart<?= (int)$dynamicIndex ?>"></canvas>
                                </section>
                            <?php endforeach; ?>
                            <?php if (!$dynamicChartDefinitions): ?>
                                <p style="color:#827b88;">No suitable columns were found for automatic chart generation.</p>
                            <?php endif; ?>
                        </div>
                        <?php if ($excludedAnalyticalHeaders): ?>
                            <p style="color:#827b88;font-size:12px;margin:14px 0 0;">
                                Identifier/free-text columns not charted: <?= e(implode(', ', array_unique($excludedAnalyticalHeaders))) ?>. These remain available in Dataset Preview.
                            </p>
                        <?php endif; ?>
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

    const savedHiddenCharts = <?= json_encode(
        $config['hidden_charts'] ?? [],
        JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT
    ) ?>;
    const hiddenCharts = new Set(Array.isArray(savedHiddenCharts) ? savedHiddenCharts : []);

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

    // Original uploaded CSV records power every slicer and filtered visual.
    const sourceRows = <?= json_encode($rows, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT | JSON_INVALID_UTF8_SUBSTITUTE) ?>;
    const dataHeaders = <?= json_encode($headers, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT | JSON_INVALID_UTF8_SUBSTITUTE) ?>;
    const dataColumns = <?= json_encode([
        'product' => $productCol,
        'region' => $regionCol,
        'category' => $categoryCol,
        'quantity' => $quantityCol,
        'revenue' => $revenueCol,
        'date' => $dateCol,
        'order' => $orderCol,
        'cost' => $costCol
    ], JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT | JSON_INVALID_UTF8_SUBSTITUTE) ?>;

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
    // POWER BI-STYLE CROSS-FILTERING + HIGHLIGHTING
    // =====================================
    const slicerSelects = Array.from(document.querySelectorAll('.vizzy-slicer-select'));
    const chartFilters = {};

    const crossfilterDimensions = {
        productChart: () => dataColumns.product,
        quantityChart: () => dataColumns.product,
        dateChart: () => dataColumns.date
    };

    // Definitions are generated server-side from the actual uploaded file.
    const dynamicChartDefinitions = <?= json_encode(
        $dynamicChartDefinitions,
        JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT | JSON_INVALID_UTF8_SUBSTITUTE
    ) ?>;
    const dynamicChartInstances = {};
    const dynamicCostIsUnit = <?= json_encode((bool)$costIsUnit) ?>;

    function dynamicNumber(value) {
        if (value === null || value === undefined || String(value).trim() === '') return 0;
        const n = parseFloat(String(value).replace(/[^0-9.\-]/g, ''));
        return Number.isFinite(n) ? n : 0;
    }

    function getRowsForDynamicChart(definition) {
        const filters = { ...getSlicerFilters(), ...chartFilters };
        // Keep the clicked chart's own dimension visible so it can highlight
        // the selected category instead of collapsing to one bar.
        if (definition.dimension) delete filters[definition.dimension];
        return sourceRows.filter(row => Object.entries(filters).every(([column, value]) =>
            String(row[column] ?? '').trim() === String(value).trim()
        ));
    }

    function buildDynamicChartData(definition, rows) {
        const totals = {};
        const dimension = definition.dimension;
        if (!dimension) return { labels: [], values: [] };

        rows.forEach((row, index) => {
            let label = String(row[dimension] ?? '').trim() || 'Other';
            let value = 1;

            if (definition.kind === 'margin') {
                const sales = dynamicNumber(row[dataColumns.revenue]);
                const cost = dynamicNumber(row[dataColumns.cost]) * (dynamicCostIsUnit ? dynamicNumber(row[dataColumns.quantity]) : 1);
                if (sales <= 0) return;
                if (!totals[label]) totals[label] = { sales: 0, cost: 0 };
                totals[label].sales += sales;
                totals[label].cost += cost;
                return;
            }

            if (definition.kind === 'numeric_frequency') {
                label = String(row[definition.column] ?? '').trim() || '0';
                value = 1;
            } else if (definition.metric) {
                value = dynamicNumber(row[definition.metric]);
            }

            totals[label] = (totals[label] || 0) + value;
        });

        let entries;
        if (definition.kind === 'margin') {
            entries = Object.entries(totals).map(([label, values]) => [
                label,
                values.sales > 0 ? ((values.sales - values.cost) / values.sales) * 100 : 0
            ]);
        } else {
            entries = Object.entries(totals);
        }

        if (definition.kind === 'date') entries.sort((a, b) => a[0].localeCompare(b[0]));
        else entries.sort((a, b) => b[1] - a[1]);
        if (entries.length > 15) entries = entries.slice(0, 15);
        return { labels: entries.map(item => item[0]), values: entries.map(item => item[1]) };
    }

    function renderDynamicCharts() {
        dynamicChartDefinitions.forEach((definition, index) => {
            const canvas = document.getElementById('dynamicChart' + index);
            if (!canvas) return;
            const initial = buildDynamicChartData(definition, sourceRows);
            if (!initial.labels.length) {
                const section = canvas.closest('.analytics-chart');
                if (section) section.style.display = 'none';
                return;
            }
            const color = chartInstancesPalette[index % chartInstancesPalette.length];
            dynamicChartInstances['dynamicChart' + index] = new Chart(canvas, {
                type: definition.kind === 'date' ? 'line' : 'bar',
                data: {
                    labels: initial.labels,
                    datasets: [{
                        label: definition.label,
                        data: initial.values,
                        backgroundColor: initial.labels.map(() => color),
                        borderColor: initial.labels.map(() => color),
                        borderWidth: 1.5,
                        borderRadius: 4,
                        fill: false,
                        tension: 0.3
                    }]
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: true,
                    onClick: (event, active) => {
                        if (!active || !active.length) return;
                        const label = dynamicChartInstances['dynamicChart' + index]?.data.labels[active[0].index];
                        if (label === undefined || !definition.dimension) return;
                        applyChartFilter(definition.dimension, label);
                    },
                    plugins: { legend: { display: false } },
                    scales: { y: { beginAtZero: definition.kind !== 'margin' } }
                }
            });
        });
    }

    function refreshDynamicCharts() {
        dynamicChartDefinitions.forEach((definition, index) => {
            const chart = dynamicChartInstances['dynamicChart' + index];
            if (!chart) return;
            const rows = getRowsForDynamicChart(definition);
            const result = buildDynamicChartData(definition, rows);
            const selected = definition.dimension ? chartFilters[definition.dimension] : null;
            const base = chartInstancesPalette[index % chartInstancesPalette.length];
            chart.data.labels = result.labels;
            chart.data.datasets[0].data = result.values;
            chart.data.datasets[0].backgroundColor = result.labels.map(label =>
                selected && String(label) !== String(selected) ? base + '45' : base
            );
            chart.data.datasets[0].borderColor = result.labels.map(label =>
                selected && String(label) === String(selected) ? '#222222' : base
            );
            chart.data.datasets[0].borderWidth = result.labels.map(label =>
                selected && String(label) === String(selected) ? 3 : 1.5
            );
            chart.update();
        });
    }

    renderDynamicCharts();

    // Per-chart remove controls. Hidden charts are remembered when Save Changes is used.
    function setupChartRemoveButtons() {
        const mainGrid = document.querySelector('main .analytics-grid') || document.querySelector('.analytics-grid');
        let restoreButton = document.getElementById('restoreRemovedChartsBtn');
        if (mainGrid && !restoreButton) {
            restoreButton = document.createElement('button');
            restoreButton.type = 'button';
            restoreButton.id = 'restoreRemovedChartsBtn';
            restoreButton.className = 'vizzy-remove-chart';
            restoreButton.textContent = '↻ Restore removed charts';
            restoreButton.style.margin = '0 0 12px auto';
            restoreButton.style.display = hiddenCharts.size ? 'block' : 'none';
            mainGrid.parentNode.insertBefore(restoreButton, mainGrid);
            restoreButton.addEventListener('click', () => {
                hiddenCharts.clear();
                document.querySelectorAll('.analytics-chart canvas').forEach(canvas => {
                    const card = canvas.closest('.analytics-chart');
                    if (card) card.style.display = '';
                });
                restoreButton.style.display = 'none';
            });
        }

        document.querySelectorAll('.analytics-chart').forEach(section => {
            const canvas = section.querySelector(':scope > canvas, canvas');
            if (!canvas || section.id === 'dynamicInsightsPanel') return;
            const chartKey = canvas.id;
            if (!chartKey) return;

            if (hiddenCharts.has(chartKey)) section.style.display = 'none';

            const heading = section.querySelector(':scope > h3');
            if (!heading || section.querySelector('.vizzy-remove-chart')) return;
            const header = document.createElement('div');
            header.className = 'chart-card-header';
            heading.parentNode.insertBefore(header, heading);
            header.appendChild(heading);

            const removeButton = document.createElement('button');
            removeButton.type = 'button';
            removeButton.className = 'vizzy-remove-chart';
            removeButton.textContent = '✕ Remove';
            removeButton.setAttribute('aria-label', 'Remove ' + heading.textContent + ' chart');
            removeButton.addEventListener('click', event => {
                event.preventDefault();
                event.stopPropagation();
                if (!confirm('Remove this chart from the dashboard? You can restore it by resetting the chart visibility later.')) return;
                hiddenCharts.add(chartKey);
                section.style.display = 'none';
                const restore = document.getElementById('restoreRemovedChartsBtn');
                if (restore) restore.style.display = 'block';
                if (selectedChartCanvas === canvas) selectedChartCanvas = null;
            });
            header.appendChild(removeButton);
        });
    }
    setupChartRemoveButtons();

    // Detect the category used by the main generated chart.
    function getMainChartDimension() {
        if (!Array.isArray(mainLabels) || !mainLabels.length) return dataColumns.product || null;
        const candidates = dataHeaders.filter(column => {
            const values = new Set(sourceRows.map(row => String(row[column] ?? '').trim()));
            return mainLabels.every(label => values.has(String(label).trim()));
        });
        if (dataColumns.product && candidates.includes(dataColumns.product)) return dataColumns.product;
        if (dataColumns.category && candidates.includes(dataColumns.category)) return dataColumns.category;
        if (dataColumns.region && candidates.includes(dataColumns.region)) return dataColumns.region;
        return candidates.length === 1 ? candidates[0] : (dataColumns.product || null);
    }
    crossfilterDimensions.mainChart = getMainChartDimension;

    function updateCrossfilterStatus() {
        const status = document.getElementById('vizzyCrossfilterStatus');
        const clearButton = document.getElementById('clearChartSelectionBtn');
        const entries = Object.entries(chartFilters);
        if (status) {
            status.textContent = entries.length
                ? 'Selected: ' + entries.map(([column, value]) => column + ' = ' + value).join('  |  ')
                : 'Tip: Click a chart bar, point or segment to cross-filter the dashboard.';
        }
        if (clearButton) clearButton.disabled = entries.length === 0;
    }

    function numericCell(value) {
        if (value === null || value === undefined || String(value).trim() === '') return 0;
        const parsed = parseFloat(String(value).replace(/[^0-9.\-]/g, ''));
        return Number.isFinite(parsed) ? parsed : 0;
    }

    function aggregateRows(rows, column, metricColumn) {
        const result = {};
        if (!column) return result;
        rows.forEach(row => {
            const label = String(row[column] ?? '').trim() || 'Other';
            result[label] = (result[label] || 0) + (metricColumn ? numericCell(row[metricColumn]) : 1);
        });
        return result;
    }

    function getSlicerFilters() {
        const filters = {};
        slicerSelects.forEach(select => {
            if (select.value !== '') filters[select.dataset.column] = select.value;
        });
        return filters;
    }

    // The chart that was clicked must keep its own full category list.
    // Its selected category is highlighted; other charts receive the filter.
    function rowsForChart(chartId) {
        const filters = { ...getSlicerFilters(), ...chartFilters };
        const ownDimension = crossfilterDimensions[chartId]?.();
        if (ownDimension) delete filters[ownDimension];
        if (chartId === 'regionChart') {
            delete filters[dataColumns.region];
            delete filters[dataColumns.category];
        }
        return sourceRows.filter(row => Object.entries(filters).every(([column, value]) =>
            String(row[column] ?? '').trim() === String(value).trim()
        ));
    }

    function chartSelectionColors(chartId, labels, baseColor) {
        const dimension = crossfilterDimensions[chartId]?.();
        const selected = dimension ? chartFilters[dimension] : null;
        const faded = (hex, alpha = '35') => /^#[0-9a-f]{6}$/i.test(hex) ? hex + alpha : hex;
        return labels.map(label => selected && String(label) !== String(selected)
            ? faded(baseColor)
            : baseColor);
    }

    function setSingleChart(chartId, labels, values, datasetLabel) {
        const chart = chartInstances[chartId];
        if (!chart) return;
        const color = (savedChartSettings[chartId] || {}).color || defaultColor;
        const isCircular = chart.config.type === 'pie' || chart.config.type === 'doughnut';
        const dimension = crossfilterDimensions[chartId]?.();
        const selected = dimension ? chartFilters[dimension] : null;
        const palette = isCircular ? getMultiChartColors(color, labels.length) : chartSelectionColors(chartId, labels, color);
        chart.data.labels = labels;
        chart.data.datasets = [{
            ...chart.data.datasets[0],
            label: datasetLabel,
            data: values,
            backgroundColor: palette,
            borderColor: labels.map((label, index) => selected && String(label) === String(selected)
                ? '#222222'
                : (isCircular ? '#ffffff' : color)),
            borderWidth: labels.map(label => selected && String(label) === String(selected) ? 3 : 1.5)
        }];
        chart.update();
    }

    function applyChartFilter(column, value) {
        if (!column || value === null || value === undefined || String(value).trim() === '') return;
        const normalized = String(value).trim();
        if (chartFilters[column] === normalized) delete chartFilters[column];
        else chartFilters[column] = normalized;
        updateCrossfilterStatus();
        refreshFilteredDashboard();
    }

    function refreshFilteredDashboard() {
        const allFilters = { ...getSlicerFilters(), ...chartFilters };
        const filteredRows = sourceRows.filter(row => Object.entries(allFilters).every(([column, value]) =>
            String(row[column] ?? '').trim() === String(value).trim()
        ));

        const revenueCol = dataColumns.revenue;
        const quantityCol = dataColumns.quantity;
        const productCol = dataColumns.product;
        const regionCol = dataColumns.region;
        const categoryCol = dataColumns.category;
        const dateCol = dataColumns.date;
        const orderCol = dataColumns.order;

        let totalRevenue = 0;
        const orders = new Set();
        filteredRows.forEach(row => {
            totalRevenue += revenueCol ? numericCell(row[revenueCol]) : 0;
            if (orderCol && String(row[orderCol] ?? '').trim()) orders.add(String(row[orderCol]).trim());
        });
        const totalOrders = orderCol ? orders.size : filteredRows.length;
        const average = totalOrders ? totalRevenue / totalOrders : 0;
        const categoryTotals = aggregateRows(filteredRows, categoryCol, revenueCol);
        const topCategory = Object.entries(categoryTotals).sort((a, b) => b[1] - a[1])[0]?.[0] || '—';
        const money = value => 'RM ' + Number(value).toLocaleString('en-MY', {
            minimumFractionDigits: 2, maximumFractionDigits: 2
        });
        const setText = (id, value) => {
            const element = document.getElementById(id);
            if (element) element.textContent = value;
        };
        setText('filteredRecordCount', filteredRows.length);
        setText('kpiTotalOrders', totalOrders.toLocaleString('en-MY'));
        setText('kpiTotalRevenue', money(totalRevenue));
        setText('kpiTopCategory', topCategory);
        setText('kpiAverageOrder', money(average));

        // Each chart is calculated from rows filtered by the OTHER charts,
        // while retaining its own categories so the clicked bar can highlight.
        const mainRows = rowsForChart('mainChart');
        const mainDimension = crossfilterDimensions.mainChart();
        const mainTotals = aggregateRows(mainRows, mainDimension || productCol, revenueCol);
        const mainEntries = Object.entries(mainTotals).sort((a, b) => b[1] - a[1]).slice(0, 12);
        setSingleChart('mainChart', mainEntries.map(item => item[0]), mainEntries.map(item => item[1]), 'Sales');

        const productRows = rowsForChart('productChart');
        const productSales = aggregateRows(productRows, productCol, revenueCol);
        const sortedSales = Object.entries(productSales).sort((a, b) => b[1] - a[1]).slice(0, 8);
        setSingleChart('productChart', sortedSales.map(item => item[0]), sortedSales.map(item => item[1]), 'Total Sales');

        const quantityRows = rowsForChart('quantityChart');
        const productQuantity = aggregateRows(quantityRows, productCol, quantityCol);
        const sortedQuantity = Object.entries(productQuantity).sort((a, b) => b[1] - a[1]).slice(0, 8);
        setSingleChart('quantityChart', sortedQuantity.map(item => item[0]), sortedQuantity.map(item => item[1]), 'Quantity Sold');

        const dateRows = rowsForChart('dateChart');
        const dateTotals = aggregateRows(dateRows, dateCol, revenueCol);
        const dateEntries = Object.entries(dateTotals).sort((a, b) => a[0].localeCompare(b[0]));
        setSingleChart('dateChart', dateEntries.map(item => item[0]), dateEntries.map(item => item[1]), 'Total Sales');

        const regionRows = rowsForChart('regionChart');
        const regionChart = chartInstances.regionChart;
        if (regionChart && regionCol && categoryCol) {
            const regions = [...new Set(regionRows.map(row => String(row[regionCol] ?? '').trim() || 'Other'))];
            const categories = [...new Set(regionRows.map(row => String(row[categoryCol] ?? '').trim() || 'Other'))];
            regionChart.data.labels = regions;
            regionChart.data.datasets = categories.map((category, index) => ({
                label: category,
                data: regions.map(region => regionRows.reduce((sum, row) =>
                    sum + ((String(row[regionCol] ?? '').trim() || 'Other') === region &&
                           (String(row[categoryCol] ?? '').trim() || 'Other') === category
                        ? (revenueCol ? numericCell(row[revenueCol]) : 0) : 0), 0)),
                backgroundColor: regions.map(region =>
                    (chartFilters[regionCol] === region || chartFilters[categoryCol] === category)
                        ? '#222222' : chartInstancesPalette[index % chartInstancesPalette.length]),
                borderColor: regions.map(region =>
                    (chartFilters[regionCol] === region || chartFilters[categoryCol] === category)
                        ? '#222222' : chartInstancesPalette[index % chartInstancesPalette.length]),
                borderWidth: regions.map(region =>
                    (chartFilters[regionCol] === region || chartFilters[categoryCol] === category) ? 3 : 1)
            }));
            regionChart.update();
        }

        const tableBody = document.querySelector('.analytics-table tbody');
        if (tableBody) {
            tableBody.innerHTML = '';
            filteredRows.slice(0, 10).forEach(row => {
                const tr = document.createElement('tr');
                dataHeaders.forEach(header => {
                    const td = document.createElement('td');
                    td.textContent = row[header] ?? '';
                    tr.appendChild(td);
                });
                tableBody.appendChild(tr);
            });
        }

        refreshDynamicCharts();
    }

    slicerSelects.forEach(select => select.addEventListener('change', refreshFilteredDashboard));

    const resetSlicersBtn = document.getElementById('resetSlicersBtn');
    if (resetSlicersBtn) {
        resetSlicersBtn.addEventListener('click', () => {
            slicerSelects.forEach(select => { select.value = ''; });
            Object.keys(chartFilters).forEach(column => delete chartFilters[column]);
            updateCrossfilterStatus();
            refreshFilteredDashboard();
        });
    }

    Object.entries(chartInstances).forEach(([chartId, chart]) => {
        if (!chart || !chart.canvas) return;
        chart.options.onClick = function(event, activeElements) {
            if (!activeElements || !activeElements.length) return;
            const hit = activeElements[0];
            const label = chart.data.labels?.[hit.index];
            if (label === undefined) return;

            if (chartId === 'regionChart') {
                const regionColumn = dataColumns.region;
                const categoryColumn = dataColumns.category;
                const category = chart.data.datasets[hit.datasetIndex]?.label;
                if (!regionColumn || !categoryColumn || category === undefined) return;
                const sameSelection = chartFilters[regionColumn] === String(label) &&
                    chartFilters[categoryColumn] === String(category);
                if (sameSelection) {
                    delete chartFilters[regionColumn];
                    delete chartFilters[categoryColumn];
                } else {
                    chartFilters[regionColumn] = String(label);
                    chartFilters[categoryColumn] = String(category);
                }
                updateCrossfilterStatus();
                refreshFilteredDashboard();
                return;
            }

            const dimension = crossfilterDimensions[chartId]?.();
            if (dimension) applyChartFilter(dimension, label);
        };
    });

    const clearChartSelectionBtn = document.getElementById('clearChartSelectionBtn');
    if (clearChartSelectionBtn) {
        clearChartSelectionBtn.addEventListener('click', () => {
            Object.keys(chartFilters).forEach(column => delete chartFilters[column]);
            updateCrossfilterStatus();
            refreshFilteredDashboard();
        });
    }

    updateCrossfilterStatus();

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
                    chart_order: chartOrder,
                    hidden_charts: Array.from(hiddenCharts)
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

    refreshFilteredDashboard();
    console.log('VIZZY chart initialization completed.');

});
</script>



        <?php endif; ?>

    </main>
</div>

<?php require 'partials_footer.php'; ?>
