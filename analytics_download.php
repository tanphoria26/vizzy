
<?php
require_once 'config.php';

$user = require_login($pdo);

// Temporary sample data.
// This can be connected to the group's database later.
$sales = [
    ['date' => '2026-07-10', 'category' => 'Food',      'amount' => 4500, 'status' => 'Completed'],
    ['date' => '2026-08-15', 'category' => 'Drinks',    'amount' => 3200, 'status' => 'Completed'],
    ['date' => '2026-09-12', 'category' => 'Clothing',  'amount' => 2800, 'status' => 'Completed'],
    ['date' => '2026-10-08', 'category' => 'Food',      'amount' => 1500, 'status' => 'Pending'],
    ['date' => '2026-11-18', 'category' => 'Food',      'amount' => 5200, 'status' => 'Completed'],
    ['date' => '2026-12-05', 'category' => 'Drinks',    'amount' => 4100, 'status' => 'Completed'],
    ['date' => '2026-12-12', 'category' => 'Clothing',  'amount' => 1800, 'status' => 'Cancelled'],
    ['date' => '2026-07-22', 'category' => 'Household', 'amount' => 4600, 'status' => 'Completed']
];

$products = [
    ['name' => 'Product A', 'category' => 'Food',      'sold' => 120, 'stock' => 5],
    ['name' => 'Product B', 'category' => 'Drinks',    'sold' => 90,  'stock' => 25],
    ['name' => 'Product C', 'category' => 'Clothing',  'sold' => 75,  'stock' => 8],
    ['name' => 'Product D', 'category' => 'Household', 'sold' => 60,  'stock' => 40],
    ['name' => 'Product E', 'category' => 'Food',      'sold' => 45,  'stock' => 3],
    ['name' => 'Product F', 'category' => 'Drinks',    'sold' => 35,  'stock' => 18],
    ['name' => 'Product G', 'category' => 'Clothing',  'sold' => 25,  'stock' => 12]
];

$categories = ['Food', 'Drinks', 'Clothing', 'Household'];

$startDate = $_GET['start_date'] ?? '';
$endDate = $_GET['end_date'] ?? '';
$selectedCategory = $_GET['category'] ?? '';

function validDownloadDate($date) {
    if ($date === '') {
        return true;
    }

    $parsed = DateTime::createFromFormat('Y-m-d', $date);

    return $parsed && $parsed->format('Y-m-d') === $date;
}

if (!validDownloadDate($startDate)) {
    $startDate = '';
}

if (!validDownloadDate($endDate)) {
    $endDate = '';
}

if ($startDate !== '' && $endDate !== '' && $startDate > $endDate) {
    $startDate = '';
    $endDate = '';
}

if (!in_array($selectedCategory, $categories, true)) {
    $selectedCategory = '';
}

// Apply the selected filters to sales data.
$filteredSales = array_filter($sales, function ($sale) use (
    $startDate,
    $endDate,
    $selectedCategory
) {
    if ($startDate !== '' && $sale['date'] < $startDate) {
        return false;
    }

    if ($endDate !== '' && $sale['date'] > $endDate) {
        return false;
    }

    if ($selectedCategory !== '' && $sale['category'] !== $selectedCategory) {
        return false;
    }

    return true;
});

// Apply the category filter to product data.
$filteredProducts = array_filter($products, function ($product) use ($selectedCategory) {
    return $selectedCategory === '' || $product['category'] === $selectedCategory;
});

// Download Sales CSV.
if (($_GET['download'] ?? '') === 'sales') {

    $filename = 'VIZZY_Sales_Data.csv';

    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . $filename . '"');

    $output = fopen('php://output', 'w');

    // Helps Excel display characters correctly.
    fwrite($output, "\xEF\xBB\xBF");

    fputcsv($output, [
        'Transaction Date',
        'Category',
        'Total Amount (RM)',
        'Status'
    ]);

    foreach ($filteredSales as $sale) {
        fputcsv($output, [
            $sale['date'],
            $sale['category'],
            number_format($sale['amount'], 2, '.', ''),
            $sale['status']
        ]);
    }

    fclose($output);
    exit;
}

// Download Product Stock CSV.
if (($_GET['download'] ?? '') === 'products') {

    $filename = 'VIZZY_Product_Stock_Data.csv';

    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . $filename . '"');

    $output = fopen('php://output', 'w');

    fwrite($output, "\xEF\xBB\xBF");

    fputcsv($output, [
        'Product Name',
        'Category',
        'Units Sold',
        'Remaining Stock',
        'Stock Status'
    ]);

    foreach ($filteredProducts as $product) {
        $stockStatus = $product['stock'] <= 10 ? 'Low Stock' : 'Available';

        fputcsv($output, [
            $product['name'],
            $product['category'],
            $product['sold'],
            $product['stock'],
            $stockStatus
        ]);
    }

    fclose($output);
    exit;
}

$pageTitle = 'Download Data Tables';
require 'partials_header.php';

$queryParameters = [
    'start_date' => $startDate,
    'end_date' => $endDate,
    'category' => $selectedCategory
];

