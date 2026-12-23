<?php
require_once 'config.php';
$user=require_login($pdo);
if($_SERVER['REQUEST_METHOD']!=='POST'){redirect('my_dashboards.php');}
verify_csrf();
$action=$_POST['action']??'';
$id=filter_input(INPUT_POST,'id',FILTER_VALIDATE_INT);
function ownedDashboard(PDO $pdo,int $id,int $uid): ?array {$s=$pdo->prepare('SELECT * FROM dashboards WHERE id=? AND user_id=?');$s->execute([$id,$uid]);return $s->fetch()?:null;}
try {
 if($action==='use_template'){
   $key=(string)($_POST['template_key']??'sales_overview');
   $allowed=['sales_overview','product_performance','revenue_finance','executive_summary','customer_insights','operations_report'];
   if(!in_array($key,$allowed,true)) throw new RuntimeException('Invalid template selected.');
   $title=trim((string)($_POST['title']??'New dashboard')); if($title==='')$title='New dashboard';
   $s=$pdo->prepare('INSERT INTO dashboards(user_id,title,description,template_key) VALUES(?,?,?,?)');
   $s->execute([$user['id'],$title,'Created from '.$title.' template',$key]);
   $dashboardId=(int)$pdo->lastInsertId();
   $latest=$pdo->prepare('SELECT id FROM datasets WHERE user_id=? ORDER BY created_at DESC LIMIT 1');$latest->execute([$user['id']]);$datasetId=$latest->fetchColumn();
   if($datasetId){$link=$pdo->prepare('UPDATE datasets SET dashboard_id=? WHERE id=? AND user_id=?');$link->execute([$dashboardId,$datasetId,$user['id']]);}
   set_flash('success',$datasetId?'Template created and latest dataset connected.':'Template added. Import a dataset to populate its charts.');
   redirect('my_dashboards.php');
 }
 if(!$id || !ownedDashboard($pdo,$id,(int)$user['id'])) throw new RuntimeException('Dashboard not found or you do not have permission.');
 if($action==='favorite'){
   $s=$pdo->prepare('UPDATE dashboards SET is_favorite=IF(is_favorite=1,0,1) WHERE id=? AND user_id=?');$s->execute([$id,$user['id']]);
 } elseif($action==='rename'){
   $title=trim((string)($_POST['title']??'')); if($title===''||mb_strlen($title)>150)throw new RuntimeException('Enter a dashboard name up to 150 characters.');
   $s=$pdo->prepare('UPDATE dashboards SET title=? WHERE id=? AND user_id=?');$s->execute([$title,$id,$user['id']]);set_flash('success','Dashboard renamed successfully.');
 } elseif($action==='duplicate'){
   $d=ownedDashboard($pdo,$id,(int)$user['id']);
   $s=$pdo->prepare('INSERT INTO dashboards(user_id,title,description,template_key) VALUES(?,?,?,?)');
   $s->execute([$user['id'],$d['title'].' (Copy)',$d['description'],$d['template_key']]);set_flash('success','Dashboard duplicated successfully.');
 } elseif($action==='delete'){
   $s=$pdo->prepare('UPDATE dashboards SET deleted_at=NOW() WHERE id=? AND user_id=?');$s->execute([$id,$user['id']]);set_flash('success','Dashboard moved to Recycle Bin.');
 } else {throw new RuntimeException('Unknown action.');}
} catch(Throwable $e){set_flash('error',$e instanceof RuntimeException?$e->getMessage():'Unable to complete that action.');}
redirect('my_dashboards.php');
