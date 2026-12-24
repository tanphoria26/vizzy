<?php
require_once 'config.php';
$user=require_login($pdo);$uid=(int)$user['id'];$pageTitle='Dashboard Builder';
$id=filter_input(INPUT_GET,'id',FILTER_VALIDATE_INT);
if(!$id){set_flash('error','Please choose a dashboard first.');redirect('my_dashboards.php');}
$stmt=$pdo->prepare('SELECT id,title,description,template_name,created_at,updated_at FROM dashboards WHERE id=? AND user_id=?');
$stmt->execute([$id,$uid]);$dashboard=$stmt->fetch();
if(!$dashboard){http_response_code(404);exit('Dashboard not found.');}
if($_SERVER['REQUEST_METHOD']==='POST'){
 verify_csrf();$title=trim($_POST['title']??'');
 if($title===''||mb_strlen($title)>150){set_flash('error','Enter a dashboard title with up to 150 characters.');}
 else{$q=$pdo->prepare('UPDATE dashboards SET title=? WHERE id=? AND user_id=?');$q->execute([$title,$id,$uid]);set_flash('success','Dashboard details saved.');}
 redirect('dashboard_builder.php?id='.$id);
}
require 'partials_header.php';
?>
<div class="page-heading"><div><p class="eyebrow">DASHBOARD WORKSPACE</p><h1><?= e($dashboard['title']) ?></h1><p class="muted">Created from <?= e($dashboard['template_name']?:'a custom dashboard') ?>.</p></div><a class="btn btn-light" href="my_dashboards.php">← Back to My Dashboards</a></div>
<?php show_flash(); ?>
<section class="content-card">
<p class="eyebrow">DASHBOARD DETAILS</p><h2>Dashboard setup</h2>
<p class="muted" style="font-size:13px;margin:8px 0 18px">This page is the hand-off point to your group's Dashboard Builder module. The selected dashboard is already saved in the VIZZY database and linked to your account.</p>
<form method="post" class="form-stack"><input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>"><label for="title">Dashboard name</label><input class="form-control" id="title" name="title" maxlength="150" value="<?= e($dashboard['title']) ?>" required><button class="btn" type="submit" style="width:auto">Save dashboard details</button></form>
<div class="kpi-grid" style="grid-template-columns:repeat(2,minmax(0,1fr));margin-top:25px">
<div class="kpi-card"><div class="kpi-top">Template</div><div style="font:700 16px Manrope;margin-top:10px"><?= e($dashboard['template_name']?:'Custom') ?></div></div>
<div class="kpi-card"><div class="kpi-top">Last updated</div><div style="font:700 16px Manrope;margin-top:10px"><?= e(date('d M Y, g:i A',strtotime($dashboard['updated_at']))) ?></div></div>
</div>
<div class="empty-state" style="margin-top:18px"><div style="font-size:28px;margin-bottom:8px">▥</div><strong>Dashboard Builder integration point</strong><p style="margin:8px auto;max-width:560px">Connect the chart editor, dataset selector and visualisation tools from the Dashboard Builder module here. This management module already passes the dashboard ID through the URL.</p><span class="hint">Dashboard ID: #<?= (int)$dashboard['id'] ?></span></div>
</section>
<?php require 'partials_footer.php'; ?>
