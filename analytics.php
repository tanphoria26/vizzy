
<?php
require_once __DIR__ . '/config.php';

$user = require_login($pdo);
$pageTitle = 'Analytics';

/*
|--------------------------------------------------------------------------
| HELPER FUNCTIONS
|--------------------------------------------------------------------------
*/

function analyticsNormalizeColumn($value)
{
    $value = strtolower(trim((string)$value));
    return preg_replace('/[^a-z0-9]/', '', $value);
}

function analyticsFindColumn(array $headers, array $keywords)
{
    $normalizedHeaders = [];

    foreach ($headers as $index => $header) {
        $normalizedHeaders[$index] = analyticsNormalizeColumn($header);
    }

    foreach ($keywords as $keyword) {
        $keyword = analyticsNormalizeColumn($keyword);

        foreach ($normalizedHeaders as $index => $header) {
            if ($header === $keyword) {
                return $index;
            }
        }
    }

    foreach ($keywords as $keyword) {
        $keyword = analyticsNormalizeColumn($keyword);

        foreach ($normalizedHeaders as $index => $header) {
            if ($keyword !== '' && strpos($header, $keyword) !== false) {
                return $index;
            }
        }
    }

    return null;
}

function analyticsNumber($value)
{
    if (is_numeric($value)) {
        return (float)$value;
    }

    $value = preg_replace('/[^0-9.\-]/', '', (string)$value);

    return is_numeric($value) ? (float)$value : 0;
}

function analyticsReadCsv($filePath)
{
    if (!is_file($filePath) || !is_readable($filePath)) {
        return null;
    }

    $handle = fopen($filePath, 'r');

    if (!$handle) {
        return null;
    }

    $headers = fgetcsv($handle);

    if (!is_array($headers)) {
        fclose($handle);
        return null;
    }

    if (isset($headers[0])) {
        $headers[0] = preg_replace('/^\xEF\xBB\xBF/', '', (string)$headers[0]);
    }

    $headers = array_map(
        fn($header) => trim((string)$header),
        $headers
    );

    $rows = [];

    while (($row = fgetcsv($handle)) !== false) {
        if (count(array_filter($row, fn($value) => trim((string)$value) !== '')) === 0) {
            continue;
        }

        $rows[] = array_slice(
            array_pad($row, count($headers), ''),
            0,
            count($headers)
        );
    }

    fclose($handle);

    return [
        'headers' => $headers,
        'rows' => $rows
    ];
}

function analyticsReadJson($json)
{
    $content = json_decode($json ?? '', true);

    if (
        !is_array($content) ||
        !isset($content['headers'], $content['rows']) ||
        !is_array($content['headers']) ||
        !is_array($content['rows'])
    ) {
        return null;
    }

    return [
        'headers' => array_values($content['headers']),
        'rows' => $content['rows']
    ];
}

function analyticsDate($value)
{
    $timestamp = strtotime((string)$value);

    return $timestamp !== false ? $timestamp : null;
}

function analyticsMoney($amount)
{
    return 'RM' . number_format((float)$amount, 2);
}

function analyticsCell($row, $index)
{
    if ($index === null) {
        return '';
    }

    if (is_array($row)) {
        return $row[$index] ?? '';
    }

    return '';
}

/*
|--------------------------------------------------------------------------
| GET DATASETS
|--------------------------------------------------------------------------
*/

