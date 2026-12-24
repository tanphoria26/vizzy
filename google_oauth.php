<?php
require_once 'config.php';require_once 'google_config.php';$user=require_login($pdo);
if(isset($_GET['action'])&&$_GET['action']==='disconnect'){$s=$pdo->prepare('DELETE FROM google_tokens WHERE user_id=?');$s->execute([$user['id']]);set_flash('success','Google account disconnected.');redirect('google_sheets.php');}
if(GOOGLE_CLIENT_ID===''||GOOGLE_CLIENT_SECRET===''){set_flash('error','Add your Google OAuth Client ID and Client Secret in google_config.php first.');redirect('google_sheets.php');}
if(isset($_GET['code'])){
 if(!hash_equals($_SESSION['google_oauth_state']??'',(string)($_GET['state']??'')))exit('Invalid OAuth state.');
 $post=http_build_query(['code'=>$_GET['code'],'client_id'=>GOOGLE_CLIENT_ID,'client_secret'=>GOOGLE_CLIENT_SECRET,'redirect_uri'=>GOOGLE_REDIRECT_URI,'grant_type'=>'authorization_code']);
 $ctx=stream_context_create(['http'=>['method'=>'POST','header'=>"Content-Type: application/x-www-form-urlencoded\r\n",'content'=>$post,'timeout'=>20,'ignore_errors'=>true]]);$raw=file_get_contents('https://oauth2.googleapis.com/token',false,$ctx);$data=json_decode($raw?:'',true);
 if(empty($data['access_token'])){set_flash('error','Google authorisation failed. Check OAuth settings and redirect URI.');redirect('google_sheets.php');}
 $old=$pdo->prepare('SELECT refresh_token FROM google_tokens WHERE user_id=?');$old->execute([$user['id']]);$refresh=$old->fetchColumn();$refresh=$data['refresh_token']??$refresh;
 $s=$pdo->prepare('INSERT INTO google_tokens(user_id,access_token,refresh_token,expires_at,scope) VALUES(?,?,?,?,?) ON DUPLICATE KEY UPDATE access_token=VALUES(access_token),refresh_token=VALUES(refresh_token),expires_at=VALUES(expires_at),scope=VALUES(scope)');$s->execute([$user['id'],$data['access_token'],$refresh,time()+(int)($data['expires_in']??3600),$data['scope']??'']);set_flash('success','Google account connected.');redirect('google_sheets.php');
}
$state=bin2hex(random_bytes(24));$_SESSION['google_oauth_state']=$state;$params=http_build_query(['client_id'=>GOOGLE_CLIENT_ID,'redirect_uri'=>GOOGLE_REDIRECT_URI,'response_type'=>'code','scope'=>'https://www.googleapis.com/auth/spreadsheets.readonly','access_type'=>'offline','prompt'=>'consent','state'=>$state]);header('Location: https://accounts.google.com/o/oauth2/v2/auth?'.$params);exit;
