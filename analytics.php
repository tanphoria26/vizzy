
<?php
require_once 'config.php';

$user = require_login($pdo);
$pageTitle = 'Analytics';

/*
|--------------------------------------------------------------------------
| Temporary sample data
|--------------------------------------------------------------------------
| We will connect this to the database after the group finalises its
| database tables.
*/

$sales = [
    ['amount' => 4500, 'status' => 'Completed', 'date' => '2026-07-10', 'category' => 'Food'],
    ['amount' => 3200, 'status' => 'Completed', 'date' => '2026-08-15', 'category' => 'Drinks'],
    ['amount' => 2800, 'status' => 'Completed', 'date' => '2026-09-12', 'category' => 'Clothing'],
    ['amount' => 1500, 'status' => 'Pending',   'date' => '2026-10-08', 'category' => 'Food'],
    ['amount' => 5200, 'status' => 'Completed', 'date' => '2026-11-18', 'category' => 'Food'],
    ['amount' => 4100, 'status' => 'Completed', 'date' => '2026-12-05', 'category' => 'Drinks'],
    ['amount' => 1800, 'status' => 'Cancelled', 'date' => '2026-12-12', 'category' => 'Clothing'],
    ['amount' => 4600, 'status' => 'Completed', 'date' => '2026-07-22', 'category' => 'Household']
];

$products = [
    ['name' => 'Product A', 'stock' => 5,  'sold' => 120, 'category' => 'Food'],
    ['name' => 'Product B', 'stock' => 25, 'sold' => 90,  'category' => 'Drinks'],
    ['name' => 'Product C', 'stock' => 8,  'sold' => 75,  'category' => 'Clothing'],
    ['name' => 'Product D', 'stock' => 40, 'sold' => 60,  'category' => 'Household'],
    ['name' => 'Product E', 'stock' => 3,  'sold' => 45,  'category' => 'Food'],
    ['name' => 'Product F', 'stock' => 18, 'sold' => 35,  'category' => 'Drinks'],
    ['name' => 'Product G', 'stock' => 12, 'sold' => 25,  'category' => 'Clothing']
];

$categories = ['Food', 'Drinks', 'Clothing', 'Household'];

/*
|--------------------------------------------------------------------------
| Read and validate filters
|--------------------------------------------------------------------------
*/

$startDate = $_GET['start_date'] ?? '';
$endDate = $_GET['end_date'] ?? '';
$selectedCategory = $_GET['category'] ?? '';

$isValidDate = function ($date) {
    if ($date === '') {
        return true;
    }

    $parsedDate = DateTime::createFromFormat('Y-m-d', $date);

    return $parsedDate && $parsedDate->format('Y-m-d') === $date;
};

if (!$isValidDate($startDate)) {
    $startDate = '';
}

if (!$isValidDate($endDate)) {
    $endDate = '';
}

if (!in_array($selectedCategory, $categories, true)) {
    $selectedCategory = '';
}

$filterError = '';

if ($startDate !== '' && $endDate !== '' && $startDate > $endDate) {
    $filterError = 'The start date must not be later than the end date.';
    $startDate = '';
    $endDate = '';
}

/*
|--------------------------------------------------------------------------
| Apply filters to sales
|--------------------------------------------------------------------------
*/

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

/*
|--------------------------------------------------------------------------
| Calculate dashboard statistics
|--------------------------------------------------------------------------
*/

$completedSales = array_filter($filteredSales, function ($sale) {
    return $sale['status'] === 'Completed';
});

$totalRevenue = 0;
foreach ($completedSales as $sale) {
    $totalRevenue += $sale['amount'];
}

$totalSales = count($completedSales);
$averageSales = $totalSales > 0 ? $totalRevenue / $totalSales : 0;

/*
|--------------------------------------------------------------------------
| Filter products by category
|--------------------------------------------------------------------------
| Date filters apply to sales. Inventory figures are not date-based.
*/

$filteredProducts = array_filter($products, function ($product) use ($selectedCategory) {
    return $selectedCategory === '' || $product['category'] === $selectedCategory;
});

$totalProducts = count($filteredProducts);

$lowStockProducts = array_filter($filteredProducts, function ($product) {
    return $product['stock'] <= 10;
});

$totalLowStock = count($lowStockProducts);

/*
|--------------------------------------------------------------------------
| Product insights
|--------------------------------------------------------------------------
*/

$bestProduct = null;
$lowestProduct = null;

if (!empty($filteredProducts)) {
    $productList = array_values($filteredProducts);

    usort($productList, function ($a, $b) {
        return $b['sold'] <=> $a['sold'];
    });

    $bestProduct = $productList[0];
    $lowestProduct = $productList[count($productList) - 1];
}

/*
|--------------------------------------------------------------------------
| Category revenue
|--------------------------------------------------------------------------
*/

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

/*
|--------------------------------------------------------------------------
| Monthly revenue
|--------------------------------------------------------------------------
*/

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

