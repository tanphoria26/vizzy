
<?php
require_once 'config.php';

$user = require_login($pdo);

$id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);

if (!$id) {
    exit('Invalid dashboard ID.');
}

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

$config = json_decode($dashboard['dashboard_config'] ?? '{}', true);

if (!is_array($config)) {
    $config = [];
}

$chart = $config['main_chart'] ?? [];

$chartType = $chart['type'] ?? 'bar';
$chartColor = $chart['color'] ?? '#9f2457';

$pageTitle = 'Customize Dashboard';

require 'partials_header.php';
?>

<link rel="stylesheet" href="assets/dashboard.css">

<style>
.customize-container {
    max-width: 850px;
    margin: 25px auto;
}

.customize-card {
    background: white;
    padding: 28px;
    border-radius: 14px;
    border: 1px solid #eee8ef;
    margin-bottom: 18px;
}

.customize-card h2 {
    color: #9f2457;
    font-size: 19px;
    margin-bottom: 20px;
}

.customize-field {
    margin-bottom: 20px;
}

.customize-field label {
    display: block;
    font-weight: 600;
    margin-bottom: 8px;
    color: #514957;
}

.customize-field input,
.customize-field select {
    width: 100%;
    padding: 12px;
    border: 1px solid #e5dce4;
    border-radius: 8px;
    font: inherit;
}

.color-row {
    display: flex;
    align-items: center;
    gap: 15px;
}

.color-row input {
    width: 65px;
    height: 45px;
    padding: 3px;
    cursor: pointer;
}

.order-item {
    display: flex;
    justify-content: space-between;
    align-items: center;
    padding: 12px;
    border: 1px solid #eee8ef;
    border-radius: 8px;
    margin-bottom: 9px;
}

.order-buttons button {
    border: 0;
    background: #fff0f6;
    color: #9f2457;
    padding: 7px 11px;
    border-radius: 6px;
    cursor: pointer;
    margin-left: 4px;
}

.customize-actions {
    display: flex;
    gap: 12px;
    justify-content: flex-end;
}

.customize-actions button,
.customize-actions a {
    padding: 12px 20px;
    border-radius: 8px;
    border: 0;
    text-decoration: none;
    cursor: pointer;
    font-weight: 600;
}

.save-custom {
    background: #9f2457;
    color: white;
}

.cancel-custom {
    background: #f5edf2;
    color: #514957;
}

