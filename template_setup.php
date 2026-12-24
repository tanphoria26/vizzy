<?php
require_once 'config.php';
$user = require_login($pdo);
$templates = [
 'sales_overview'=>['Sales Overview','Sales','Analyse revenue, order volume and sales trends.'],
 'product_performance'=>['Product Performance','Sales','Compare products, quantities and category performance.'],
 'revenue_finance'=>['Revenue & Profit','Finance','Review income, expenses and profit patterns.'],
 'executive_summary'=>['Executive Summary','Business','A clear overview of the most important business indicators.'],
 'customer_insights'=>['Customer Insights','Business','Explore customer groups and purchasing behaviour.'],
 'operations_report'=>['Operations Report','Operations','Track operational activity and performance.']
];
$key = $_GET['template'] ?? $_POST['template_key'] ?? 'sales_overview';
if (!isset($templates[$key])) { http_response_code(404); exit('Template not found.'); }
[$title,$category,$description] = $templates[$key];
$errors=[];
if ($_SERVER['REQUEST_METHOD']==='POST') {
 verify_csrf();
 $dashboardTitle=trim($_POST['dashboard_title'] ?? $title);
 if ($dashboardTitle==='' || mb_strlen($dashboardTitle)>150) $errors[]='Please enter a dashboard title (maximum 150 characters).';
 if (empty($_FILES['dataset_file']) || $_FILES['dataset_file']['error']!==UPLOAD_ERR_OK) $errors[]='Please choose an Excel (.xlsx) or CSV file.';
 if (!$errors) {
  $f=$_FILES['dataset_file']; $ext=strtolower(pathinfo($f['name'],PATHINFO_EXTENSION));
  if (!in_array($ext,['xlsx','csv'],true)) $errors[]='Supported formats are .xlsx and .csv. Please save older .xls files as .xlsx first.';
  elseif ($f['size']>15*1024*1024) $errors[]='The file must be 15 MB or smaller.';
  else {
   try {
    $rows=[];
    if ($ext==='csv') {
     $h=fopen($f['tmp_name'],'r'); if(!$h) throw new RuntimeException('The uploaded file could not be read.');
     $headers=fgetcsv($h); if(!$headers) throw new RuntimeException('The CSV file is empty.');
     $headers=array_map(fn($v)=>trim((string)$v),$headers);
     while(($line=fgetcsv($h))!==false){ if(!array_filter($line,fn($v)=>trim((string)$v)!==''))continue; $r=[]; foreach($headers as $i=>$head){$head=$head!==''?$head:'Column '.($i+1);$r[$head]=trim((string)($line[$i]??''));} $rows[]=$r; }
     fclose($h);
    } else {
     if (!file_exists(__DIR__.'/vendor/autoload.php')) throw new RuntimeException('Excel reader is not installed yet. Open Command Prompt in the VIZZY folder and run: composer install. Then upload the .xlsx file again.');
     require_once __DIR__.'/vendor/autoload.php';
     $reader=\PhpOffice\PhpSpreadsheet\IOFactory::createReaderForFile($f['tmp_name']);
     $reader->setReadDataOnly(true); $spreadsheet=$reader->load($f['tmp_name']);
     $sheet=$spreadsheet->getActiveSheet(); $matrix=$sheet->toArray(null,true,true,false);
     if (!$matrix || count($matrix)<2) throw new RuntimeException('The Excel sheet needs a header row and at least one data row.');
     $headers=array_map(fn($v)=>trim((string)$v),array_shift($matrix));
     foreach($matrix as $line){ if(!array_filter($line,fn($v)=>trim((string)$v)!==''))continue; $r=[]; foreach($headers as $i=>$head){$head=$head!==''?$head:'Column '.($i+1);$v=$line[$i]??'';$r[$head]=is_scalar($v)?trim((string)$v):'';} $rows[]=$r; }
     $spreadsheet->disconnectWorksheets(); unset($spreadsheet);
    }
    if (!$rows) throw new RuntimeException('No data rows were found. Make sure the first row contains column headings and the sheet has data below it.');
    if (count($rows)>20000) throw new RuntimeException('This version supports up to 20,000 data rows per upload.');
    $pdo->beginTransaction();
    $ins=$pdo->prepare('INSERT INTO dashboards(user_id,title,description,template_key) VALUES(?,?,?,?)');
    $ins->execute([$user['id'],$dashboardTitle,$description,$key]); $dashboardId=(int)$pdo->lastInsertId();
    $dataType= $key==='product_performance'?'product_sales':($key==='revenue_finance'?'monthly_revenue':'sales_records');
    $save=$pdo->prepare('INSERT INTO datasets(user_id,dashboard_id,file_name,data_type,row_count,source_type,content_json) VALUES(?,?,?,?,?,?,?)');
    $save->execute([$user['id'],$dashboardId,basename($f['name']),$dataType,count($rows),$ext==='csv'?'csv':'excel',json_encode($rows,JSON_UNESCAPED_UNICODE|JSON_INVALID_UTF8_SUBSTITUTE|JSON_THROW_ON_ERROR)]);
    $pdo->commit();
    set_flash('success','Your '.$title.' dashboard has been generated from '.count($rows).' data rows.');
    redirect('dashboard_view.php?id='.$dashboardId);
   } catch(Throwable $e) { if($pdo->inTransaction())$pdo->rollBack(); $errors[]=$e instanceof RuntimeException?$e->getMessage():'Could not process this file. Check that it is a valid Excel or CSV file.'; }
  }
 }
}
$pageTitle='Create '.$title; require 'partials_header.php';
?>
<link rel="stylesheet" href="assets/dashboard.css">
<div class="vizzy-shell"><aside class="side-nav"><a class="side-brand" href="dashboard.php">VIZZY<span>.</span></a><div class="side-label">WORKSPACE</div><a class="side-link" href="dashboard.php">⌂ Home</a><a class="side-link" href="my_dashboards.php">▦ My Dashboards</a><a class="side-link active" href="templates.php">▧ Templates</a><a class="side-link" href="upload_dataset.php">⇧ Upload Dataset</a><div class="side-label">ACCOUNT</div><a class="side-link" href="profile.php">◎ My Profile</a><a class="side-link" href="notifications.php">♧ Notifications</a><a class="side-link" href="logout.php">↗ Logout</a></aside>
<main class="dash-main"><div class="dash-topline"><div><span class="crumb">TEMPLATES / SET UP</span><h1>Generate <?=e($title)?></h1><p class="subheading">Upload your spreadsheet and VIZZY will build the dashboard using your data.</p></div><a class="btn-outline" href="templates.php">← All templates</a></div>
<div class="setup-layout"><section class="upload-panel"><span class="eyebrow"><?=e($category)?> TEMPLATE</span><h2>Make this dashboard yours.</h2><p><?=e($description)?> Select an Excel workbook or CSV file. The first row must contain your column names.</p>
<?php foreach($errors as $err):?><div class="alert error"><?=e($err)?></div><?php endforeach;?>
<form method="post" enctype="multipart/form-data" class="upload-form"><input type="hidden" name="csrf_token" value="<?=e(csrf_token())?>"><input type="hidden" name="template_key" value="<?=e($key)?>"><label for="dashboard_title">Dashboard name</label><input id="dashboard_title" name="dashboard_title" value="<?=e($_POST['dashboard_title']??$title)?>" maxlength="150" required><label for="dataset_file">Choose your data file</label><input id="dataset_file" name="dataset_file" type="file" accept=".xlsx,.csv,application/vnd.openxmlformats-officedocument.spreadsheetml.sheet,text/csv" required><small>Excel .xlsx or CSV · Up to 15 MB · Maximum 20,000 data rows</small><button class="btn-primary" type="submit">Generate dashboard →</button></form></section>
<aside class="setup-help"><div class="setup-file-icon">XLSX</div><h3>Prepare your spreadsheet</h3><ol><li>Put column names in the first row.</li><li>Put each record on a separate row.</li><li>Include at least one numeric column for charts and totals.</li><li>Save your workbook as .xlsx before uploading.</li></ol><p>Your uploaded file is saved privately to your VIZZY account. Charts and summary cards are generated from the imported rows.</p></aside></div></main></div>
<?php require 'partials_footer.php'; ?>