/*
|--------------------------------------------------------------------------
| Prepare chart data
|--------------------------------------------------------------------------
*/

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
                Monitor your business performance and discover useful insights.
            </p>
        </div>

        <div class="report-label">
            <span class="report-dot"></span>
            Business Overview
        </div>
    </div>

    <!-- DASHBOARD FILTERS -->
    <section class="filter-panel">
        <div class="filter-heading">
            <div>
                <h2>Dashboard Filters</h2>
                <p>Choose a date range or product category to filter your results.</p>
            </div>
        </div>

        <?php if ($filterError !== ''): ?>
            <p class="filter-error"><?php echo e($filterError); ?></p>
        <?php endif; ?>

        <form method="GET" action="analytics.php" class="filter-form">

            <div class="filter-field">
                <label for="start_date">Start Date</label>
                <input
                    type="date"
                    id="start_date"
                    name="start_date"
                    value="<?php echo e($startDate); ?>"
                >
            </div>

            <div class="filter-field">
                <label for="end_date">End Date</label>
                <input
                    type="date"
                    id="end_date"
                    name="end_date"
                    value="<?php echo e($endDate); ?>"
                >
            </div>

            <div class="filter-field">
                <label for="category">Product Category</label>
                <select id="category" name="category">
                    <option value="">All Categories</option>

                    <?php foreach ($categories as $category): ?>
                        <option
                            value="<?php echo e($category); ?>"
                            <?php echo $selectedCategory === $category ? 'selected' : ''; ?>
                        >
                            <?php echo e($category); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="filter-actions">
                <button type="submit" class="filter-button">
                    Apply Filters
                </button>

                <a href="analytics.php" class="reset-button">
                    Reset
                </a>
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
            <span>Products in selected category</span>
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
                <p>Revenue from completed transactions</p>
            </div>

            <div class="chart-container">
                <canvas id="monthlyRevenueChart"></canvas>
            </div>
        </div>

        <div class="panel">
            <div class="panel-heading">
                <h2>Revenue by Category</h2>
                <p>Comparison of completed sales by category</p>
            </div>

            <div class="chart-container">
                <canvas id="categoryRevenueChart"></canvas>
            </div>
        </div>

    </section>

    <!-- BUSINESS INSIGHTS -->
    <section class="insights-section">
        <div class="section-heading">
            <div>
                <p class="eyebrow">PERFORMANCE REVIEW</p>
                <h2>Business Insights</h2>
            </div>
        </div>

        <div class="insights-grid">

            <div class="insight-card">
                <span class="insight-label">Best-Selling Product</span>
                <h3><?php echo $bestProduct ? e($bestProduct['name']) : 'No data'; ?></h3>
                <p>
                    <?php
                    echo $bestProduct
                        ? number_format($bestProduct['sold']) . ' units sold.'
                        : 'No product information available.';
                    ?>
                </p>
            </div>

            <div class="insight-card">
                <span class="insight-label">Lowest-Selling Product</span>
                <h3><?php echo $lowestProduct ? e($lowestProduct['name']) : 'No data'; ?></h3>
                <p>
                    <?php
                    echo $lowestProduct
                        ? number_format($lowestProduct['sold']) . ' units sold.'
                        : 'No product information available.';
                    ?>
                </p>
            </div>

            <div class="insight-card">
                <span class="insight-label">Top Revenue Category</span>
                <h3><?php echo $topCategory ? e($topCategory) : 'No data'; ?></h3>
                <p>
                    <?php
                    echo $topCategory
                        ? 'RM ' . number_format($categoryRevenue[$topCategory], 2) . ' revenue.'
                        : 'No completed sales for this selection.';
                    ?>
                </p>
            </div>

            <div class="insight-card">
                <span class="insight-label">Lowest Revenue Category</span>
                <h3><?php echo $lowestCategory ? e($lowestCategory) : 'No data'; ?></h3>
                <p>
                    <?php
                    echo $lowestCategory
                        ? 'RM ' . number_format($categoryRevenue[$lowestCategory], 2) . ' revenue.'
                        : 'No completed sales for this selection.';
                    ?>
                </p>
            </div>

            <div class="insight-card">
                <span class="insight-label">Highest Revenue Month</span>
                <h3><?php echo $highestMonth ? e($highestMonth) : 'No data'; ?></h3>
                <p>Based on the selected date range and category.</p>
            </div>

            <div class="insight-card">
                <span class="insight-label">Filtered Transactions</span>
                <h3><?php echo count($filteredSales); ?></h3>
                <p>
                    Includes completed, pending and cancelled transactions
                    matching the selected filters.
                </p>
            </div>

        </div>
    </section>

    <!-- LOW STOCK TABLE -->
    <section class="panel restock-panel">
        <div class="panel-heading">
            <h2>Low Stock Products</h2>
            <p>Products that may require restocking</p>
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
                                <td>
                                    <span class="stock-warning">Low Stock</span>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </section>

</div>

<script src="https://cdn.jsdelivr.net/npm/chart.js"></script>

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