$stmt = $pdo->prepare("
    SELECT *
    FROM datasets
    WHERE user_id = ?
    ORDER BY created_at DESC
");

$stmt->execute([$user['id']]);
$datasets = $stmt->fetchAll(PDO::FETCH_ASSOC);

/*
|--------------------------------------------------------------------------
| SELECT DATASET
|--------------------------------------------------------------------------
*/

$selectedDatasetId = (int)($_GET['dataset_id'] ?? 0);
$selectedDataset = null;

foreach ($datasets as $dataset) {
    if ((int)$dataset['id'] === $selectedDatasetId) {
        $selectedDataset = $dataset;
        break;
    }
}

if (!$selectedDataset && !empty($datasets)) {
    $selectedDataset = $datasets[0];
    $selectedDatasetId = (int)$selectedDataset['id'];
}

/*
|--------------------------------------------------------------------------
| LOAD DATASET
|--------------------------------------------------------------------------
*/

$loadedData = null;
$loadError = '';

if ($selectedDataset) {

    $fileType = strtolower($selectedDataset['file_type'] ?? '');

    if ($fileType === 'csv') {

        // 1. Read using file_path.
        $storedPath = trim($selectedDataset['file_path'] ?? '');

        if ($storedPath !== '') {

            $storedPath = str_replace(
                ['/', '\\'],
                DIRECTORY_SEPARATOR,
                $storedPath
            );

            if (!preg_match('/^[A-Za-z]:/', $storedPath)) {
                $filePath = __DIR__ . DIRECTORY_SEPARATOR .
                    ltrim($storedPath, DIRECTORY_SEPARATOR);
            } else {
                $filePath = $storedPath;
            }

            $loadedData = analyticsReadCsv($filePath);
        }

        // 2. Try stored_filename.
        if (
            $loadedData === null &&
            !empty($selectedDataset['stored_filename'])
        ) {
            $filePath = __DIR__ .
                DIRECTORY_SEPARATOR . 'uploads' .
                DIRECTORY_SEPARATOR . 'datasets' .
                DIRECTORY_SEPARATOR .
                basename($selectedDataset['stored_filename']);

            $loadedData = analyticsReadCsv($filePath);
        }

        // 3. Try database JSON.
        if ($loadedData === null) {
            $loadedData = analyticsReadJson(
                $selectedDataset['content_json'] ?? ''
            );
        }

    } else {

        $loadedData = analyticsReadJson(
            $selectedDataset['content_json'] ?? ''
        );
    }

    if ($loadedData === null) {
        $loadError = 'Unable to read this dataset. Please upload the dataset again.';
    }

} else {
    $loadError = 'No dataset found. Please upload a dataset first.';
}

/*
|--------------------------------------------------------------------------
| INITIALIZE ANALYTICS
|--------------------------------------------------------------------------
*/

$headers = $loadedData['headers'] ?? [];
$rows = $loadedData['rows'] ?? [];

$totalRevenue = 0;
$totalSales = 0;
$totalQuantity = 0;

$products = [];
$categories = [];
$monthlyRevenue = [];
$regionRevenue = [];
$paymentMethods = [];

$amountColumn = analyticsFindColumn($headers, [
    'total_sales',
    'total_revenue',
    'revenue',
    'total_amount',
    'sales_amount',
    'amount'
]);

$productColumn = analyticsFindColumn($headers, [
    'product_name',
    'product',
    'item_name',
    'item'
]);

$dateColumn = analyticsFindColumn($headers, [
    'date',
    'sale_date',
    'order_date',
    'transaction_date'
]);

$categoryColumn = analyticsFindColumn($headers, [
    'category',
    'product_category',
    'item_category'
]);

$quantityColumn = analyticsFindColumn($headers, [
    'quantity_sold',
    'units_sold',
    'sold_quantity',
    'quantity',
    'qty'
]);

$regionColumn = analyticsFindColumn($headers, [
    'region',
    'location',
    'area',
    'sales_region'
]);

$paymentColumn = analyticsFindColumn($headers, [
    'payment_method',
    'payment_type',
    'payment'
]);

/*
|--------------------------------------------------------------------------
| PROCESS ROWS
|--------------------------------------------------------------------------
*/

if ($loadedData !== null && $amountColumn !== null) {

    foreach ($rows as $row) {

        $amount = analyticsNumber(
            analyticsCell($row, $amountColumn)
        );

        $product = trim((string)analyticsCell($row, $productColumn));
        $category = trim((string)analyticsCell($row, $categoryColumn));
        $quantity = analyticsNumber(
            analyticsCell($row, $quantityColumn)
        );

        $dateValue = analyticsCell($row, $dateColumn);
        $region = trim((string)analyticsCell($row, $regionColumn));
        $payment = trim((string)analyticsCell($row, $paymentColumn));

        $totalRevenue += $amount;
        $totalSales++;
        $totalQuantity += $quantity;

        // Product summary.
        if ($product !== '') {

            if (!isset($products[$product])) {
                $products[$product] = [
                    'name' => $product,
                    'sales' => 0,
                    'quantity' => 0
                ];
            }

            $products[$product]['sales'] += $amount;
            $products[$product]['quantity'] += $quantity;
        }

        // Category summary.
        if ($category !== '') {

            if (!isset($categories[$category])) {
                $categories[$category] = 0;
            }

            $categories[$category] += $amount;
        }

        // Monthly revenue.
        $timestamp = analyticsDate($dateValue);

        if ($timestamp !== null) {

            $monthKey = date('Y-m', $timestamp);
            $monthLabel = date('M Y', $timestamp);

            if (!isset($monthlyRevenue[$monthKey])) {
                $monthlyRevenue[$monthKey] = [
                    'label' => $monthLabel,
                    'revenue' => 0
                ];
            }

            $monthlyRevenue[$monthKey]['revenue'] += $amount;
        }

        // Region summary.
        if ($region !== '') {

            if (!isset($regionRevenue[$region])) {
                $regionRevenue[$region] = 0;
            }

            $regionRevenue[$region] += $amount;
        }

        // Payment summary.
        if ($payment !== '') {

            if (!isset($paymentMethods[$payment])) {
                $paymentMethods[$payment] = 0;
            }

            $paymentMethods[$payment]++;
        }
    }
}

/*
|--------------------------------------------------------------------------
| CALCULATE KPIS
|--------------------------------------------------------------------------
*/

$totalProducts = count($products);

$averageSales = $totalSales > 0
    ? $totalRevenue / $totalSales
    : 0;

arsort($categories);
arsort($regionRevenue);
arsort($paymentMethods);

uasort($products, function ($a, $b) {
    return $b['sales'] <=> $a['sales'];
});

ksort($monthlyRevenue);

$bestProduct = !empty($products)
    ? reset($products)
    : null;

$topCategory = !empty($categories)
    ? array_key_first($categories)
    : 'N/A';

$topRegion = !empty($regionRevenue)
    ? array_key_first($regionRevenue)
    : 'N/A';

$highestMonth = null;

if (!empty($monthlyRevenue)) {
    $highestMonth = $monthlyRevenue;
    uasort($highestMonth, fn($a, $b) => $b['revenue'] <=> $a['revenue']);
    $highestMonth = reset($highestMonth);
}

/*
|--------------------------------------------------------------------------
| CHART DATA
|--------------------------------------------------------------------------
*/

$monthlyLabels = [];
$monthlyValues = [];

foreach ($monthlyRevenue as $month) {
    $monthlyLabels[] = $month['label'];
    $monthlyValues[] = round($month['revenue'], 2);
}

$categoryLabels = array_keys($categories);
$categoryValues = array_map(
    fn($value) => round($value, 2),
    array_values($categories)
);

$regionLabels = array_keys($regionRevenue);
$regionValues = array_map(
    fn($value) => round($value, 2),
    array_values($regionRevenue)
);

$paymentLabels = array_keys($paymentMethods);
$paymentValues = array_values($paymentMethods);

$topProducts = array_slice($products, 0, 5, true);

$chartData = [
    'monthlyLabels' => $monthlyLabels,
    'monthlyRevenue' => $monthlyValues,
    'categoryLabels' => $categoryLabels,
    'categoryRevenue' => $categoryValues,
    'regionLabels' => $regionLabels,
    'regionRevenue' => $regionValues,
    'paymentLabels' => $paymentLabels,
    'paymentCounts' => $paymentValues
];

$jsonFlags = JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP;

require __DIR__ . '/partials_header.php';
?>

<link rel="stylesheet" href="analytics.css">

<style>
.analytics-page {
    padding: 28px;
    color: #493441;
    min-width: 0;
}

.analytics-heading {
    display: flex;
    justify-content: space-between;
    align-items: flex-start;
    gap: 18px;
    flex-wrap: wrap;
    margin-bottom: 25px;
}

.analytics-heading h1 {
    margin: 0 0 7px;
    font-size: 27px;
    font-weight: 800;
    color: #493441;
}

.analytics-heading p {
    margin: 0;
    color: #94818b;
    font-size: 13px;
}

.analytics-actions {
    display: flex;
    gap: 10px;
    flex-wrap: wrap;
}

.analytics-btn {
    border: 0;
    border-radius: 9px;
    padding: 11px 16px;
    background: #9f2457;
    color: white;
    font-weight: 700;
    font-size: 12px;
    cursor: pointer;
    text-decoration: none;
}

.analytics-btn:hover {
    background: #76183f;
    color: white;
}

.analytics-btn.light {
    background: #fff0f6;
    color: #9f2457;
}

.analytics-filter {
    background: white;
    border: 1px solid #f1dce5;
    border-radius: 13px;
    padding: 17px 20px;
    margin-bottom: 22px;
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 15px;
    flex-wrap: wrap;
}

.analytics-filter label {
    display: block;
    font-size: 12px;
    font-weight: 800;
    margin-bottom: 7px;
}

.analytics-filter select {
    min-width: 240px;
    max-width: 100%;
    padding: 10px 13px;
    border: 1px solid #ead7e0;
    border-radius: 8px;
    background: #fffafd;
    color: #493441;
    outline: none;
}

.analytics-kpis {
    display: grid;
    grid-template-columns: repeat(4, minmax(0, 1fr));
    gap: 17px;
    margin-bottom: 23px;
}

.analytics-card {
    background: white;
    border: 1px solid #f1dce5;
    border-radius: 14px;
    padding: 21px;
    min-width: 0;
    box-shadow: 0 4px 14px rgba(100, 40, 70, .035);
}

.analytics-kpi-top {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 8px;
    margin-bottom: 17px;
}

.analytics-kpi-label {
    color: #8d7a85;
    font-size: 12px;
    font-weight: 700;
}

.analytics-kpi-icon {
    width: 36px;
    height: 36px;
    border-radius: 10px;
    background: #fff0f6;
    color: #9f2457;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 17px;
}

.analytics-kpi-value {
    color: #493441;
    font-size: 25px;
    font-weight: 800;
    overflow-wrap: anywhere;
}

.analytics-kpi-note {
    color: #a18f98;
    font-size: 11px;
    margin-top: 7px;
}

.analytics-chart-grid {
    display: grid;
    grid-template-columns: minmax(0, 1.65fr) minmax(0, 1fr);
    gap: 18px;
    margin-bottom: 22px;
}

.analytics-chart-card {
    background: white;
    border: 1px solid #f1dce5;
    border-radius: 14px;
    padding: 21px;
    min-width: 0;
}

.analytics-card-heading {
    display: flex;
    justify-content: space-between;
    align-items: flex-start;
    gap: 10px;
    margin-bottom: 20px;
}

.analytics-card-heading h2 {
    margin: 0 0 5px;
    font-size: 15px;
    font-weight: 800;
    color: #493441;
}

.analytics-card-heading p {
    margin: 0;
    color: #a18f98;
    font-size: 11px;
}

.analytics-chart-wrap {
    position: relative;
    width: 100%;
    height: 290px;
}

.analytics-chart-wrap canvas {
    max-width: 100%;
}

.analytics-bottom-grid {
    display: grid;
    grid-template-columns: minmax(0, 1.3fr) minmax(0, 1fr);
    gap: 18px;
    margin-bottom: 22px;
}

.analytics-table-wrap {
    overflow-x: auto;
}

.analytics-table {
    width: 100%;
    border-collapse: collapse;
    font-size: 12px;
}

.analytics-table th {
    text-align: left;
    color: #9b8792;
    font-size: 10px;
    text-transform: uppercase;
    letter-spacing: .5px;
    padding: 12px 10px;
    border-bottom: 1px solid #f1e5eb;
}

.analytics-table td {
    padding: 13px 10px;
    border-bottom: 1px solid #f7edf2;
    color: #594650;
}

.analytics-table tr:last-child td {
    border-bottom: 0;
}

.analytics-rank {
    display: inline-flex;
    width: 25px;
    height: 25px;
    align-items: center;
    justify-content: center;
    background: #fff0f6;
    color: #9f2457;
    border-radius: 8px;
    font-weight: 800;
}

.analytics-insights {
    display: grid;
    gap: 12px;
}

.analytics-insight {
    background: #fff7fa;
    border: 1px solid #f5e2eb;
    border-radius: 10px;
    padding: 14px;
}

.analytics-insight small {
    display: block;
    color: #9b8792;
    font-size: 10px;
    margin-bottom: 6px;
    font-weight: 700;
    text-transform: uppercase;
}

.analytics-insight strong {
    font-size: 14px;
    color: #493441;
    overflow-wrap: anywhere;
}

.analytics-empty {
    padding: 25px 15px;
    text-align: center;
    color: #a18f98;
    font-size: 12px;
}

.analytics-alert {
    background: #fff0f4;
    border: 1px solid #f1c9d7;
    color: #9b2454;
    padding: 15px 18px;
    border-radius: 11px;
    margin-bottom: 20px;
    font-size: 13px;
}

@media (max-width: 1050px) {
    .analytics-kpis {
        grid-template-columns: repeat(2, minmax(0, 1fr));
    }

    .analytics-chart-grid,
    .analytics-bottom-grid {
        grid-template-columns: 1fr;
    }
}

@media (max-width: 600px) {
    .analytics-page {
        padding: 16px;
    }

    .analytics-kpis {
        grid-template-columns: 1fr 1fr;
        gap: 10px;
    }

    .analytics-card {
        padding: 15px;
    }

    .analytics-kpi-value {
        font-size: 19px;
    }

    .analytics-filter select {
        min-width: 100%;
        width: 100%;
    }

    .analytics-filter > div {
        width: 100%;
    }

    .analytics-heading h1 {
        font-size: 23px;
    }
}

/* STANDARD ANALYTICS PAGE SIZE */


.analytics-page {
    width: 100%;
    max-width: none;
    margin: 0;
    padding: 22px 25px;
    box-sizing: border-box;
    min-width: 0;
}

.analytics-page *,
.analytics-page *::before,
.analytics-page *::after {
    box-sizing: border-box;
}

.analytics-kpis {
    grid-template-columns: repeat(4, minmax(0, 1fr));
    width: 100%;
}

.analytics-chart-grid {
    grid-template-columns: minmax(0, 1.6fr) minmax(0, 1fr);
    width: 100%;
}

.analytics-bottom-grid {
    grid-template-columns: minmax(0, 1.3fr) minmax(0, 1fr);
    width: 100%;
}

.analytics-chart-card,
.analytics-card {
    min-width: 0;
}

@media (max-width: 1050px) {
    .analytics-kpis {
        grid-template-columns: repeat(2, minmax(0, 1fr));
    }

    .analytics-chart-grid,
    .analytics-bottom-grid {
        grid-template-columns: minmax(0, 1fr);
    }
}

@media (max-width: 600px) {
    .analytics-page {
        padding: 16px;
    }

    .analytics-kpis {
        grid-template-columns: repeat(2, minmax(0, 1fr));
    }
}


.analytics-heading {
    margin-bottom: 20px;
}

.analytics-heading h1 {
    font-size: 23px;
}

.analytics-heading p {
    font-size: 12px;
}

.analytics-card,
.analytics-chart-card {
    padding: 17px;
}

.analytics-kpis {
    gap: 14px;
    margin-bottom: 18px;
}

.analytics-kpi-value {
    font-size: 22px;
}

.analytics-kpi-icon {
    width: 32px;
    height: 32px;
    font-size: 15px;
}

.analytics-chart-grid,
.analytics-bottom-grid {
    gap: 15px;
    margin-bottom: 18px;
}

.analytics-chart-wrap {
    height: 245px;
}

.analytics-card-heading {
    margin-bottom: 15px;
}

.analytics-card-heading h2 {
    font-size: 14px;
}

.analytics-table th {
    padding: 10px 9px;
    font-size: 10px;
}

.analytics-table td {
    padding: 11px 9px;
    font-size: 11px;
}

.analytics-insight {
    padding: 12px;
}

.analytics-insight strong {
    font-size: 13px;
}

@media (max-width: 768px) {
    .analytics-page {
        padding: 16px;
    }

    .analytics-chart-wrap {
        height: 220px;
    }
}


/* ==========================================
   VIZZY ANALYTICS - COMPLETE DARK MODE
========================================== */

/* MAIN PAGE */
body[data-theme="dark"] .analytics-page {
    background: #17151a !important;
    color: #f5edf2 !important;
}

/* ALL WHITE BOXES AND CARDS */
body[data-theme="dark"] .analytics-card,
body[data-theme="dark"] .analytics-chart-card,
body[data-theme="dark"] .analytics-filter,
body[data-theme="dark"] .analytics-insight {
    background: #25212a !important;
    border-color: #403541 !important;
    color: #f5edf2 !important;
    box-shadow: 0 4px 14px rgba(0,0,0,0.15) !important;
}

/* MAIN HEADINGS */
body[data-theme="dark"] .analytics-heading h1,
body[data-theme="dark"] .analytics-card-heading h2 {
    color: #ffffff !important;
}

/* DESCRIPTIONS */
body[data-theme="dark"] .analytics-heading p,
body[data-theme="dark"] .analytics-card-heading p,
body[data-theme="dark"] .analytics-kpi-label,
body[data-theme="dark"] .analytics-kpi-note,
body[data-theme="dark"] .analytics-insight small {
    color: #b9a8b3 !important;
}

/* KPI VALUES */
body[data-theme="dark"] .analytics-kpi-value {
    color: #ffffff !important;
}

/* KPI ICON BOXES */
body[data-theme="dark"] .analytics-kpi-icon {
    background: #493043 !important;
    color: #f5a5c6 !important;
}

/* INSIGHT BOXES */
body[data-theme="dark"] .analytics-insight {
    background: #302833 !important;
    border-color: #51404f !important;
}

body[data-theme="dark"] .analytics-insight strong {
    color: #ffffff !important;
}

/* DATASET FILTER */
body[data-theme="dark"] .analytics-filter label {
    color: #f5edf2 !important;
}

body[data-theme="dark"] .analytics-filter select {
    background: #302b35 !important;
    color: #ffffff !important;
    border-color: #51404f !important;
}

body[data-theme="dark"] .analytics-filter select option {
    background: #302b35 !important;
    color: #ffffff !important;
}

/* TABLE HEADINGS */
body[data-theme="dark"] .analytics-table th {
    background: #302833 !important;
    color: #f5a5c6 !important;
    border-color: #51404f !important;
}

/* TABLE CONTENT */
body[data-theme="dark"] .analytics-table td {
    color: #e8dce4 !important;
    border-color: #403541 !important;
}

body[data-theme="dark"] .analytics-table td strong {
    color: #ffffff !important;
}

/* RANKING BOXES */
body[data-theme="dark"] .analytics-rank {
    background: #493043 !important;
    color: #f5a5c6 !important;
}

/* BUTTONS */
body[data-theme="dark"] .analytics-btn.light {
    background: #493043 !important;
    color: #f5a5c6 !important;
}

body[data-theme="dark"] .analytics-btn.light:hover {
    background: #604057 !important;
}

/* EMPTY DATA MESSAGE */
body[data-theme="dark"] .analytics-empty {
    color: #b9a8b3 !important;
}

/* WARNING MESSAGE */
body[data-theme="dark"] .analytics-alert {
    background: #38232e !important;
    border-color: #70415a !important;
    color: #f5a5c6 !important;
}

/* TABLE SCROLL AREA */
body[data-theme="dark"] .analytics-table-wrap {
    background: transparent !important;
}

/* PRINT BUTTON */
@media print {
    body[data-theme="dark"] .analytics-card,
    body[data-theme="dark"] .analytics-chart-card,
    body[data-theme="dark"] .analytics-filter {
        background: white !important;
        color: #493441 !important;
    }
}


</style>

<div class="analytics-page">

    <div class="analytics-heading">

        <div>
            <h1>Analytics Overview</h1>
            <p>Understand your business performance through your uploaded data.</p>
        </div>

        <div class="analytics-actions">
            <button class="analytics-btn light" onclick="window.print()">
                Print Report
            </button>

            <a href="analytics_download.php" class="analytics-btn">
                Download Report
            </a>
        </div>

    </div>

    <?php if (!empty($datasets)): ?>

        <div class="analytics-filter">

            <div>
                <label for="analyticsDataset">Select Dataset</label>

                <form method="GET" id="analyticsDatasetForm">

                    <select
                        name="dataset_id"
                        id="analyticsDataset"
                        onchange="document.getElementById('analyticsDatasetForm').submit()"
                    >

                        <?php foreach ($datasets as $dataset): ?>

                            <option
                                value="<?= (int)$dataset['id'] ?>"
                                <?= (int)$dataset['id'] === $selectedDatasetId ? 'selected' : '' ?>
                            >
                                <?= e($dataset['dataset_name'] ?? $dataset['original_filename'] ?? 'Untitled Dataset') ?>
                            </option>

                        <?php endforeach; ?>

                    </select>

                </form>
            </div>

            <div style="font-size:11px;color:#9b8792;">
                <?php if ($selectedDataset): ?>
                    Dataset:
                    <strong><?= e($selectedDataset['dataset_name'] ?? 'Untitled') ?></strong>
                    &nbsp; | &nbsp;
                    <?= count($rows) ?> records
                <?php endif; ?>
            </div>

        </div>

    <?php endif; ?>

    <?php if ($loadError !== ''): ?>

        <div class="analytics-alert">
            <?= e($loadError) ?>
        </div>

    <?php elseif ($amountColumn === null): ?>

        <div class="analytics-alert">
            The dataset was loaded, but a sales or revenue column could not be detected.
            Please check that your CSV contains a column such as Total Sales or Revenue.
        </div>

    <?php endif; ?>

    <!-- KPI CARDS -->

    <div class="analytics-kpis">

        <div class="analytics-card">

            <div class="analytics-kpi-top">
                <span class="analytics-kpi-label">Total Revenue</span>
                <span class="analytics-kpi-icon">RM</span>
            </div>

            <div class="analytics-kpi-value">
                <?= analyticsMoney($totalRevenue) ?>
            </div>

            <div class="analytics-kpi-note">
                Total revenue from dataset
            </div>

        </div>

        <div class="analytics-card">

            <div class="analytics-kpi-top">
                <span class="analytics-kpi-label">Total Sales</span>
                <span class="analytics-kpi-icon">↗</span>
            </div>

            <div class="analytics-kpi-value">
                <?= number_format($totalSales) ?>
            </div>

            <div class="analytics-kpi-note">
                Total transaction records
            </div>

        </div>

        <div class="analytics-card">

            <div class="analytics-kpi-top">
                <span class="analytics-kpi-label">Total Products</span>
                <span class="analytics-kpi-icon">▦</span>
            </div>

            <div class="analytics-kpi-value">
                <?= number_format($totalProducts) ?>
            </div>

            <div class="analytics-kpi-note">
                Unique products sold
            </div>

        </div>

        <div class="analytics-card">

            <div class="analytics-kpi-top">
                <span class="analytics-kpi-label">Average Sales</span>
                <span class="analytics-kpi-icon">⌁</span>
            </div>

            <div class="analytics-kpi-value">
                <?= analyticsMoney($averageSales) ?>
            </div>

            <div class="analytics-kpi-note">
                Average revenue per transaction
            </div>

        </div>

    </div>

    <!-- CHARTS -->

    <div class="analytics-chart-grid">

        <section class="analytics-chart-card">

            <div class="analytics-card-heading">
                <div>
                    <h2>Monthly Revenue</h2>
                    <p>Revenue performance over time</p>
                </div>
            </div>

            <div class="analytics-chart-wrap">
                <canvas id="monthlyRevenueChart"></canvas>
            </div>

            <?php if (empty($monthlyRevenue)): ?>
                <div class="analytics-empty">
                    No valid date information found in this dataset.
                </div>
            <?php endif; ?>

        </section>

        <section class="analytics-chart-card">

            <div class="analytics-card-heading">
                <div>
                    <h2>Revenue by Category</h2>
                    <p>Category contribution to total revenue</p>
                </div>
            </div>

            <div class="analytics-chart-wrap">
                <canvas id="categoryRevenueChart"></canvas>
            </div>

            <?php if (empty($categories)): ?>
                <div class="analytics-empty">
                    No category information found in this dataset.
                </div>
            <?php endif; ?>

        </section>

    </div>

    <!-- TABLES AND INSIGHTS -->

    <div class="analytics-bottom-grid">

        <section class="analytics-card">

            <div class="analytics-card-heading">
                <div>
                    <h2>Top Selling Products</h2>
                    <p>Products ranked by revenue</p>
                </div>
            </div>

            <div class="analytics-table-wrap">

                <?php if (!empty($topProducts)): ?>

                    <table class="analytics-table">

                        <thead>
                            <tr>
                                <th>Rank</th>
                                <th>Product</th>
                                <th>Quantity</th>
                                <th>Revenue</th>
                            </tr>
                        </thead>

                        <tbody>

                            <?php $rank = 1; ?>

                            <?php foreach ($topProducts as $product): ?>

                                <tr>
                                    <td>
                                        <span class="analytics-rank">
                                            <?= $rank++ ?>
                                        </span>
                                    </td>

                                    <td>
                                        <strong><?= e($product['name']) ?></strong>
                                    </td>

                                    <td>
                                        <?= number_format($product['quantity'], 0) ?>
                                    </td>

                                    <td>
                                        <strong>
                                            <?= analyticsMoney($product['sales']) ?>
                                        </strong>
                                    </td>
                                </tr>

                            <?php endforeach; ?>

                        </tbody>

                    </table>

                <?php else: ?>

                    <div class="analytics-empty">
                        No product information available.
                    </div>

                <?php endif; ?>

            </div>

        </section>

        <section class="analytics-card">

            <div class="analytics-card-heading">
                <div>
                    <h2>Business Insights</h2>
                    <p>Highlights generated from your dataset</p>
                </div>
            </div>

            <div class="analytics-insights">

                <div class="analytics-insight">
                    <small>Best Selling Product</small>
                    <strong>
                        <?= e($bestProduct['name'] ?? 'N/A') ?>
                    </strong>
                </div>

                <div class="analytics-insight">
                    <small>Highest Revenue Category</small>
                    <strong>
                        <?= e($topCategory) ?>
                    </strong>
                </div>

                <div class="analytics-insight">
                    <small>Top Revenue Region</small>
                    <strong>
                        <?= e($topRegion) ?>
                    </strong>
                </div>

                <div class="analytics-insight">
                    <small>Highest Revenue Month</small>
                    <strong>
                        <?= e($highestMonth['label'] ?? 'N/A') ?>
                        <?php if ($highestMonth): ?>
                            — <?= analyticsMoney($highestMonth['revenue']) ?>
                        <?php endif; ?>
                    </strong>
                </div>

            </div>

        </section>

    </div>

    <!-- REGION CHART AND PAYMENT SUMMARY -->

    <div class="analytics-chart-grid">

        <section class="analytics-chart-card">

            <div class="analytics-card-heading">
                <div>
                    <h2>Revenue by Region</h2>
                    <p>Compare revenue across business regions</p>
                </div>
            </div>

            <div class="analytics-chart-wrap">
                <canvas id="regionRevenueChart"></canvas>
            </div>

            <?php if (empty($regionRevenue)): ?>
                <div class="analytics-empty">
                    No region information found in this dataset.
                </div>
            <?php endif; ?>

        </section>

        <section class="analytics-card">

            <div class="analytics-card-heading">
                <div>
                    <h2>Payment Methods</h2>
                    <p>Number of transactions by payment method</p>
                </div>
            </div>

            <?php if (!empty($paymentMethods)): ?>

                <div class="analytics-insights">

                    <?php foreach ($paymentMethods as $method => $count): ?>

                        <div class="analytics-insight">
                            <small><?= e($method) ?></small>
                            <strong>
                                <?= number_format($count) ?> transactions
                            </strong>
                        </div>

                    <?php endforeach; ?>

                </div>

            <?php else: ?>

                <div class="analytics-empty">
                    No payment method information found.
                </div>

            <?php endif; ?>

        </section>

    </div>

    <section class="analytics-card">

        <div class="analytics-card-heading">
            <div>
                <h2>Monthly Revenue Details</h2>
                <p>Detailed revenue breakdown by month</p>
            </div>
        </div>

        <div class="analytics-table-wrap">

            <?php if (!empty($monthlyRevenue)): ?>

                <table class="analytics-table">

                    <thead>
                        <tr>
                            <th>Month</th>
                            <th>Revenue</th>
                            <th>Contribution</th>
                        </tr>
                    </thead>

                    <tbody>

                        <?php foreach ($monthlyRevenue as $month): ?>

                            <?php
                            $percentage = $totalRevenue > 0
                                ? ($month['revenue'] / $totalRevenue) * 100
                                : 0;
                            ?>

                            <tr>
                                <td>
                                    <strong><?= e($month['label']) ?></strong>
                                </td>

                                <td>
                                    <?= analyticsMoney($month['revenue']) ?>
                                </td>

                                <td>
                                    <?= number_format($percentage, 1) ?>%
                                </td>
                            </tr>

                        <?php endforeach; ?>

                    </tbody>

                </table>

            <?php else: ?>

                <div class="analytics-empty">
                    No monthly revenue data available.
                </div>

            <?php endif; ?>

        </div>

    </section>

</div>

<script src="https://cdn.jsdelivr.net/npm/chart.js"></script>

<script>
window.analyticsData = <?= json_encode($chartData, $jsonFlags) ?>;

document.addEventListener('DOMContentLoaded', function () {

    const data = window.analyticsData;

    const chartFont = {
        family: 'DM Sans, sans-serif'
    };

    const moneyFormat = function(value) {
        return 'RM' + Number(value).toLocaleString('en-MY', {
            minimumFractionDigits: 2,
            maximumFractionDigits: 2
        });
    };

    // MONTHLY REVENUE CHART
    const monthlyCanvas = document.getElementById('monthlyRevenueChart');

    if (monthlyCanvas && data.monthlyLabels.length > 0) {

        new Chart(monthlyCanvas, {
            type: 'line',

            data: {
                labels: data.monthlyLabels,

                datasets: [{
                    label: 'Revenue',
                    data: data.monthlyRevenue,
                    borderColor: '#9f2457',
                    backgroundColor: 'rgba(237, 134, 176, 0.17)',
                    fill: true,
                    tension: 0.4,
                    borderWidth: 3,
                    pointRadius: 4,
                    pointBackgroundColor: '#9f2457'
                }]
            },

            options: {
                responsive: true,
                maintainAspectRatio: false,

                plugins: {
                    legend: {
                        display: false
                    },

                    tooltip: {
                        callbacks: {
                            label: function(context) {
                                return moneyFormat(context.raw);
                            }
                        }
                    }
                },

                scales: {
                    y: {
                        beginAtZero: true,

                        ticks: {
                            font: chartFont,

                            callback: function(value) {
                                return 'RM' + Number(value).toLocaleString('en-MY');
                            }
                        },

                        grid: {
                            color: '#f5edf1'
                        }
                    },

                    x: {
                        ticks: {
                            font: chartFont
                        },

                        grid: {
                            display: false
                        }
                    }
                }
            }
        });
    }

    // CATEGORY REVENUE CHART
    const categoryCanvas = document.getElementById('categoryRevenueChart');

    if (categoryCanvas && data.categoryLabels.length > 0) {

        new Chart(categoryCanvas, {
            type: 'doughnut',

            data: {
                labels: data.categoryLabels,

                datasets: [{
                    data: data.categoryRevenue,

                    backgroundColor: [
                        '#9f2457',
                        '#ed86b0',
                        '#f6c5d9',
                        '#c77c9c',
                        '#e8a9c3',
                        '#b75b82',
                        '#f1d6e2'
                    ],

                    borderWidth: 2,
                    borderColor: '#ffffff',
                    hoverOffset: 7
                }]
            },

            options: {
                responsive: true,
                maintainAspectRatio: false,

                plugins: {
                    legend: {
                        position: 'bottom',

                        labels: {
                            usePointStyle: true,
                            padding: 18,
                            font: chartFont
                        }
                    },

                    tooltip: {
                        callbacks: {
                            label: function(context) {
                                return context.label + ': ' + moneyFormat(context.raw);
                            }
                        }
                    }
                },

                cutout: '65%'
            }
        });
    }

    // REGION REVENUE CHART
    const regionCanvas = document.getElementById('regionRevenueChart');

    if (regionCanvas && data.regionLabels.length > 0) {

        new Chart(regionCanvas, {
            type: 'bar',

            data: {
                labels: data.regionLabels,

                datasets: [{
                    label: 'Revenue',
                    data: data.regionRevenue,
                    backgroundColor: '#ed86b0',
                    borderRadius: 7,
                    maxBarThickness: 45
                }]
            },

            options: {
                responsive: true,
                maintainAspectRatio: false,

                plugins: {
                    legend: {
                        display: false
                    },

                    tooltip: {
                        callbacks: {
                            label: function(context) {
                                return moneyFormat(context.raw);
                            }
                        }
                    }
                },

                scales: {
                    y: {
                        beginAtZero: true,

                        ticks: {
                            font: chartFont,

                            callback: function(value) {
                                return 'RM' + Number(value).toLocaleString('en-MY');
                            }
                        },

                        grid: {
                            color: '#f5edf1'
                        }
                    },

                    x: {
                        ticks: {
                            font: chartFont
                        },

                        grid: {
                            display: false
                        }
                    }
                }
            }
        });
    }

});
</script>

<script src="analytics.js"></script>

<?php require __DIR__ . '/partials_footer.php'; ?>
