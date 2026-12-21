
<?php
require_once 'config.php';

$user = require_login($pdo);
$pageTitle = 'Analytics';

/* TEMPORARY SAMPLE DATA */

$sales = [
    ['amount'=>4500,'status'=>'Completed','month'=>'July','category'=>'Food'],
    ['amount'=>3200,'status'=>'Completed','month'=>'August','category'=>'Drinks'],
    ['amount'=>2800,'status'=>'Completed','month'=>'September','category'=>'Clothing'],
    ['amount'=>1500,'status'=>'Pending','month'=>'October','category'=>'Food'],
    ['amount'=>5200,'status'=>'Completed','month'=>'November','category'=>'Food'],
    ['amount'=>4100,'status'=>'Completed','month'=>'December','category'=>'Drinks'],
    ['amount'=>1800,'status'=>'Cancelled','month'=>'December','category'=>'Clothing'],
    ['amount'=>4600,'status'=>'Completed','month'=>'July','category'=>'Household']
];

$products = [
    ['name'=>'Product A','stock'=>5,'sold'=>120],
    ['name'=>'Product B','stock'=>25,'sold'=>90],
    ['name'=>'Product C','stock'=>8,'sold'=>75],
    ['name'=>'Product D','stock'=>40,'sold'=>60],
    ['name'=>'Product E','stock'=>3,'sold'=>45],
    ['name'=>'Product F','stock'=>18,'sold'=>35],
    ['name'=>'Product G','stock'=>12,'sold'=>25]
];

/* STATISTICAL CALCULATIONS */

$completed = array_filter(
    $sales,
    fn($sale) => $sale['status'] === 'Completed'
);

$revenue = array_sum(array_column($completed, 'amount'));
$totalSales = count($completed);
$totalProducts = count($products);

$lowStockProducts = array_values(array_filter(
    $products,
    fn($product) => $product['stock'] <= 10
));

$lowStock = count($lowStockProducts);

$averageSales = $totalSales > 0 ? $revenue / $totalSales : 0;

/* BEST AND LOWEST SELLING PRODUCTS */

$bestProduct = $products[0];
$lowestProduct = $products[0];

foreach ($products as $product) {
    if ($product['sold'] > $bestProduct['sold']) {
        $bestProduct = $product;
    }

    if ($product['sold'] < $lowestProduct['sold']) {
        $lowestProduct = $product;
    }
}

/* CATEGORY REVENUE */

$categoryRevenue = [];

foreach ($completed as $sale) {
    $categoryRevenue[$sale['category']] =
        ($categoryRevenue[$sale['category']] ?? 0) + $sale['amount'];
}

arsort($categoryRevenue);

$topCategory = array_key_first($categoryRevenue);
$lowestCategory = array_key_last($categoryRevenue);

/* MONTHLY REVENUE */

$months = ['July','August','September','October','November','December'];

$monthlyRevenue = [];

foreach ($completed as $sale) {
    $monthlyRevenue[$sale['month']] =
        ($monthlyRevenue[$sale['month']] ?? 0) + $sale['amount'];
}

$monthlyValues = [];

foreach ($months as $month) {
    $monthlyValues[] = $monthlyRevenue[$month] ?? 0;
}

$highestMonth = $months[0];

foreach ($months as $month) {
    if (($monthlyRevenue[$month] ?? 0) >
        ($monthlyRevenue[$highestMonth] ?? 0)) {
        $highestMonth = $month;
    }
}

/* REVENUE TREND */

$lastMonth = $monthlyRevenue['December'] ?? 0;
$previousMonth = $monthlyRevenue['November'] ?? 0;

if ($previousMonth > 0) {
    $trendPercentage = (($lastMonth - $previousMonth) / $previousMonth) * 100;
} else {
    $trendPercentage = 0;
}

require 'partials_header.php';
?>

<link rel="stylesheet" href="analytics.css">

