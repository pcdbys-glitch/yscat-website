<?php
require __DIR__.'/includes/bootstrap.php';
require __DIR__.'/includes/home-settings.php';
requireAdmin();
$error='';
if ($_SERVER['REQUEST_METHOD']==='POST') {
    checkCsrf();
    $recommend=filter_var($_POST['recommendCount'] ?? null, FILTER_VALIDATE_INT);
    $hot=filter_var($_POST['hotCount'] ?? null, FILTER_VALIDATE_INT);
    if ($recommend===false || $recommend<1 || $recommend>24 || $hot===false || $hot<1 || $hot>30) {
        $error='推荐数量须为 1–24，热播数量须为 1–30。';
    } else {
        yscat_store_set('home', ['recommendEnabled'=>isset($_POST['recommendEnabled']), 'recommendCount'=>$recommend, 'hotEnabled'=>isset($_POST['hotEnabled']), 'hotCount'=>$hot]);
        go('home.php?saved=1');
    }
}
$settings=yscat_home_settings();
layout('首页管理',function() use ($settings,$error) {
    notice($error);
    if(isset($_GET['saved'])) echo '<p class="admin-success">首页设置已保存。</p>';
    echo '<form method="post" class="admin-form">'; hiddenToken();
    echo '<div class="admin-section-title">猜你喜欢</div>';
    echo '<label class="admin-check"><input type="checkbox" name="recommendEnabled" value="1"'.($settings['recommendEnabled']?' checked':'').'> 启用随机影片推荐</label>';
    field('recommendCount','每批推荐数量（1–24）',(string)$settings['recommendCount'],'number',true);
    echo '<p class="admin-hint">仅从有效影片目录随机抽取，支持前台换一批。</p>';
    echo '<div class="admin-section-title">热播排行</div>';
    echo '<label class="admin-check"><input type="checkbox" name="hotEnabled" value="1"'.($settings['hotEnabled']?' checked':'').'> 启用热播排行</label>';
    field('hotCount','展示影片数量（1–30）',(string)$settings['hotCount'],'number',true);
    echo '<p class="admin-hint">按最近15个 UTC 自然日的有效点击排行，同一 IP 对同一影片60秒内仅计一次。</p>';
    button('保存首页设置'); echo '</form>';
},true);
