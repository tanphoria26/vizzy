
<?php
require_once __DIR__ . '/config.php';

$user = require_login($pdo);

$pageTitle = 'Dashboard Builder';
$currentPage = basename($_SERVER['PHP_SELF']);

function dashboard_file_format(array $dataset): string
{
    $name = (string)($dataset['original_filename'] ?? '');
    if ($name === '') {
        $name = (string)($dataset['stored_filename'] ?? $dataset['display_name'] ?? '');
    }

    $extension = strtolower(pathinfo($name, PATHINFO_EXTENSION));
    $type = strtolower(trim((string)($dataset['file_type'] ?? '')));
    $source = strtolower(trim((string)($dataset['source_type'] ?? '')));

    if ($extension === 'csv' || $type === 'csv' || $source === 'csv') {
        return 'csv';
    }

    if (
        in_array($extension, ['xls', 'xlsx'], true) ||
        in_array($type, ['excel', 'xls', 'xlsx'], true) ||
        in_array($source, ['excel', 'xls', 'xlsx'], true)
    ) {
        return 'excel';
    }

    return 'other';
}

$datasetDeleteMessage = '';
$datasetDeleteError = '';

/*
|--------------------------------------------------------------------------
| DELETE DATASET
|--------------------------------------------------------------------------
*/

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['delete_dataset_id'])) {
    try {
        verify_csrf();

        $deleteId = filter_input(INPUT_POST, 'delete_dataset_id', FILTER_VALIDATE_INT);

        if (!$deleteId) {
            throw new RuntimeException('Invalid dataset selected.');
        }

        $stmt = $pdo->prepare(
            'SELECT * FROM datasets WHERE id = ? AND user_id = ? LIMIT 1'
        );
        $stmt->execute([$deleteId, $user['id']]);
        $datasetToDelete = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$datasetToDelete) {
            throw new RuntimeException('Dataset not found.');
        }

        $stmt = $pdo->prepare(
            'SELECT dashboard_config FROM dashboards
             WHERE user_id = ? AND deleted_at IS NULL'
        );
        $stmt->execute([$user['id']]);

        foreach ($stmt->fetchAll(PDO::FETCH_COLUMN) as $configJson) {
            $config = json_decode((string)$configJson, true);

            if (
                is_array($config) &&
                isset($config['dataset_id']) &&
                (int)$config['dataset_id'] === $deleteId
            ) {
                throw new RuntimeException(
                    'This dataset is being used by a dashboard. Remove or update that dashboard first.'
                );
            }
        }

        $stmt = $pdo->prepare(
            'SELECT COUNT(*) FROM datasets WHERE parent_dataset_id = ?'
        );
        $stmt->execute([$deleteId]);

        if ((int)$stmt->fetchColumn() > 0) {
            throw new RuntimeException(
                'This dataset is linked to another dataset and cannot be deleted yet.'
            );
        }

        $stmt = $pdo->prepare(
            'DELETE FROM datasets WHERE id = ? AND user_id = ?'
        );
        $stmt->execute([$deleteId, $user['id']]);

        $uploadDirectory = realpath(__DIR__ . '/uploads/datasets');

        if ($uploadDirectory && !empty($datasetToDelete['file_path'])) {
            $candidate = (string)$datasetToDelete['file_path'];

            if (
                !preg_match('/^[A-Za-z]:[\\\\\/]/', $candidate) &&
                substr($candidate, 0, 1) !== '/'
            ) {
                $candidate = __DIR__ . '/' . ltrim($candidate, '/\\');
            }

            $filePath = realpath($candidate);
            $allowedPrefix = rtrim($uploadDirectory, DIRECTORY_SEPARATOR)
                . DIRECTORY_SEPARATOR;

            if (
                $filePath &&
                is_file($filePath) &&
                strpos($filePath, $allowedPrefix) === 0
            ) {
                unlink($filePath);
            }
        }

        $datasetDeleteMessage = 'Dataset deleted successfully!';
    } catch (Throwable $e) {
        $datasetDeleteError = $e->getMessage();
    }
}

/*
|--------------------------------------------------------------------------
| LOAD DATASETS
|--------------------------------------------------------------------------
*/

$stmt = $pdo->prepare(
    'SELECT *
     FROM datasets
     WHERE user_id = ?
     ORDER BY created_at DESC'
);

$stmt->execute([$user['id']]);
$availableDatasets = $stmt->fetchAll(PDO::FETCH_ASSOC);

foreach ($availableDatasets as &$dataset) {
    $dataset['display_name'] = trim((string)(
        $dataset['dataset_name']
        ?? $dataset['original_filename']
        ?? $dataset['stored_filename']
        ?? $dataset['file_name']
        ?? $dataset['name']
        ?? 'Untitled Dataset'
    ));
}
unset($dataset);

/*
|--------------------------------------------------------------------------
| READ CSV DATA FOR PREVIEW
|--------------------------------------------------------------------------
*/

$datasetPreviewData = [];

foreach ($availableDatasets as $dataset) {
    $id = (int)$dataset['id'];
    $format = dashboard_file_format($dataset);
    $filePath = '';

    if (!empty($dataset['file_path'])) {
        $candidate = (string)$dataset['file_path'];

        if (
            !preg_match('/^[A-Za-z]:[\\\\\/]/', $candidate) &&
            substr($candidate, 0, 1) !== '/'
        ) {
            $candidate = __DIR__ . '/' . ltrim($candidate, '/\\');
        }

        $resolved = realpath($candidate);

        if ($resolved && is_file($resolved)) {
            $filePath = $resolved;
        }
    }

    if ($filePath === '' && !empty($dataset['stored_filename'])) {
        $candidate = __DIR__ . '/uploads/datasets/'
            . basename((string)$dataset['stored_filename']);

        $resolved = realpath($candidate);

        if ($resolved && is_file($resolved)) {
            $filePath = $resolved;
        }
    }

    $headers = [];
    $rows = [];

    if (
        $format === 'csv' &&
        $filePath !== '' &&
        strtolower(pathinfo($filePath, PATHINFO_EXTENSION)) === 'csv'
    ) {
        $handle = fopen($filePath, 'r');

        if ($handle !== false) {
            $rawHeaders = fgetcsv($handle);

            if (is_array($rawHeaders)) {
                foreach ($rawHeaders as $index => $header) {
                    $header = trim(
                        preg_replace('/^\xEF\xBB\xBF/', '', (string)$header)
                    );

                    if ($header === '') {
                        $header = 'Column ' . ($index + 1);
                    }

                    $uniqueHeader = $header;
                    $suffix = 2;

                    while (in_array($uniqueHeader, $headers, true)) {
                        $uniqueHeader = $header . ' ' . $suffix;
                        $suffix++;
                    }

                    $headers[] = $uniqueHeader;
                }

                $processed = 0;

                while (
                    ($values = fgetcsv($handle)) !== false &&
                    $processed < 5000
                ) {
                    if ($values === [null] || $values === []) {
                        continue;
                    }

                    $row = [];

                    foreach ($headers as $index => $header) {
                        $row[$header] = isset($values[$index])
                            ? trim((string)$values[$index])
                            : '';
                    }

                    $rows[] = $row;
                    $processed++;
                }
            }

            fclose($handle);
        }
    }

    $datasetPreviewData[$id] = [
        'headers' => $headers,
        'rows' => $rows,
        'rowCount' => count($rows),
        'fileType' => $format,
        'fileAvailable' => ($format === 'csv' && $filePath !== '')
    ];
}

