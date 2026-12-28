<?php
require __DIR__.'/includes/bootstrap.php';
if(!credentials())go('install.php'); if(loggedIn())go('index.php');
$error='';
if($_SERVER['REQUEST_METHOD']==='POST'){
    checkCsrf();$u=$_POST['username']??'';$p=$_POST['password']??'';$ip=hash('sha256',$_SERVER['REMOTE_ADDR']??'unknown');$now=time();
    try {
        $db->beginTransaction();$db->prepare('DELETE FROM login_attempts WHERE attempted<?')->execute([$now-900]);
        $q=$db->prepare('SELECT COUNT(*) FROM login_attempts WHERE ip=? AND attempted>=?');$q->execute([$ip,$now-900]);
        if((int)$q->fetchColumn()>=5){$db->commit();$error='尝试次数过多，请稍后再试。';}
        else {
            $db->prepare('INSERT INTO login_attempts VALUES(?,?)')->execute([$ip,$now]);$db->commit();
            [$name,$hash]=credentials();
            if(is_string($u)&&is_string($p)&&strlen($u)<=128&&strlen($p)<=1024&&hash_equals($name,$u)&&password_verify($p,$hash)){
                session_regenerate_id(true);$_SESSION['admin']=true;$_SESSION['last_seen']=$now;unset($_SESSION['csrf']);go('index.php');
            }
            usleep(200000);$error='账号或密码错误。';
        }
    } catch(Throwable $e){if($db->inTransaction())$db->rollBack();error_log('yscat login: '.$e->getMessage());$error='登录服务异常。';}
}
layout('登录影视猫后台',function()use($error){notice($error);echo '<form class="admin-form" method="post">';hiddenToken();field('username','用户名','','text',true);field('password','密码','','password',true);button('登录');echo '</form>';});
