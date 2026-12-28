<?php
require __DIR__.'/includes/bootstrap.php';requireAdmin();
$allowed=['siteName'=>100,'title'=>200,'description'=>1000,'keywords'=>500,'icp'=>100,'footer'=>1000];$error='';
if($_SERVER['REQUEST_METHOD']==='POST'){
    checkCsrf();$clean=[];
    foreach($allowed as $k=>$limit){$v=$_POST[$k]??'';if(!is_string($v)||!mb_check_encoding($v,'UTF-8')||mb_strlen($v)>$limit){$error='字段长度或编码无效：'.$k;break;}$clean[$k]=trim($v);}
    if(!$error){$q=$db->prepare('INSERT INTO settings VALUES(1,?) ON CONFLICT(id) DO UPDATE SET data=excluded.data');$q->execute([json_encode($clean,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE)]);go('settings.php?saved=1');}
}
$saved=json_decode($db->query('SELECT data FROM settings WHERE id=1')->fetchColumn()?:'{}',true)?:[];
layout('网站设置',function()use($allowed,$saved,$error){notice($error);if(isset($_GET['saved']))echo '<p>设置已保存</p>';echo '<form class="admin-form" method="post">';hiddenToken();foreach($allowed as $k=>$limit)field($k,$k,(string)($saved[$k]??''));button('保存设置');echo '</form>';},true);