#saveMessage {
    margin-top: 15px;
    font-size: 14px;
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
                <span class="crumb">MY DASHBOARDS / CUSTOMIZE</span>
                <h1>Customize Dashboard</h1>
                <p class="subheading">Personalise your dashboard appearance.</p>
            </div>

            <a href="dashboard_view.php?id=<?= (int)$id ?>"
               class="btn-outline">← Back</a>
        </div>

        <div class="customize-container">

            <div class="customize-card">
                <h2>Dashboard Information</h2>

                <div class="customize-field">
                    <label for="customTitle">Dashboard Title</label>
                    <input
                        id="customTitle"
                        maxlength="150"
                        value="<?= e($dashboard['title']) ?>"
                    >
                </div>

                <div class="customize-field">
                    <label for="customDescription">Description</label>
                    <input
                        id="customDescription"
                        value="<?= e($dashboard['description'] ?? '') ?>"
                    >
                </div>
            </div>

            <div class="customize-card">
                <h2>Chart Appearance</h2>

                <div class="customize-field">
                    <label for="chartType">Chart Type</label>

                    <select id="chartType">
                        <option value="bar" <?= $chartType === 'bar' ? 'selected' : '' ?>>Bar Chart</option>
                        <option value="line" <?= $chartType === 'line' ? 'selected' : '' ?>>Line Chart</option>
                        <option value="area" <?= $chartType === 'area' ? 'selected' : '' ?>>Area Chart</option>
                        <option value="pie" <?= $chartType === 'pie' ? 'selected' : '' ?>>Pie Chart</option>
                        <option value="donut" <?= $chartType === 'donut' ? 'selected' : '' ?>>Donut Chart</option>
                    </select>
                </div>

                <div class="customize-field">
                    <label for="chartColor">Chart Colour</label>

                    <div class="color-row">
                        <input
                            type="color"
                            id="chartColor"
                            value="<?= e($chartColor) ?>"
                        >
                        <span id="colorValue"><?= e($chartColor) ?></span>
                    </div>
                </div>
            </div>

            <div class="customize-card">
                <h2>Chart Arrangement</h2>
                <p>Use the arrows to change the chart display order.</p>

                <div id="chartOrder">

                    <?php
                    $defaultOrder = [
                        'mainChart' => 'Main Sales Chart',
                        'quantityChart' => 'Quantity by Product',
                        'dateChart' => 'Sales Over Time',
                        'productChart' => 'Sales by Product',
                        'regionChart' => 'Sales by Region'
                    ];

                    $savedOrder = $config['chart_order'] ?? array_keys($defaultOrder);

                    foreach ($defaultOrder as $key => $label):
                        if (!in_array($key, $savedOrder, true)) {
                            $savedOrder[] = $key;
                        }
                    endforeach;

                    foreach ($savedOrder as $key):
                        if (!isset($defaultOrder[$key])) continue;
                    ?>
                        <div class="order-item" data-chart="<?= e($key) ?>">
                            <span><?= e($defaultOrder[$key]) ?></span>

                            <div class="order-buttons">
                                <button type="button" class="move-up">↑</button>
                                <button type="button" class="move-down">↓</button>
                            </div>
                        </div>
                    <?php endforeach; ?>

                </div>
            </div>

            <div class="customize-actions">
                <a class="cancel-custom"
                   href="dashboard_view.php?id=<?= (int)$id ?>">
                    Cancel
                </a>

                <button type="button" class="save-custom" id="saveCustomize">
                    Save Changes
                </button>
            </div>

            <p id="saveMessage"></p>

        </div>

    </main>
</div>

<script>
const dashboardId = <?= (int)$id ?>;

const existingConfig = <?= json_encode(
    $config,
    JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT
) ?>;

const colorInput = document.getElementById('chartColor');
const colorValue = document.getElementById('colorValue');

colorInput.addEventListener('input', function () {
    colorValue.textContent = this.value;
});

document.querySelectorAll('.move-up').forEach(button => {
    button.addEventListener('click', function () {
        const item = this.closest('.order-item');
        const previous = item.previousElementSibling;

        if (previous) {
            item.parentNode.insertBefore(item, previous);
        }
    });
});

document.querySelectorAll('.move-down').forEach(button => {
    button.addEventListener('click', function () {
        const item = this.closest('.order-item');
        const next = item.nextElementSibling;

        if (next) {
            item.parentNode.insertBefore(next, item);
        }
    });
});

document.getElementById('saveCustomize').addEventListener('click', async function () {

    const message = document.getElementById('saveMessage');
    const button = this;

    const updatedConfig = {
        ...existingConfig,

        main_chart: {
            ...(existingConfig.main_chart || {}),
            type: document.getElementById('chartType').value,
            color: colorInput.value
        },

        chart_order: Array.from(
            document.querySelectorAll('.order-item')
        ).map(item => item.dataset.chart)
    };

    button.disabled = true;
    button.textContent = 'Saving...';
    message.textContent = '';

    try {
        const response = await fetch('save_dashboard.php', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json'
            },
            body: JSON.stringify({
                dashboard_id: dashboardId,
                title: document.getElementById('customTitle').value,
                description: document.getElementById('customDescription').value,
                category: <?= json_encode($dashboard['template_key']) ?>,
                config: updatedConfig
            })
        });

        const result = await response.json();

        if (!response.ok || !result.success) {
            throw new Error(result.message || 'Unable to save changes.');
        }

        message.style.color = 'green';
        message.textContent = 'Changes saved successfully!';

        setTimeout(() => {
            window.location.href = 'dashboard_view.php?id=' + dashboardId;
        }, 900);

    } catch (error) {
        message.style.color = '#c62828';
        message.textContent = error.message;

        button.disabled = false;
        button.textContent = 'Save Changes';
    }
});
</script>

<?php require 'partials_footer.php'; ?>
