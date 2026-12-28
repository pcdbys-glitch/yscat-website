<?php
require __DIR__.'/includes/bootstrap.php';
if(credentials()) go('login.php');
$installKey=yscat_install_key();
if($installKey==='') {
    http_response_code(503);
    layout('后台安装已锁定',function(){
        echo '<p>为防止他人抢先创建管理员，首次安装需要一次性安装密钥。</p><p>请在 <code>storage/data/install.key</code> 写入至少32位随机字符串，或设置 PHP-FPM 环境变量 <code>YSCAT_INSTALL_KEY</code>，然后刷新本页。</p>';
    });
    exit;
}
$error='';
if($_SERVER['REQUEST_METHOD']==='POST') {
    checkCsrf();
    $submittedKey=$_POST['installKey']??'';
    $u=$_POST['username']??''; $p=$_POST['password']??''; $c=$_POST['confirm']??'';
    if(!is_string($submittedKey)||!hash_equals($installKey,$submittedKey)) $error='安装密钥不正确。';
    elseif(!is_string($u)||!preg_match('/^[A-Za-z0-9_.-]{4,32}$/D',$u)||!is_string($p)||strlen($p)<12||strlen($p)>72||$p!==$c) $error='用户名格式不正确，或密码不足12位、超过72字节、两次输入不一致。';
    else {
        try {
            if(!yscat_store_install($u,password_hash($p,PASSWORD_DEFAULT))) go('login.php');
            unset($_SESSION['csrf']); go('login.php');
        } catch(Throwable $e){ error_log('yscat install: '.$e->getMessage()); $error='安装失败，请检查 storage/data 目录写入权限。'; }
    }
}
layout('安装影视猫后台',function()use($error){notice($error);echo '<p>首次安装，请输入一次性安装密钥并创建管理员账号。安装完成后不可重复安装。</p><form class="admin-form" method="post">';hiddenToken();field('installKey','一次性安装密钥','','password',true);field('username','用户名（4至32位字母、数字或 ._-）','','text',true);field('password','密码（12至72字节）','','password',true);field('confirm','确认密码','','password',true);button('完成安装');echo '</form>';});
