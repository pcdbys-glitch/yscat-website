<?php
require __DIR__.'/includes/bootstrap.php';
if(credentials()) go('login.php');
$error='';
if($_SERVER['REQUEST_METHOD']==='POST') {
    checkCsrf(); $u=$_POST['username']??''; $p=$_POST['password']??''; $c=$_POST['confirm']??'';
    if(!is_string($u)||!preg_match('/^[A-Za-z0-9_.-]{4,32}$/D',$u)||!is_string($p)||strlen($p)<12||strlen($p)>72||$p!==$c) $error='用户名格式不正确，或密码不足12位、超过72字节、两次输入不一致。';
    else {
        try {
            $hash=password_hash($p,PASSWORD_DEFAULT);
            $db->beginTransaction();
            if(credentials()){ $db->rollBack(); go('login.php'); }
            $q=$db->prepare('INSERT INTO admin_credentials VALUES(1,?,?)');$q->execute([$u,$hash]);$db->commit();
            unset($_SESSION['csrf']); go('login.php');
        } catch(Throwable $e){ if($db->inTransaction())$db->rollBack(); error_log('yscat install: '.$e->getMessage()); $error='安装失败，请检查服务器日志。'; }
    }
}
layout('安装影视猫后台',function()use($error){notice($error);echo '<p>首次安装，请创建管理员账号。安装完成后不可重复安装。</p><form class="admin-form" method="post">';hiddenToken();field('username','用户名（4至32位字母、数字或 ._-）','','text',true);field('password','密码（12至72字节）','','password',true);field('confirm','确认密码','','password',true);button('完成安装');echo '</form>';});