/*
|--------------------------------------------------------------------------
| USER DETAILS
|--------------------------------------------------------------------------
*/

$currentUserName = (string)($user['name'] ?? 'User');

if ($currentUserName === '' && !empty($_SESSION['user_id'])) {
    $stmt = $pdo->prepare('SELECT name FROM users WHERE id = ? LIMIT 1');
    $stmt->execute([$_SESSION['user_id']]);
    $currentUserName = (string)($stmt->fetchColumn() ?: 'User');
}

$currentUserInitial = strtoupper(substr($currentUserName, 0, 1));

$navItems = [
    ['file' => 'dashboard.php', 'icon' => '⌂', 'label' => 'Home'],
    ['file' => 'my_dashboards.php', 'icon' => '▦', 'label' => 'My Dashboard'],
    ['file' => 'data_upload.php', 'icon' => '⇧', 'label' => 'Upload Dataset'],
    ['file' => 'data_preparation.php', 'icon' => '⚙', 'label' => 'Data Preparation'],
    ['file' => 'create_dashboard.php', 'icon' => '✎', 'label' => 'Create Dashboard'],
    ['file' => 'analytics.php', 'icon' => '▥', 'label' => 'Analytics'],
    ['file' => 'sheetview.php', 'icon' => '▦', 'label' => 'Google Sheets'],
];
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title><?= e($pageTitle) ?> | VIZZY</title>

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>

    <link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700;800&family=Manrope:wght@500;600;700;800&display=swap" rel="stylesheet">

    <link rel="stylesheet" href="create.css">

    <script src="https://cdn.jsdelivr.net/npm/apexcharts"></script>

    <style>

        /* =========================================
           VIZZY SIDEBAR
        ========================================= */

       .side-nav {
    box-sizing: border-box;
    display: flex;
    flex-direction: column;

    width: 300px !important;
    min-width: 300px !important;
    flex: 0 0 300px !important;

    background: #ffffff;
    border-right: 1px solid #f0e9ed;
}

        /* =========================================
           VIZZY LOGO - MATCH OTHER PAGES
        ========================================= */

        .side-brand {
            display: flex !important;
            align-items: center !important;
            justify-content: flex-start !important;
            width: 100% !important;
            min-height: 100px !important;
            padding: 0 0 22px 8px !important;
            margin: 0 0 35px 0 !important;
            box-sizing: border-box !important;
            border-bottom: 1px solid #f2e8ed !important;
            text-decoration: none !important;
            flex-shrink: 0 !important;
            background: transparent !important;
        }

        .side-brand img {
            display: block !important;
            width: 195px !important;
            height: 85px !important;
            object-fit: contain !important;
            object-position: left center !important;
        }

        /* =========================================
           DATASET OPTIONS
        ========================================= */

        .dataset-option {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 12px;
            cursor: pointer;
        }

        .dataset-select-area {
            display: flex;
            align-items: center;
            flex: 1;
            min-width: 0;
            gap: 12px;
            cursor: pointer;
        }

        .dataset-option input[type="radio"] {
            flex: 0 0 auto;
            cursor: pointer;
        }

        .dataset-option form {
            flex: 0 0 auto;
            margin: 0;
        }

        .dataset-option[hidden] {
            display: none !important;
        }

        .empty-dataset-message {
            display: flex;
            flex-direction: column;
            gap: 7px;
            padding: 18px;
            border: 1px dashed #dfc5d1;
            border-radius: 12px;
            background: #fff9fc;
            color: #705565;
        }

        .empty-dataset-message small {
            color: #8a7881;
        }

        .empty-dataset-message a {
            color: #9f2457;
            font-weight: 700;
            text-decoration: none;
        }

        .dataset-preview-panel {
            margin: 20px 0;
            padding: 20px;
            background: #fff;
            border: 1px solid #ead9e1;
            border-radius: 14px;
        }

        .dataset-preview-table-wrap {
            overflow-x: auto;
        }

        .dataset-preview-table {
            width: 100%;
            border-collapse: collapse;
            font-size: 13px;
            text-align: left;
        }

        .dataset-preview-table th {
            padding: 12px;
            background: #f8edf2;
            color: #705565;
            border-bottom: 1px solid #ead9e1;
            white-space: nowrap;
        }

        .dataset-preview-table td {
            padding: 11px 12px;
            border-bottom: 1px solid #f0e5ea;
            color: #705565;
        }

        .preview-kpi.is-hidden {
            display: none !important;
        }

        .sidebar-overlay {
            display: none;
        }

        .sidebar-overlay.show {
            display: block;
            position: fixed;
            inset: 0;
            z-index: 90;
            background: rgba(30, 10, 20, .48);
        }

        .delete-builder-dataset {
            border: 0;
            border-radius: 8px;
            padding: 7px 11px;
            background: #fff0f6;
            color: #9f2457;
            font-weight: 700;
            cursor: pointer;
        }

        .notice-message {
            padding: 12px 15px;
            margin-bottom: 16px;
            border-radius: 10px;
            font-size: 13px;
        }

        .notice-success {
            background: #eaf8ef;
            color: #21663a;
        }

        .notice-error {
            background: #fff0f0;
            color: #a12c36;
        }

        /* =========================================
           MOBILE
        ========================================= */

        @media (max-width: 760px) {

            .side-nav {
                position: fixed !important;
                top: 0;
                left: 0;
                bottom: 0;
                z-index: 100;
                width: 265px;
                max-width: 85vw;
                transform: translateX(-110%);
                transition: transform .25s ease;
                overflow-y: auto;
            }

            .side-nav.open,
            .analytics-sidebar.open {
                transform: translateX(0);
            }

            .side-brand {
                min-height: 85px !important;
                margin-bottom: 25px !important;
            }

            .side-brand img {
                width: 155px !important;
                height: 70px !important;
            }
        }

        /* Standard VIZZY sidebar used across every page */
        .analytics-sidebar {
            position: fixed !important;
            top: 0 !important;
            left: 0 !important;
            width: 292px !important;
            height: 100vh !important;
            padding: 30px 24px !important;
            box-sizing: border-box !important;
            display: flex !important;
            flex-direction: column !important;
            background: #fff !important;
            border-right: 1px solid #f0e9ed !important;
            overflow-y: auto !important;
            z-index: 99999 !important;
        }
        .analytics-brand {
            display: flex !important;
            align-items: center !important;
            width: 100% !important;
            min-height: 100px !important;
            padding: 0 0 22px 8px !important;
            margin: 0 0 35px !important;
            border-bottom: 1px solid #f2e8ed !important;
        }
        .analytics-brand img {
            width: 195px !important;
            height: 85px !important;
            object-fit: contain !important;
        }
        .analytics-nav-label {
            margin: 0 0 16px 15px !important;
            color: #aaa0a5 !important;
            font-size: 10px !important;
            font-weight: 800 !important;
            letter-spacing: 2px !important;
            text-transform: uppercase !important;
        }
        .analytics-account-label { margin-top: 24px !important; }
        .analytics-nav-link {
            display: flex !important;
            align-items: center !important;
            gap: 16px !important;
            width: 100% !important;
            min-height: 46px !important;
            padding: 12px 17px !important;
            margin-bottom: 7px !important;
            border-radius: 12px !important;
            color: #756970 !important;
            font-size: 13px !important;
            font-weight: 600 !important;
            text-decoration: none !important;
        }
        .analytics-nav-icon {
            display: flex !important;
            align-items: center !important;
            justify-content: center !important;
            width: 19px !important;
            min-width: 19px !important;
            color: #8c7d85 !important;
        }
        .analytics-nav-link:hover,
        .analytics-nav-link.active {
            background: #fff0f5 !important;
            color: #9f2457 !important;
        }
        .analytics-nav-link.active { font-weight: 700 !important; }
        .analytics-nav-link.active .analytics-nav-icon { color: #9f2457 !important; }
        .analytics-sidebar-help {
            margin-top: auto !important;
            padding: 19px !important;
            background: #fffafb !important;
            border: 1px solid #eadde3 !important;
            border-radius: 17px !important;
        }
        .analytics-sidebar-help strong { display: block !important; color: #382631 !important; margin-bottom: 12px !important; }
        .analytics-sidebar-help p { margin: 0 0 13px !important; color: #92838b !important; font-size: 12px !important; line-height: 1.7 !important; }
        .analytics-sidebar-help a { color: #9f2457 !important; font-size: 12px !important; font-weight: 700 !important; }
        .vizzy-main { margin-left: 292px !important; width: calc(100% - 292px) !important; }
        @media (max-width: 768px) {
            .analytics-sidebar {
                width: 220px !important;
                transform: translateX(-110%);
                transition: transform .25s ease;
            }
            .analytics-sidebar.open { transform: translateX(0); }
            .analytics-brand { min-height: 85px !important; margin-bottom: 25px !important; }
            .analytics-brand img { width: 130px !important; height: 70px !important; }
            .vizzy-main { margin-left: 0 !important; width: 100% !important; }
        }


/* DARK MODE NAVBAR TOGGLE */

.topbar-right {
    display: flex;
    align-items: center;
    gap: 18px;
}

.theme-switch {
    display: flex;
    align-items: center;
    gap: 9px;
    cursor: pointer;
    font-size: 12px;
    font-weight: 700;
    color: #705565;
    white-space: nowrap;
}

.theme-switch input {
    position: absolute;
    opacity: 0;
    width: 1px;
    height: 1px;
}

.theme-icon {
    font-size: 18px;
}

.theme-slider {
    position: relative;
    width: 38px;
    height: 21px;
    background: #d8cbd2;
    border-radius: 20px;
    transition: .3s;
}

.theme-slider::before {
    content: "";
    position: absolute;
    width: 15px;
    height: 15px;
    left: 3px;
    top: 3px;
    background: white;
    border-radius: 50%;
    transition: .3s;
}

.theme-switch input:checked + .theme-slider {
    background: #9f2457;
}

.theme-switch input:checked + .theme-slider::before {
    transform: translateX(17px);
}

.theme-switch input:focus-visible + .theme-slider {
    outline: 2px solid #9f2457;
    outline-offset: 3px;
}

@media (max-width: 600px) {
    .theme-switch #themeText {
        display: none;
    }

    .topbar-right {
        gap: 10px;
    }
}

/* ==========================================
   VIZZY DASHBOARD BUILDER - DARK MODE
========================================== */

body[data-theme="dark"],
html[data-theme="dark"] {
    background: #171419 !important;
    color: #f5edf2 !important;
}

/* MAIN PAGE */

body[data-theme="dark"] .vizzy-app,
body[data-theme="dark"] .vizzy-layout,
body[data-theme="dark"] .vizzy-main,
body[data-theme="dark"] .vizzy-content {
    background: #171419 !important;
    color: #f5edf2 !important;
}

/* SIDEBAR */

body[data-theme="dark"] .analytics-sidebar {
    background: #211c23 !important;
    border-right: 1px solid #40313d !important;
}

body[data-theme="dark"] .analytics-brand {
    border-bottom-color: #40313d !important;
}

body[data-theme="dark"] .analytics-nav-label {
    color: #a99aa5 !important;
}

body[data-theme="dark"] .analytics-nav-link {
    color: #d4c6d0 !important;
}

body[data-theme="dark"] .analytics-nav-icon {
    color: #c9a6b9 !important;
}

body[data-theme="dark"] .analytics-nav-link:hover,
body[data-theme="dark"] .analytics-nav-link.active {
    background: #49303f !important;
    color: #f28bb7 !important;
}

body[data-theme="dark"] .analytics-nav-link.active .analytics-nav-icon {
    color: #f28bb7 !important;
}

body[data-theme="dark"] .analytics-sidebar-help {
    background: #2b232d !important;
    border-color: #493744 !important;
}

body[data-theme="dark"] .analytics-sidebar-help strong {
    color: #f5edf2 !important;
}

body[data-theme="dark"] .analytics-sidebar-help p {
    color: #b9aab5 !important;
}

/* TOP NAVIGATION */

body[data-theme="dark"] .vizzy-topbar {
    background: #171419 !important;
    border-bottom: 1px solid #40313d !important;
}

body[data-theme="dark"] .topbar-title {
    color: #f8f0f5 !important;
}

body[data-theme="dark"] .topbar-breadcrumb {
    color: #bcaab7 !important;
}

body[data-theme="dark"] .topbar-user {
    color: #f5edf2 !important;
}

body[data-theme="dark"] .topbar-icon {
    color: #f28bb7 !important;
}

/* PAGE INTRO */

body[data-theme="dark"] .page-intro,
body[data-theme="dark"] .page-intro h2,
body[data-theme="dark"] .page-intro p {
    color: #f5edf2 !important;
}

/* MAIN WHITE BOXES */

body[data-theme="dark"] .builder-settings,
body[data-theme="dark"] .preview-dashboard,
body[data-theme="dark"] .preview-column,
body[data-theme="dark"] .builder-bottom,
body[data-theme="dark"] .dataset-preview-panel,
body[data-theme="dark"] .chart-preview-panel,
body[data-theme="dark"] .preview-kpi,
body[data-theme="dark"] .builder-grid > section {
    background: #27212a !important;
    color: #f5edf2 !important;
    border-color: #493744 !important;
    box-shadow: 0 8px 25px rgba(0,0,0,.18) !important;
}

/* BOX HEADINGS */

body[data-theme="dark"] .builder-settings h3,
body[data-theme="dark"] .preview-column h3,
body[data-theme="dark"] .preview-dashboard h2,
body[data-theme="dark"] .preview-dashboard h4,
body[data-theme="dark"] .builder-bottom h3,
body[data-theme="dark"] .panel-heading h3,
body[data-theme="dark"] .subsection-heading h3 {
    color: #f8edf4 !important;
}

/* PARAGRAPHS AND DESCRIPTIONS */

body[data-theme="dark"] .builder-settings p,
body[data-theme="dark"] .preview-dashboard p,
body[data-theme="dark"] .builder-bottom p,
body[data-theme="dark"] .dataset-copy small,
body[data-theme="dark"] .helper-note,
body[data-theme="dark"] .demo-disclaimer {
    color: #c1b2be !important;
}

/* FORM LABELS */

body[data-theme="dark"] .form-group label {
    color: #eadde6 !important;
}

/* INPUT, TEXTAREA AND SELECT */

body[data-theme="dark"] .form-group input,
body[data-theme="dark"] .form-group textarea,
body[data-theme="dark"] .form-group select,
body[data-theme="dark"] .dataset-filter-group select {
    background: #352b38 !important;
    color: #f8edf4 !important;
    border: 1px solid #594454 !important;
}

body[data-theme="dark"] .form-group input::placeholder,
body[data-theme="dark"] .form-group textarea::placeholder {
    color: #a99aa5 !important;
}

body[data-theme="dark"] .form-group select option {
    background: #352b38 !important;
    color: #f8edf4 !important;
}

/* DATASET LIST */

body[data-theme="dark"] .dataset-option {
    background: #302733 !important;
    border-color: #594454 !important;
    color: #f5edf2 !important;
}

body[data-theme="dark"] .dataset-option.selected {
    background: #49303f !important;
    border-color: #c65b8b !important;
}

body[data-theme="dark"] .dataset-copy strong {
    color: #f8edf4 !important;
}

body[data-theme="dark"] .dataset-copy small {
    color: #c1b2be !important;
}

body[data-theme="dark"] .delete-builder-dataset {
    background: #50303e !important;
    color: #ff9fc5 !important;
}

/* DATASET PREVIEW TABLE */

body[data-theme="dark"] .dataset-preview-table {
    background: #27212a !important;
    color: #f5edf2 !important;
}

body[data-theme="dark"] .dataset-preview-table th {
    background: #49303f !important;
    color: #ffb5d0 !important;
    border-color: #594454 !important;
}

body[data-theme="dark"] .dataset-preview-table td {
    background: #302733 !important;
    color: #e9dce5 !important;
    border-color: #493744 !important;
}

/* PREVIEW DATASET INFORMATION */

body[data-theme="dark"] .preview-dataset-line {
    background: #302733 !important;
    color: #e9dce5 !important;
    border-color: #493744 !important;
}

body[data-theme="dark"] .preview-kpi small,
body[data-theme="dark"] .preview-kpi em {
    color: #c1b2be !important;
}

body[data-theme="dark"] .preview-kpi strong {
    color: #ff9fc5 !important;
}

/* EMPTY DATASET MESSAGE */

body[data-theme="dark"] .empty-dataset-message {
    background: #302733 !important;
    color: #f5edf2 !important;
    border-color: #69465a !important;
}

body[data-theme="dark"] .empty-dataset-message small {
    color: #c1b2be !important;
}

/* DIVIDERS */

body[data-theme="dark"] .section-divider {
    border-color: #493744 !important;
}

/* BOTTOM BUTTON SECTION */

body[data-theme="dark"] .builder-bottom {
    background: #27212a !important;
    border-color: #493744 !important;
}

/* CHART */

body[data-theme="dark"] .chart-overline,
body[data-theme="dark"] .step-label {
    color: #f28bb7 !important;
}

body[data-theme="dark"] .live-indicator {
    color: #f28bb7 !important;
}

/* EMPTY CHART AREA */

body[data-theme="dark"] .chart-preview-panel {
    background: #27212a !important;
}

/* NOTICES */

body[data-theme="dark"] .notice-success {
    background: #203b2b !important;
    color: #a6e8b9 !important;
}

body[data-theme="dark"] .notice-error {
    background: #45272b !important;
    color: #ffb4b4 !important;
}

/* THEME TOGGLE */

body[data-theme="dark"] .theme-switch {
    color: #f5edf2 !important;
}

/* OUTLINE BUTTON */

body[data-theme="dark"] .btn-outline {
    background: #352b38 !important;
    color: #f5edf2 !important;
    border-color: #695064 !important;
}

/* MOBILE SIDEBAR */

@media (max-width: 768px) {
    body[data-theme="dark"] .analytics-sidebar {
        background: #211c23 !important;
    }
}


    </style>
</head>

<body class="vizzy-app">

<div class="vizzy-layout">

    <!-- STANDARD VIZZY SIDEBAR -->
    <aside class="analytics-sidebar" id="vizzySidebar" aria-label="Main navigation">
        <a class="analytics-brand" href="dashboard.php" aria-label="Vizzy home">
            <img src="vizzy-logo.jpeg" alt="VIZZY">
        </a>




    
<div class="topbar-right">

    <!-- NOTIFICATIONS -->
    <a href="notifications.php" class="topbar-icon" title="Notifications">♡</a>

    <!-- USER PROFILE -->
    <a href="profile.php" class="topbar-user">
        <div class="topbar-avatar"><?= e($currentUserInitial) ?></div>
        <span><?= e($currentUserName) ?></span>
        <span class="user-chevron">⌄</span>
    </a>

    <!-- DARK MODE TOGGLE -->
    <label class="theme-switch" for="themeToggle">

        <span class="theme-icon">☾</span>

        <input
            type="checkbox"
            id="themeToggle"
            aria-label="Toggle dark mode"
        >

        <span class="theme-slider"></span>

        <span id="themeText">Dark Mode</span>

    </label>

</div>


        <div class="analytics-nav-label">WORKSPACE</div>
        <a class="analytics-nav-link" href="dashboard.php"><span class="analytics-nav-icon">⌂</span>Home</a>
        <a class="analytics-nav-link" href="my_dashboards.php"><span class="analytics-nav-icon">▦</span>My Dashboard</a>
        <a class="analytics-nav-link" href="data_upload.php"><span class="analytics-nav-icon">⇧</span>Upload Dataset</a>
        <a class="analytics-nav-link" href="data_preparation.php"><span class="analytics-nav-icon">⚙</span>Data Preparation</a>
        <a class="analytics-nav-link active" href="create_dashboard.php"><span class="analytics-nav-icon">✎</span>Create Dashboard</a>
        <a class="analytics-nav-link" href="analytics.php"><span class="analytics-nav-icon">▥</span>Analytics</a>
        <a class="analytics-nav-link" href="sheetview.php"><span class="analytics-nav-icon">▦</span>Google Sheets</a>

        <div class="analytics-nav-label analytics-account-label">ACCOUNT</div>
        <a class="analytics-nav-link" href="profile.php"><span class="analytics-nav-icon">◎</span>My Profile</a>
        <a class="analytics-nav-link" href="notifications.php"><span class="analytics-nav-icon">♧</span>Notifications</a>
        <a class="analytics-nav-link" href="logout.php"><span class="analytics-nav-icon">↗</span>Logout</a>

        <div class="analytics-sidebar-help">
            <strong>Need a hand?</strong>
            <p>Build clear insights from your business data.</p>
            <a href="templates.php">Explore templates →</a>
        </div>
    </aside>

    <div class="sidebar-overlay" id="sidebarOverlay"></div>

    <!-- MAIN -->
    <div class="vizzy-main">

        <header class="vizzy-topbar">

            <div class="topbar-left">
                <button type="button" class="menu-toggle" id="menuToggle" aria-label="Open navigation">☰</button>

                <div>
                    <div class="topbar-breadcrumb">VIZZY <span>/</span> DASHBOARD BUILDER</div>
                    <h1 class="topbar-title">Dashboard Builder</h1>
                </div>
            </div>

            <div class="topbar-right">
                <a href="notifications.php" class="topbar-icon" title="Notifications">♡</a>

                <a href="profile.php" class="topbar-user">
                    <div class="topbar-avatar"><?= e($currentUserInitial) ?></div>
                    <span><?= e($currentUserName) ?></span>
                    <span class="user-chevron">⌄</span>
                </a>
            </div>

        </header>

        <main class="vizzy-content">

            <?php if ($datasetDeleteMessage): ?>
                <div class="notice-message notice-success"><?= e($datasetDeleteMessage) ?></div>
            <?php endif; ?>

            <?php if ($datasetDeleteError): ?>
                <div class="notice-message notice-error"><?= e($datasetDeleteError) ?></div>
            <?php endif; ?>

            <section class="page-intro">

                <div>
                    <span class="eyebrow">CREATE · CUSTOMISE · ANALYSE</span>
                    <h2>Create Your Dashboard</h2>
                    <p>Turn your business and sales data into clear, meaningful insights.</p>
                </div>

                <a href="my_dashboards.php" class="btn-outline">My Dashboards <span>↗</span></a>

            </section>

            <div class="builder-grid">

                <!-- LEFT: SETTINGS -->
                <section class="builder-settings">

                    <div class="panel-heading">
                        <div>
                            <span class="step-label">STEP 01</span>
                            <h3>Dashboard Details</h3>
                            <p>Give your dashboard a name and choose its data.</p>
                        </div>

                        <span class="heading-icon">✎</span>
                    </div>

                    <div class="form-group">
                        <label for="dashboardTitle">Dashboard Name <span>*</span></label>
                        <input type="text" id="dashboardTitle" value="My Sales Dashboard" maxlength="80" placeholder="e.g. Monthly Sales Overview">
                    </div>

                    <div class="form-group">
                        <label for="dashboardDescription">Description</label>
                        <textarea id="dashboardDescription" rows="3" maxlength="220">An overview of business sales performance and revenue.</textarea>
                    </div>

                    <div class="form-group">
                        <label for="dashboardCategory">Dashboard Category</label>
                        <select id="dashboardCategory">
                            <option value="Sales Analytics">Sales Analytics</option>
                            <option value="Revenue Analytics">Revenue Analytics</option>
                            <option value="Product Performance">Product Performance</option>
                            <option value="Profit & Loss">Profit &amp; Loss</option>
                            <option value="Business Performance">Business Performance</option>
                        </select>
                    </div>

                    <div class="section-divider"></div>

                    <div class="subsection-heading">
                        <span class="step-label">STEP 02</span>
                        <h3>Select Dataset</h3>
                        <p>Choose the business dataset for your dashboard.</p>
                    </div>

                    <div class="form-group dataset-filter-group">
                        <label for="datasetFormatFilter">Choose File Format</label>

                        <select id="datasetFormatFilter">
                            <option value="all">All Files (CSV &amp; Excel)</option>
                            <option value="csv">CSV Files (.csv)</option>
                            <option value="excel">Excel Files (.xlsx, .xls)</option>
                        </select>
                    </div>

                    <div class="dataset-list" id="datasetList">

                        <?php
                        $selectableDatasets = array_values(array_filter(
                            $availableDatasets,
                            fn($dataset) => dashboard_file_format($dataset) !== 'other'
                        ));
                        ?>

                        <?php if ($selectableDatasets): ?>

                            <?php foreach ($selectableDatasets as $index => $dataset): ?>

                                <?php
                                $format = dashboard_file_format($dataset);
                                $isFirst = ($index === 0);
                                ?>

                                <div class="dataset-option <?= $isFirst ? 'selected' : '' ?>" data-format="<?= e($format) ?>">

                                    <label class="dataset-select-area">

                                        <input
                                            type="radio"
                                            name="selectedDataset"
                                            value="<?= (int)$dataset['id'] ?>"
                                            <?= $isFirst ? 'checked' : '' ?>
                                        >

                                        <span class="dataset-symbol"><?= $format === 'csv' ? '▤' : '▦' ?></span>

                                        <span class="dataset-copy">
                                            <strong><?= e($dataset['display_name'] ?: 'Untitled Dataset') ?></strong>

                                            <small>
                                                <?= (int)($dataset['row_count'] ?? 0) ?> rows ·
                                                <?= strtoupper($format) ?>
                                            </small>
                                        </span>

                                        <span class="radio-mark"></span>

                                    </label>

                                    <form method="POST" action="create_dashboard.php" onsubmit="return confirm('Are you sure you want to delete this dataset?');">

                                        <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">

                                        <input type="hidden" name="delete_dataset_id" value="<?= (int)$dataset['id'] ?>">

                                        <button type="submit" class="delete-builder-dataset">Delete</button>

                                    </form>

                                </div>

                            <?php endforeach; ?>

                        <?php else: ?>

                            <div class="empty-dataset-message">
                                <strong>No uploaded dataset found yet.</strong>
                                <small>Upload a CSV or Excel file first.</small>
                                <a href="data_upload.php">Upload Dataset →</a>
                            </div>

                        <?php endif; ?>

                    </div>

                    <p class="helper-note">
                        <span>ⓘ</span>
                        Live chart preview currently reads CSV files. Excel files can be selected but need Excel-reading support before their data can be previewed.
                    </p>

                    <div class="empty-dataset-message" id="excelNotice" hidden>
                        <strong>Excel file selected.</strong>
                        <small>Choose a CSV file to generate live KPI cards and charts.</small>
                    </div>

                </section>

                <!-- RIGHT: PREVIEW -->
                <section class="preview-column">

                    <div class="preview-topline">
                        <div>
                            <span class="step-label">LIVE PREVIEW</span>
                            <h3>Dashboard Preview</h3>
                        </div>

                        <span class="live-indicator"><i></i> Live</span>
                    </div>

                    <div class="preview-dashboard" id="previewDashboard">

                        <div class="preview-heading">

                            <div>
                                <span class="preview-category" id="previewCategory">SALES ANALYTICS</span>

                                <h2 id="previewTitle">My Sales Dashboard</h2>

                                <p id="previewDescription">An overview of business sales performance and revenue.</p>
                            </div>

                            <span class="preview-menu">•••</span>

                        </div>

                        <div class="preview-dataset-line">
                            <span class="dataset-mini-icon">▤</span>
                            <span>Dataset:</span>
                            <strong id="previewDataset">No dataset selected</strong>
                        </div>

                        <div class="preview-kpis" id="previewKpis">

                            <article class="preview-kpi" data-kpi="totalSales">
                                <span class="kpi-icon">#</span>
                                <small>Total Orders</small>
                                <strong>—</strong>
                                <em>From selected dataset</em>
                            </article>

                            <article class="preview-kpi" data-kpi="totalRevenue">
                                <span class="kpi-icon">Σ</span>
                                <small>Total Value</small>
                                <strong>—</strong>
                                <em>Numeric column total</em>
                            </article>

                            <article class="preview-kpi" data-kpi="bestSelling">
                                <span class="kpi-icon">★</span>
                                <small>Top Category</small>
                                <strong>—</strong>
                                <em>Most frequent category</em>
                            </article>

                            <article class="preview-kpi" data-kpi="profitLoss">
                                <span class="kpi-icon">∅</span>
                                <small>Average Value</small>
                                <strong>—</strong>
                                <em>Numeric column average</em>
                            </article>

                        </div>

                        <div class="dataset-preview-panel">

                            <div style="display:flex;justify-content:space-between;align-items:center;gap:10px;margin-bottom:15px;">

                                <div>
                                    <span class="chart-overline">DATA OVERVIEW</span>
                                    <h4 style="margin:5px 0;color:#705565;">Dataset Preview</h4>
                                </div>

                                <span id="datasetPreviewCount" style="font-size:12px;color:#8a7881;">0 rows</span>

                            </div>

                            <div class="dataset-preview-table-wrap">
                                <table class="dataset-preview-table">
                                    <thead id="datasetPreviewHead"></thead>
                                    <tbody id="datasetPreviewBody"></tbody>
                                </table>
                            </div>

                            <p id="datasetPreviewMessage" style="margin:12px 0 0;color:#8a7881;font-size:12px;">
                                Select a dataset to view its data.
                            </p>

                        </div>

                        <div class="chart-preview-panel" id="mainChartPanel">

                            <div class="chart-heading">
                                <div>
                                    <span class="chart-overline">DATA VISUALISATION</span>
                                    <h4 id="selectedChartLabel">Dataset Overview</h4>
                                </div>
                            </div>

                            <div id="chartPreview" style="min-height:255px;"></div>

                        </div>

                    </div>

                </section>

            </div>

            <!-- FINAL ACTIONS -->
            <section class="builder-bottom">

                <div class="bottom-copy">
                    <span class="step-label">FINALISE</span>
                    <h3>Ready to build your dashboard?</h3>
                    <p>Review your selections and continue when you're happy with the preview.</p>
                </div>

                <div class="bottom-actions">
                    <a href="dashboard.php" class="btn-outline">Back to Overview</a>

                    <button type="button" class="btn-primary" id="continueBuilder">
                        Generate Dashboard <span>→</span>
                    </button>
                </div>

            </section>

            <p class="demo-disclaimer">
                Live preview uses the CSV data selected from your uploaded datasets.
            </p>

        </main>

    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
    'use strict';

    const datasets = <?= json_encode(
        $datasetPreviewData,
        JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT
    ) ?>;

    const csrfToken = <?= json_encode(csrf_token(), JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT) ?>;

    const titleInput = document.getElementById('dashboardTitle');
    const descriptionInput = document.getElementById('dashboardDescription');
    const categoryInput = document.getElementById('dashboardCategory');

    const previewTitle = document.getElementById('previewTitle');
    const previewDescription = document.getElementById('previewDescription');
    const previewCategory = document.getElementById('previewCategory');
    const previewDataset = document.getElementById('previewDataset');

    const chartElement = document.getElementById('chartPreview');

    const tableHead = document.getElementById('datasetPreviewHead');
    const tableBody = document.getElementById('datasetPreviewBody');
    const tableCount = document.getElementById('datasetPreviewCount');
    const tableMessage = document.getElementById('datasetPreviewMessage');

    const formatFilter = document.getElementById('datasetFormatFilter');
    const excelNotice = document.getElementById('excelNotice');
    const continueButton = document.getElementById('continueBuilder');

    let chart = null;
    let currentChartType = 'bar';

    let currentChartData = {
        labels: [],
        values: [],
        numericColumn: '',
        categoryColumn: ''
    };

    function selectedDatasetId() {
        return document.querySelector('input[name="selectedDataset"]:checked')?.value || '';
    }

    function getSelectedDataset() {
        const id = selectedDatasetId();
        return id ? (datasets[id] || null) : null;
    }

    function parseNumeric(value) {
        if (value === null || value === undefined || String(value).trim() === '') {
            return null;
        }

        const cleaned = String(value)
            .replace(/[RM$%\s]/g, '')
            .replace(/,/g, '');

        const number = Number(cleaned);

        return Number.isFinite(number) ? number : null;
    }

    function formatNumber(value) {
        return Number(value || 0).toLocaleString('en-MY', {
            maximumFractionDigits: 2
        });
    }

    function updateKpi(key, label, value, note) {
        const card = document.querySelector('[data-kpi="' + key + '"]');

        if (!card) return;

        card.querySelector('small').textContent = label;
        card.querySelector('strong').textContent = value;
        card.querySelector('em').textContent = note;
    }

    function resetAnalysis(message) {
        currentChartData = {
            labels: [],
            values: [],
            numericColumn: '',
            categoryColumn: ''
        };

        window.vizzyAnalysis = {
            totalOrders: 0,
            totalSales: 0,
            averageSales: 0,
            topCategory: '—',
            topCategoryCount: 0,
            numericColumn: '',
            categoryColumn: '',
            chartLabels: [],
            chartValues: []
        };

        updateKpi('totalSales', 'Total Orders', '0', message);
        updateKpi('totalRevenue', 'Total Value', '—', 'No numeric data found');
        updateKpi('bestSelling', 'Top Category', '—', 'No category data found');
        updateKpi('profitLoss', 'Average Value', '—', 'No numeric data found');
    }

    function analyseDataset() {
        const dataset = getSelectedDataset();

        if (!dataset || !dataset.fileAvailable || !dataset.rows || !dataset.rows.length) {
            resetAnalysis('No readable CSV records');
            renderChart(currentChartType);
            return;
        }

        const headers = dataset.headers || [];
        const rows = dataset.rows || [];

        const numericColumns = headers.filter(header => {
            const values = rows
                .map(row => parseNumeric(row[header]))
                .filter(value => value !== null);

            return values.length >= Math.min(1, rows.length);
        });

        const salesKeywords = [
            'total sales',
            'sales',
            'revenue',
            'amount',
            'total amount',
            'grand total',
            'total revenue',
            'net sales'
        ];

        const numericColumn = numericColumns.find(header => {
            const name = header.toLowerCase();

            return salesKeywords.some(keyword => name.includes(keyword));
        }) || numericColumns[0] || '';

        const numericValues = numericColumn
            ? rows.map(row => parseNumeric(row[numericColumn])).filter(value => value !== null)
            : [];

        const total = numericValues.reduce((sum, value) => sum + value, 0);

        const average = numericValues.length ? total / numericValues.length : 0;

        const categoryKeywords = [
            'product',
            'category',
            'region',
            'country',
            'customer',
            'department',
            'brand',
            'item',
            'city'
        ];

        const categoryColumns = headers.filter(header => {
            const name = header.toLowerCase();

            return !numericColumns.includes(header) &&
                !name.includes('date') &&
                !name.includes('time') &&
                name !== 'id' &&
                !name.endsWith(' id');
        });

        const categoryColumn = categoryColumns.find(header =>
            categoryKeywords.some(keyword => header.toLowerCase().includes(keyword))
        ) || categoryColumns[0] || '';

        const categoryCounts = {};

        rows.forEach(row => {
            const value = categoryColumn
                ? String(row[categoryColumn] || '').trim()
                : '';

            if (value) {
                categoryCounts[value] = (categoryCounts[value] || 0) + 1;
            }
        });

        const topCategory = Object.entries(categoryCounts)
            .sort((a, b) => b[1] - a[1])[0];

        const orderColumn = headers.find(header => {
            const name = header.toLowerCase();

            return name.includes('order id') ||
                name === 'order' ||
                name.includes('transaction id');
        });

        const uniqueOrders = orderColumn
            ? new Set(rows.map(row => String(row[orderColumn] || '').trim()).filter(Boolean)).size
            : rows.length;

        const grouped = {};

        if (categoryColumn) {
            rows.forEach(row => {
                const label = String(row[categoryColumn] || 'Unspecified').trim() || 'Unspecified';

                const value = numericColumn
                    ? parseNumeric(row[numericColumn])
                    : 1;

                if (value !== null) {
                    grouped[label] = (grouped[label] || 0) + value;
                }
            });
        }

        const entries = Object.entries(grouped)
            .sort((a, b) => b[1] - a[1])
            .slice(0, 12);

        currentChartData = {
            labels: entries.map(entry => entry[0]),
            values: entries.map(entry => entry[1]),
            numericColumn: numericColumn,
            categoryColumn: categoryColumn
        };

        window.vizzyAnalysis = {
            totalOrders: uniqueOrders,
            totalSales: total,
            averageSales: average,
            topCategory: topCategory ? topCategory[0] : '—',
            topCategoryCount: topCategory ? topCategory[1] : 0,
            numericColumn: numericColumn,
            categoryColumn: categoryColumn,
            chartLabels: currentChartData.labels,
            chartValues: currentChartData.values
        };

        updateKpi(
            'totalSales',
            'Total Orders',
            formatNumber(uniqueOrders),
            'Orders identified in dataset'
        );

        updateKpi(
            'totalRevenue',
            numericColumn ? 'Total ' + numericColumn : 'Total Value',
            numericColumn ? formatNumber(total) : '—',
            numericColumn ? 'Calculated from ' + numericColumn : 'No numeric column found'
        );

        updateKpi(
            'bestSelling',
            categoryColumn ? 'Top ' + categoryColumn : 'Top Category',
            topCategory ? topCategory[0] : '—',
            topCategory ? formatNumber(topCategory[1]) + ' records' : 'No category values'
        );

        updateKpi(
            'profitLoss',
            numericColumn ? 'Average ' + numericColumn : 'Average Value',
            numericColumn ? formatNumber(average) : '—',
            numericColumn ? 'Average per record' : 'No numeric column found'
        );

        renderChart(currentChartType);
    }

    function renderDatasetTable() {
        const dataset = getSelectedDataset();

        tableHead.innerHTML = '';
        tableBody.innerHTML = '';

        if (!dataset) {
            tableCount.textContent = '0 rows';
            tableMessage.textContent = 'Please select a dataset first.';
            return;
        }

        if (!dataset.fileAvailable || !dataset.headers || !dataset.rows) {
            tableCount.textContent = '0 rows';
            tableMessage.textContent = 'Preview is unavailable. Select a readable CSV dataset.';
            return;
        }

        if (!dataset.rows.length) {
            tableCount.textContent = '0 rows';
            tableMessage.textContent = 'This dataset contains no records.';
            return;
        }

        const headerRow = document.createElement('tr');

        dataset.headers.forEach(header => {
            const th = document.createElement('th');
            th.textContent = header;
            headerRow.appendChild(th);
        });

        tableHead.appendChild(headerRow);

        const rowsToShow = dataset.rows.slice(0, 10);

        rowsToShow.forEach(row => {
            const tr = document.createElement('tr');

            dataset.headers.forEach(header => {
                const td = document.createElement('td');
                const value = row[header];

                td.textContent = value === null || value === undefined || value === ''
                    ? '—'
                    : value;

                tr.appendChild(td);
            });

            tableBody.appendChild(tr);
        });

        tableCount.textContent = dataset.rows.length + ' rows';

        tableMessage.textContent =
            'Showing ' + rowsToShow.length + ' of ' + dataset.rows.length + ' records.';
    }

    function updateDatasetPreview() {
        const selected = document.querySelector('input[name="selectedDataset"]:checked');

        const option = selected
            ? selected.closest('.dataset-option')
            : null;

        const label = option
            ? option.querySelector('.dataset-copy strong')?.textContent || 'Selected dataset'
            : 'No dataset selected';

        const format = option ? option.dataset.format : '';

        previewDataset.textContent = label + (format ? ' (' + format.toUpperCase() + ')' : '');

        document.querySelectorAll('.dataset-option').forEach(item => {
            const radio = item.querySelector('input[name="selectedDataset"]');

            item.classList.toggle('selected', Boolean(radio && radio.checked));
        });

        excelNotice.hidden = format !== 'excel';

        analyseDataset();
        renderDatasetTable();
    }

    function buildPalette(baseColour, count) {
        const hex = String(baseColour || '#9f2457').replace('#', '');

        const fullHex = hex.length === 3
            ? hex.split('').map(char => char + char).join('')
            : hex;

        const red = parseInt(fullHex.substring(0, 2), 16) || 0;
        const green = parseInt(fullHex.substring(2, 4), 16) || 0;
        const blue = parseInt(fullHex.substring(4, 6), 16) || 0;

        const palette = [];

        for (let i = 0; i < Math.max(1, count); i++) {
            const lighten = count <= 1 ? 0 : (i / count) * 0.68;

            const r = Math.round(red + (255 - red) * lighten);
            const g = Math.round(green + (255 - green) * lighten);
            const b = Math.round(blue + (255 - blue) * lighten);

            palette.push('#' + [r, g, b]
                .map(value => value.toString(16).padStart(2, '0'))
                .join(''));
        }

        return palette;
    }

    function renderChart(type) {
        currentChartType = type;

        if (!chartElement || typeof ApexCharts === 'undefined') {
            return;
        }

        const colour = '#9f2457';

        const labels = currentChartData.labels;
        const values = currentChartData.values;

        const options = {
            chart: {
                type: type,
                height: 255,
                toolbar: { show: false },
                fontFamily: 'DM Sans, sans-serif',
                animations: { enabled: true }
            },

            colors: [colour],

            dataLabels: { enabled: false },

            grid: {
                borderColor: '#f1e5eb',
                strokeDashArray: 4
            },

            noData: {
                text: 'Select a readable CSV dataset to view your chart.'
            },

            series: [{
                name: currentChartData.numericColumn || 'Records',
                data: values
            }],

            xaxis: {
                categories: labels,

                labels: {
                    style: {
                        colors: '#8a7881',
                        fontFamily: 'DM Sans'
                    }
                },

                axisBorder: { show: false },
                axisTicks: { show: false }
            },

            yaxis: {
                labels: {
                    formatter: value => formatNumber(value),
                    style: { colors: '#8a7881' }
                }
            },

            stroke: {
                curve: 'smooth',
                width: type === 'line' ? 3 : 2
            },

            fill: type === 'area'
                ? {
                    type: 'gradient',
                    gradient: {
                        opacityFrom: 0.35,
                        opacityTo: 0.04
                    }
                }
                : { type: 'solid', opacity: 1 },

            plotOptions: {
                bar: {
                    borderRadius: 6,
                    columnWidth: '42%'
                }
            }
        };

        if (type === 'pie' || type === 'donut') {
            options.chart.type = type;
            options.series = values;
            options.labels = labels;
            options.colors = buildPalette(colour, labels.length);
            options.legend = { position: 'bottom' };
            options.dataLabels = { enabled: true };
            options.xaxis = undefined;
            options.yaxis = undefined;

            if (type === 'donut') {
                options.plotOptions = {
                    pie: {
                        donut: { size: '58%' }
                    }
                };
            }
        }

        if (chart) {
            chart.destroy();
        }

        chart = new ApexCharts(chartElement, options);

        chart.render();
    }

    // Dashboard title and description preview.

    titleInput.addEventListener('input', function () {
        previewTitle.textContent = this.value.trim() || 'Untitled Dashboard';
    });

    descriptionInput.addEventListener('input', function () {
        previewDescription.textContent = this.value.trim() || 'No description added yet.';
    });

    categoryInput.addEventListener('change', function () {
        previewCategory.textContent = this.value.toUpperCase();
    });

    // Dataset selection.

    document.querySelectorAll('input[name="selectedDataset"]').forEach(radio => {
        radio.addEventListener('change', updateDatasetPreview);
    });

    document.querySelectorAll('.dataset-option').forEach(option => {
        option.addEventListener('click', function (event) {
            if (event.target.closest('button, form, a')) return;

            const radio = this.querySelector('input[name="selectedDataset"]');

            if (radio && !this.hidden && !radio.checked) {
                radio.checked = true;

                radio.dispatchEvent(new Event('change', {
                    bubbles: true
                }));
            }
        });
    });

    // Dataset format filter.

    formatFilter.addEventListener('change', function () {
        const wanted = this.value;
        let firstVisible = null;

        document.querySelectorAll('.dataset-option').forEach(option => {
            const matches = wanted === 'all' || option.dataset.format === wanted;

            option.hidden = !matches;

            const radio = option.querySelector('input[name="selectedDataset"]');

            if (matches && !firstVisible) {
                firstVisible = radio;
            }
        });

        const selected = document.querySelector('input[name="selectedDataset"]:checked');

        if (selected && selected.closest('.dataset-option')?.hidden) {
            document.querySelectorAll('input[name="selectedDataset"]').forEach(radio => {
                radio.checked = false;
            });

            if (firstVisible) {
                firstVisible.checked = true;
            }

            updateDatasetPreview();
        }
    });

    // Generate and save dashboard.

    continueButton.addEventListener('click', async function () {
        const title = titleInput.value.trim();
        const description = descriptionInput.value.trim();
        const datasetId = selectedDatasetId();

        if (!title) {
            alert('Please enter a dashboard name.');
            titleInput.focus();
            return;
        }

        if (!datasetId) {
            alert('Please upload and select a dataset first.');
            return;
        }

        const selectedDataset = getSelectedDataset();

        if (!selectedDataset || selectedDataset.fileType !== 'csv' || !selectedDataset.fileAvailable) {
            alert('Please select a readable CSV dataset. Excel preview is not supported yet.');
            return;
        }

        analyseDataset();

        const dashboardData = {
            title: title,
            description: description,
            dataset_id: Number(datasetId),
            category: categoryInput.value,

            config: {
                automatic_analysis: window.vizzyAnalysis || {},

                selected_kpis: [
                    'totalSales',
                    'totalRevenue',
                    'bestSelling',
                    'profitLoss'
                ],

                main_chart: {
                    type: currentChartType,
                    labels: currentChartData.labels,
                    values: currentChartData.values,
                    category_column: currentChartData.categoryColumn,
                    numeric_column: currentChartData.numericColumn
                }
            },

            csrf_token: csrfToken
        };

        const originalText = continueButton.innerHTML;

        continueButton.disabled = true;
        continueButton.textContent = 'Saving Dashboard...';

        try {
            const response = await fetch('save_dashboard.php', {
                method: 'POST',

                headers: {
                    'Content-Type': 'application/json',
                    'X-Requested-With': 'XMLHttpRequest'
                },

                body: JSON.stringify(dashboardData)
            });

            const result = await response.json();

            if (!response.ok || !result.success) {
                throw new Error(result.message || 'Unable to save dashboard.');
            }

            alert('Dashboard saved successfully!');

            window.location.href = 'my_dashboards.php';

        } catch (error) {
            alert('Error: ' + error.message);

            continueButton.disabled = false;
            continueButton.innerHTML = originalText;
        }
    });

    // Mobile sidebar.

    const sidebar = document.getElementById('vizzySidebar');
    const overlay = document.getElementById('sidebarOverlay');
    const menuToggle = document.getElementById('menuToggle');

    function closeSidebar() {
        sidebar.classList.remove('open');
        overlay.classList.remove('show');

        menuToggle.setAttribute('aria-expanded', 'false');
    }

    menuToggle.addEventListener('click', function () {
        sidebar.classList.add('open');
        overlay.classList.add('show');

        menuToggle.setAttribute('aria-expanded', 'true');
    });

    overlay.addEventListener('click', closeSidebar);

    document.addEventListener('keydown', function (event) {
        if (event.key === 'Escape') {
            closeSidebar();
        }
    });

    // Initial page setup.

    updateDatasetPreview();
    renderChart('bar');

});
</script>


<script>
document.addEventListener("DOMContentLoaded", function () {

    const themeToggle = document.getElementById("themeToggle");
    const themeText = document.getElementById("themeText");

    function applyTheme(theme) {
    document.documentElement.setAttribute("data-theme", theme);
    document.body.setAttribute("data-theme", theme);

    themeToggle.checked = theme === "dark";

    themeText.textContent =
        theme === "dark" ? "Light Mode" : "Dark Mode";

    localStorage.setItem("vizzy-theme", theme);
}

    // Load the theme saved by the user
    const savedTheme = localStorage.getItem("vizzy-theme") || "light";

    function applyTheme(theme) {

        document.body.setAttribute("data-theme", theme);

        if (themeToggle) {
            themeToggle.checked = (theme === "dark");
        }

        if (themeText) {
            themeText.textContent =
                theme === "dark" ? "Light Mode" : "Dark Mode";
        }

        localStorage.setItem("vizzy-theme", theme);
    }

    // Apply saved theme
    applyTheme(savedTheme);

    // Toggle dark and light mode
    if (themeToggle) {

        themeToggle.addEventListener("change", function () {

            applyTheme(this.checked ? "dark" : "light");

        });

    }

});
</script>


</body>
</html>