$salesDownloadUrl = 'analytics_download.php?' .
    http_build_query(array_merge($queryParameters, ['download' => 'sales']));

$productDownloadUrl = 'analytics_download.php?' .
    http_build_query(array_merge($queryParameters, ['download' => 'products']));
?>

<style>
.download-page {
    padding: 25px 0 45px;
}

.download-heading {
    margin-bottom: 25px;
}

.download-heading h1 {
    color: #63384d;
    margin-bottom: 8px;
}

.download-heading p {
    color: #806b75;
}

.download-filter,
.download-card {
    background: #ffffff;
    border: 1px solid #f0dce5;
    border-radius: 15px;
    padding: 24px;
    margin-bottom: 22px;
    box-shadow: 0 5px 18px rgba(120, 65, 90, 0.06);
}

.download-filter h2,
.download-card h2 {
    color: #63384d;
    font-size: 19px;
    margin: 0 0 16px;
}

.download-filter form {
    display: flex;
    flex-wrap: wrap;
    align-items: end;
    gap: 15px;
}

.download-field {
    display: flex;
    flex-direction: column;
    gap: 7px;
    min-width: 160px;
    flex: 1;
}

.download-field label {
    color: #68495a;
    font-size: 13px;
    font-weight: 600;
}

.download-field input,
.download-field select {
    border: 1px solid #e6cbd7;
    border-radius: 8px;
    padding: 10px;
    background: #fffafd;
    color: #543b48;
}

.download-button {
    display: inline-block;
    background: #bd6489;
    color: #ffffff !important;
    padding: 11px 18px;
    border-radius: 8px;
    text-decoration: none !important;
    border: none;
    cursor: pointer;
    font-weight: 600;
    text-align: center;
}

.download-button:hover {
    background: #9f4e70;
}

.download-button.secondary {
    background: #70465a;
}

.download-button.secondary:hover {
    background: #543447;
}

.download-reset {
    color: #9f4e70;
    text-decoration: none;
    padding: 10px;
}

.download-card p {
    color: #806b75;
    line-height: 1.6;
    margin-bottom: 18px;
}

.download-card .download-button {
    margin-top: 5px;
}

.download-icon {
    font-size: 28px;
    margin-bottom: 10px;
}

.download-note {
    background: #fff5f9;
    border-left: 4px solid #bd6489;
    padding: 14px 16px;
    border-radius: 8px;
    color: #70465a;
    margin-top: 20px;
    line-height: 1.6;
}

@media (max-width: 600px) {
    .download-filter form {
        flex-direction: column;
        align-items: stretch;
    }

    .download-field {
        width: 100%;
    }

    .download-filter .download-button {
        width: 100%;
    }
}
</style>

<div class="download-page">

    <div class="download-heading">
        <h1>Download Data Tables</h1>
        <p>Export your VIZZY business data for reporting and further analysis.</p>
    </div>

    <section class="download-filter">
        <h2>Filter Your Data</h2>

        <form method="GET" action="analytics_download.php">

            <div class="download-field">
                <label for="start_date">Start Date</label>
                <input
                    type="date"
                    id="start_date"
                    name="start_date"
                    value="<?= e($startDate) ?>"
                >
            </div>

            <div class="download-field">
                <label for="end_date">End Date</label>
                <input
                    type="date"
                    id="end_date"
                    name="end_date"
                    value="<?= e($endDate) ?>"
                >
            </div>

            <div class="download-field">
                <label for="category">Product Category</label>
                <select name="category" id="category">
                    <option value="">All Categories</option>

                    <?php foreach ($categories as $category): ?>
                        <option
                            value="<?= e($category) ?>"
                            <?= $selectedCategory === $category ? 'selected' : '' ?>
                        >
                            <?= e($category) ?>
                        </option>
                    <?php endforeach; ?>

                </select>
            </div>

            <button type="submit" class="download-button">
                Apply Filters
            </button>

            <a href="analytics_download.php" class="download-reset">
                Reset
            </a>

        </form>
    </section>

    <section class="download-card">
        <div class="download-icon">📊</div>

        <h2>Sales Data</h2>

        <p>
            Download transaction information, including transaction dates,
            product categories, total amounts and payment statuses.
        </p>

        <p>
            <strong>Records available:</strong>
            <?= count($filteredSales) ?> transactions
        </p>

        <a href="<?= e($salesDownloadUrl) ?>" class="download-button">
            Download Sales CSV
        </a>
    </section>

    <section class="download-card">
        <div class="download-icon">📦</div>

        <h2>Product Stock Data</h2>

        <p>
            Download product information, including product names, categories,
            units sold, remaining stock and stock availability.
        </p>

        <p>
            <strong>Products available:</strong>
            <?= count($filteredProducts) ?> products
        </p>

        <a href="<?= e($productDownloadUrl) ?>" class="download-button secondary">
            Download Product Stock CSV
        </a>
    </section>

    <div class="download-note">
        <strong>Note:</strong> The downloaded CSV files can be opened using
        Microsoft Excel or other spreadsheet applications. The selected
        filters will be applied to the downloaded data.
    </div>

</div>

<?php require 'partials_footer.php'; ?>
