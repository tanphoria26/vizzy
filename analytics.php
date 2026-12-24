
<?php
require_once 'config.php';

$user = require_login($pdo);
$pageTitle = 'Analytics';

// TEMPORARY SAMPLE DATA
$sales = [
    ['amount' => 4500, 'status' => 'Completed', 'date' => '2026-07-10', 'category' => 'Food'],
    ['amount' => 3200, 'status' => 'Completed', 'date' => '2026-08-15', 'category' => 'Drinks'],
    ['amount' => 2800, 'status' => 'Completed', 'date' => '2026-09-12', 'category' => 'Clothing'],
    ['amount' => 1500, 'status' => 'Pending', 'date' => '2026-10-08', 'category' => 'Food'],
    ['amount' => 5200, 'status' => 'Completed', 'date' => '2026-11-18', 'category' => 'Food'],
    ['amount' => 4100, 'status' => 'Completed', 'date' => '2026-12-05', 'category' => 'Drinks'],
    ['amount' => 1800, 'status' => 'Cancelled', 'date' => '2026-12-12', 'category' => 'Clothing'],
    ['amount' => 4600, 'status' => 'Completed', 'date' => '2026-07-22', 'category' => 'Household']
];

$products = [
    ['name' => 'Product A', 'stock' => 5, 'sold' => 120, 'category' => 'Food'],
    ['name' => 'Product B', 'stock' => 25, 'sold' => 90, 'category' => 'Drinks'],
    ['name' => 'Product C', 'stock' => 8, 'sold' => 75, 'category' => 'Clothing'],
    ['name' => 'Product D', 'stock' => 40, 'sold' => 60, 'category' => 'Household'],
    ['name' => 'Product E', 'stock' => 3, 'sold' => 45, 'category' => 'Food'],
    ['name' => 'Product F', 'stock' => 18, 'sold' => 35, 'category' => 'Drinks'],
    ['name' => 'Product G', 'stock' => 12, 'sold' => 25, 'category' => 'Clothing']
];

$categories = ['Food', 'Drinks', 'Clothing', 'Household'];

// FILTER VALUES
$startDate = $_GET['start_date'] ?? '';
$endDate = $_GET['end_date'] ?? '';
$selectedCategory = $_GET['category'] ?? '';

function validAnalyticsDate($date)
{
    if ($date === '') {
        return true;
    }

    $parsed = DateTime::createFromFormat('Y-m-d', $date);

    return $parsed && $parsed->format('Y-m-d') === $date;
}

if (!validAnalyticsDate($startDate)) {
    $startDate = '';
}

if (!validAnalyticsDate($endDate)) {
    $endDate = '';
}

if (!in_array($selectedCategory, $categories, true)) {
    $selectedCategory = '';
}

$filterError = '';

if ($startDate !== '' && $endDate !== '' && $startDate > $endDate) {
    $filterError = 'Start date cannot be later than end date.';
    $startDate = '';
    $endDate = '';
}

// APPLY SALES FILTERS
$filteredSales = array_values(array_filter($sales, function ($sale) use (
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
}));

$completedSales = array_values(array_filter($filteredSales, function ($sale) {
    return $sale['status'] === 'Completed';
}));

// STATISTICS
$totalRevenue = array_sum(array_column($completedSales, 'amount'));
$totalSales = count($completedSales);
$averageSales = $totalSales > 0 ? $totalRevenue / $totalSales : 0;

// PRODUCT INFORMATION
$filteredProducts = array_values(array_filter($products, function ($product) use ($selectedCategory) {
    return $selectedCategory === '' || $product['category'] === $selectedCategory;
}));

$totalProducts = count($filteredProducts);

$lowStockProducts = array_values(array_filter($filteredProducts, function ($product) {
    return $product['stock'] <= 10;
}));

$totalLowStock = count($lowStockProducts);

// PRODUCT INSIGHTS
$bestProduct = null;
$lowestProduct = null;

if (!empty($filteredProducts)) {
    $sortedProducts = $filteredProducts;

    usort($sortedProducts, function ($a, $b) {
        return $b['sold'] <=> $a['sold'];
    });

    $bestProduct = $sortedProducts[0];
    $lowestProduct = $sortedProducts[count($sortedProducts) - 1];
}

// CATEGORY REVENUE
$categoryRevenue = [];

foreach ($completedSales as $sale) {
    $category = $sale['category'];

    if (!isset($categoryRevenue[$category])) {
        $categoryRevenue[$category] = 0;
    }

    $categoryRevenue[$category] += $sale['amount'];
}

$topCategory = null;
$lowestCategory = null;

if (!empty($categoryRevenue)) {
    arsort($categoryRevenue);
    $topCategory = array_key_first($categoryRevenue);

    $ascendingCategories = $categoryRevenue;
    asort($ascendingCategories);
    $lowestCategory = array_key_first($ascendingCategories);
}