<div class="analytics-page">

    <section class="analytics-heading">
        <div>
            <p class="eyebrow">VIZZY RETAIL MANAGEMENT</p>
            <h1>Analytics Dashboard</h1>
            <p>Monitor your business performance and discover valuable insights.</p>
        </div>

        <div class="report-label">
            <span>REPORT OVERVIEW</span>
            <strong>Business Performance</strong>
        </div>
    </section>

    <!-- SUMMARY CARDS -->

    <section class="stats-grid">

        <div class="stat-card">
            <div class="stat-icon">RM</div>
            <p>Total Revenue</p>
            <h2>RM <?= number_format($revenue,2) ?></h2>
            <small>Completed transactions</small>
        </div>

        <div class="stat-card">
            <div class="stat-icon">↗</div>
            <p>Total Sales</p>
            <h2><?= number_format($totalSales) ?></h2>
            <small>Completed transactions</small>
        </div>

        <div class="stat-card">
            <div class="stat-icon">▦</div>
            <p>Total Products</p>
            <h2><?= number_format($totalProducts) ?></h2>
            <small>Registered products</small>
        </div>

        <div class="stat-card">
            <div class="stat-icon">!</div>
            <p>Low Stock</p>
            <h2><?= number_format($lowStock) ?></h2>
            <small>Products needing attention</small>
        </div>

    </section>

    <section class="average-card">
        <div>
            <p>Average Sales Value</p>
            <h2>RM <?= number_format($averageSales,2) ?></h2>
            <small>Average revenue per completed transaction</small>
        </div>
        <div class="average-icon">♡</div>
    </section>

    <!-- CHARTS -->

    <section class="charts-grid">

        <div class="panel">
            <div class="panel-heading">
                <div>
                    <h3>Monthly Revenue</h3>
                    <p>Revenue performance throughout the year</p>
                </div>
            </div>
            <canvas id="revenueChart"></canvas>
        </div>

        <div class="panel">
            <div class="panel-heading">
                <div>
                    <h3>Sales by Category</h3>
                    <p>Revenue distribution by category</p>
                </div>
            </div>
            <canvas id="categoryChart"></canvas>
        </div>

    </section>

    <!-- DATA INSIGHTS -->

    <section class="insights-section">

        <div class="section-heading">
            <h2>Business Insights</h2>
            <p>Automatically generated observations from business data</p>
        </div>

        <div class="insights-grid">

            <div class="insight-card">
                <span>BEST-SELLING PRODUCT</span>
                <h3><?= e($bestProduct['name']) ?></h3>
                <p>
                    This product recorded <?= number_format($bestProduct['sold']) ?>
                    units sold, making it the best-selling product.
                </p>
            </div>

            <div class="insight-card">
                <span>LOWEST-SELLING PRODUCT</span>
                <h3><?= e($lowestProduct['name']) ?></h3>
                <p>
                    This product recorded <?= number_format($lowestProduct['sold']) ?>
                    units sold, the lowest among the sample products.
                </p>
            </div>

            <div class="insight-card">
                <span>TOP REVENUE CATEGORY</span>
                <h3><?= e($topCategory ?? 'No data') ?></h3>
                <p>This category generated the highest revenue.</p>
            </div>

            <div class="insight-card">
                <span>LOWEST REVENUE CATEGORY</span>
                <h3><?= e($lowestCategory ?? 'No data') ?></h3>
                <p>This category generated the lowest revenue.</p>
            </div>

            <div class="insight-card">
                <span>HIGHEST REVENUE MONTH</span>
                <h3><?= e($highestMonth) ?></h3>
                <p>This month recorded the highest monthly revenue.</p>
            </div>

            <div class="insight-card">
                <span>MONTHLY REVENUE TREND</span>
                <h3 class="<?= $trendPercentage >= 0 ? 'trend-up' : 'trend-down' ?>">
                    <?= $trendPercentage >= 0 ? '↑ Increase' : '↓ Decrease' ?>
                </h3>
                <p>
                    <?= number_format(abs($trendPercentage),2) ?>%
                    <?= $trendPercentage >= 0 ? 'increase' : 'decrease' ?>
                    from November to December.
                </p>
            </div>

        </div>

    </section>

    <!-- RESTOCK ALERT -->

    <section class="panel table-panel">

        <div class="panel-heading">
            <div>
                <h3>Inventory Restock Alerts</h3>
                <p>Products with 10 or fewer units remaining</p>
            </div>
        </div>

        <div class="table-scroll">
            <table>
                <thead>
                    <tr>
                        <th>Product Name</th>
                        <th>Stock Quantity</th>
                        <th>Units Sold</th>
                        <th>Recommendation</th>
                    </tr>
                </thead>

                <tbody>
                    <?php if (count($lowStockProducts) > 0): ?>

                        <?php foreach ($lowStockProducts as $product): ?>
                        <tr>
                            <td><?= e($product['name']) ?></td>
                            <td><?= $product['stock'] ?></td>
                            <td><?= $product['sold'] ?></td>
                            <td><span class="status-low">Restock Required</span></td>
                        </tr>
                        <?php endforeach; ?>

                    <?php else: ?>
                        <tr>
                            <td colspan="4">No low-stock products found.</td>
                        </tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>

    </section>

</div>

<script src="https://cdn.jsdelivr.net/npm/chart.js"></script>

<script>
window.analyticsData = {
    months: <?= json_encode($months) ?>,
    revenue: <?= json_encode($monthlyValues) ?>,
    categories: <?= json_encode(array_keys($categoryRevenue)) ?>,
    categoryValues: <?= json_encode(array_values($categoryRevenue)) ?>
};
</script>

<script src="analytics.js"></script>

<?php require 'partials_footer.php'; ?>