// MONTHLY REVENUE
$monthlyRevenue = [];

foreach ($completedSales as $sale) {
    $month = date('F', strtotime($sale['date']));

    if (!isset($monthlyRevenue[$month])) {
        $monthlyRevenue[$month] = 0;
    }

    $monthlyRevenue[$month] += $sale['amount'];
}

$monthNames = array_keys($monthlyRevenue);
$monthValues = array_values($monthlyRevenue);

$highestMonth = null;

if (!empty($monthlyRevenue)) {
    $highestMonth = array_search(max($monthlyRevenue), $monthlyRevenue);
}

$chartCategoryLabels = array_keys($categoryRevenue);
$chartCategoryValues = array_values($categoryRevenue);

require 'partials_header.php';
?>

<link rel="stylesheet" href="analytics.css">

<div class="analytics-page">

    <div class="analytics-heading">
        <div>
            <p class="eyebrow">VIZZY BUSINESS REPORT</p>
            <h1>Analytics Dashboard</h1>
            <p class="heading-description">
                Monitor your business performance and explore your sales data.
            </p>
        </div>

        <div class="export-buttons">
            <button type="button" id="exportPdf" class="export-button">
                Download PDF
            </button>

            <button type="button" id="exportPng" class="export-button secondary">
                Download PNG
            </button>
        </div>
    </div>

    <!-- EXPORT AREA -->
    <div id="analyticsExportArea">

        <div class="export-report-heading">
            <p class="eyebrow">VIZZY BUSINESS REPORT</p>
            <h2>Analytics Dashboard Report</h2>
            <p>Generated on <?php echo date('d M Y'); ?></p>
        </div>

        <!-- FILTERS -->
        <section class="filter-panel">
            <div class="filter-heading">
                <h2>Dashboard Filters</h2>
                <p>Filter your dashboard by date and product category.</p>
            </div>

            <?php if ($filterError !== ''): ?>
                <p class="filter-error"><?php echo e($filterError); ?></p>
            <?php endif; ?>

            <form method="GET" action="analytics.php" class="filter-form">

                <div class="filter-field">
                    <label for="start_date">Start Date</label>
                    <input type="date" id="start_date" name="start_date"
                        value="<?php echo e($startDate); ?>">
                </div>

                <div class="filter-field">
                    <label for="end_date">End Date</label>
                    <input type="date" id="end_date" name="end_date"
                        value="<?php echo e($endDate); ?>">
                </div>

                <div class="filter-field">
                    <label for="category">Product Category</label>
                    <select id="category" name="category">
                        <option value="">All Categories</option>

                        <?php foreach ($categories as $category): ?>
                            <option value="<?php echo e($category); ?>"
                                <?php echo $selectedCategory === $category ? 'selected' : ''; ?>>
                                <?php echo e($category); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="filter-actions">
                    <button type="submit" class="filter-button">Apply Filters</button>
                    <a href="analytics.php" class="reset-button">Reset</a>
                </div>

            </form>
        </section>

        <!-- STATISTICS -->
        <section class="stats-grid">

            <div class="stat-card">
                <div class="stat-icon">RM</div>
                <p>Total Revenue</p>
                <h2>RM <?php echo number_format($totalRevenue, 2); ?></h2>
                <span>Completed sales only</span>
            </div>

            <div class="stat-card">
                <div class="stat-icon">#</div>
                <p>Total Sales</p>
                <h2><?php echo number_format($totalSales); ?></h2>
                <span>Completed transactions</span>
            </div>

            <div class="stat-card">
                <div class="stat-icon">P</div>
                <p>Total Products</p>
                <h2><?php echo number_format($totalProducts); ?></h2>
                <span>Selected category</span>
            </div>

            <div class="stat-card">
                <div class="stat-icon">!</div>
                <p>Low Stock Products</p>
                <h2><?php echo number_format($totalLowStock); ?></h2>
                <span>Stock level of 10 or below</span>
            </div>

        </section>

        <section class="average-card">
            <div>
                <p>Average Sales Value</p>
                <h2>RM <?php echo number_format($averageSales, 2); ?></h2>
            </div>
            <span>Average revenue per completed transaction</span>
        </section>

        <!-- CHARTS -->
        <section class="charts-grid">

            <div class="panel">
                <div class="panel-heading">
                    <h2>Monthly Revenue</h2>
                    <p>Explore revenue from completed transactions.</p>
                </div>

                <div class="chart-controls">
                    <label for="chartTypeSelector">Chart Type</label>

                    <select id="chartTypeSelector">
                        <option value="bar">Bar Chart</option>
                        <option value="line">Line Chart</option>
                    </select>
                </div>

                <div class="chart-container">
                    <canvas id="monthlyRevenueChart"></canvas>
                </div>
            </div>

            <div class="panel">
                <div class="panel-heading">
                    <h2>Revenue by Category</h2>
                    <p>Explore revenue distribution by category.</p>
                </div>

                <div class="chart-container">
                    <canvas id="categoryRevenueChart"></canvas>
                </div>
            </div>

        </section>

        <div id="chartInteractionMessage" class="chart-interaction-message">
            Hover over or click a chart element to explore sales information.
        </div>

        <!-- BUSINESS INSIGHTS -->
        <section class="insights-section">

            <div class="section-heading">
                <p class="eyebrow">PERFORMANCE REVIEW</p>
                <h2>Business Insights</h2>
            </div>

            <div class="insights-grid">

                <div class="insight-card">
                    <span class="insight-label">Best-Selling Product</span>
                    <h3><?php echo $bestProduct ? e($bestProduct['name']) : 'No data'; ?></h3>
                    <p>
                        <?php echo $bestProduct
                            ? number_format($bestProduct['sold']) . ' units sold.'
                            : 'No product information available.'; ?>
                    </p>
                </div>

                <div class="insight-card">
                    <span class="insight-label">Lowest-Selling Product</span>
                    <h3><?php echo $lowestProduct ? e($lowestProduct['name']) : 'No data'; ?></h3>
                    <p>
                        <?php echo $lowestProduct
                            ? number_format($lowestProduct['sold']) . ' units sold.'
                            : 'No product information available.'; ?>
                    </p>
                </div>

                <div class="insight-card">
                    <span class="insight-label">Top Revenue Category</span>
                    <h3><?php echo $topCategory ? e($topCategory) : 'No data'; ?></h3>
                    <p>
                        <?php echo $topCategory
                            ? 'RM ' . number_format($categoryRevenue[$topCategory], 2) . ' revenue.'
                            : 'No completed sales available.'; ?>
                    </p>
                </div>

                <div class="insight-card">
                    <span class="insight-label">Lowest Revenue Category</span>
                    <h3><?php echo $lowestCategory ? e($lowestCategory) : 'No data'; ?></h3>
                    <p>
                        <?php echo $lowestCategory
                            ? 'RM ' . number_format($categoryRevenue[$lowestCategory], 2) . ' revenue.'
                            : 'No completed sales available.'; ?>
                    </p>
                </div>

                <div class="insight-card">
                    <span class="insight-label">Highest Revenue Month</span>
                    <h3><?php echo $highestMonth ? e($highestMonth) : 'No data'; ?></h3>
                    <p>Based on the selected filters.</p>
                </div>

                <div class="insight-card">
                    <span class="insight-label">Filtered Transactions</span>
                    <h3><?php echo count($filteredSales); ?></h3>
                    <p>Transactions matching your selected filters.</p>
                </div>

            </div>
        </section>

        <!-- LOW STOCK TABLE -->
        <section class="panel restock-panel">

            <div class="panel-heading">
                <h2>Low Stock Products</h2>
                <p>Products that may require restocking.</p>
            </div>

            <div class="table-wrapper">
                <table class="restock-table">

                    <thead>
                        <tr>
                            <th>Product</th>
                            <th>Category</th>
                            <th>Units Sold</th>
                            <th>Remaining Stock</th>
                            <th>Status</th>
                        </tr>
                    </thead>

                    <tbody>
                        <?php if (empty($lowStockProducts)): ?>
                            <tr>
                                <td colspan="5" class="empty-message">
                                    No low-stock products found.
                                </td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($lowStockProducts as $product): ?>
                                <tr>
                                    <td><?php echo e($product['name']); ?></td>
                                    <td><?php echo e($product['category']); ?></td>
                                    <td><?php echo number_format($product['sold']); ?></td>
                                    <td><?php echo number_format($product['stock']); ?></td>
                                    <td><span class="stock-warning">Low Stock</span></td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>

                </table>
            </div>
        </section>

    </div>
    <!-- END EXPORT AREA -->

</div>

<!-- EXTERNAL LIBRARIES -->
<script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
<script src="https://cdnjs.cloudflare.com/ajax/libs/html2canvas/1.4.1/html2canvas.min.js"></script>
<script src="https://cdnjs.cloudflare.com/ajax/libs/jspdf/2.5.1/jspdf.umd.min.js"></script>

<script>
window.analyticsData = {
    months: <?php echo json_encode($monthNames); ?>,
    revenue: <?php echo json_encode($monthValues); ?>,
    categories: <?php echo json_encode($chartCategoryLabels); ?>,
    categoryRevenue: <?php echo json_encode($chartCategoryValues); ?>
};
</script>

<script src="analytics.js"></script>

<?php require 'partials_footer.php'; ?>
