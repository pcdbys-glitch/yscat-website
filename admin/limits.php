<?php
require __DIR__.'/includes/bootstrap.php';
requireAdmin();
$defaults=yscat_limit_defaults();
$settings=yscat_limit_settings();
$labels=['api-login'=>'API 登录','search'=>'影片搜索','detail'=>'影片详情','movie-click'=>'影片点击统计','recommend'=>'猜你喜欢','hot'=>'热播排行','app-download'=>'APP 下载'];
$error='';
if ($_SERVER['REQUEST_METHOD']==='POST') {
    checkCsrf(); $clean=[];
    foreach ($labels as $key=>$label) {
        $window=filter_var($_POST[$key.'_window'] ?? null,FILTER_VALIDATE_INT);
        $maximum=filter_var($_POST[$key.'_maximum'] ?? null,FILTER_VALIDATE_INT);
        if ($window===false || $window<1 || $window>86400 || $maximum===false || $maximum<1 || $maximum>86400) {
            $error=$label.'：时间窗口和最大请求数必须在 1–86400 之间。'; break;
        }
        $clean[$key]=['window'=>$window,'maximum'=>$maximum];
    }
    $seconds=filter_var($_POST['dedupeSeconds'] ?? null,FILTER_VALIDATE_INT);
    if ($seconds===false || $seconds<0 || $seconds>86400) $error='重复点击间隔须为 0–86400 秒。';
    if (!$error) {
        $clean['dedupeSeconds']=$seconds;
        yscat_store_set('request_limits',$clean);
        go('limits.php?saved=1');
    }
}
layout('安全与限流',function() use ($settings,$labels,$error) {
    notice($error);
    if(isset($_GET['saved'])) echo '<p class="admin-success">限流设置已保存。</p>';
    echo '<p class="admin-intro">按客户端 IP 分别限制各接口。不同接口互不共享请求额度；所有用户共用网络出口时会共享额度。设置即时生效。</p>';
    echo '<form method="post" class="admin-form">'; hiddenToken();
    foreach ($labels as $key=>$label) {
        echo '<div class="admin-section-title">'.esc($label).'</div>';
        field($key.'_window','统计时间窗口（秒）',(string)$settings[$key]['window'],'number',true);
        field($key.'_maximum','窗口内最大请求次数',(string)$settings[$key]['maximum'],'number',true);
    }
    echo '<div class="admin-section-title">热度去重</div>';
    field('dedupeSeconds','同一 IP 重复点击同一影片的间隔（秒，0 为关闭）',(string)$settings['dedupeSeconds'],'number',true);
    echo '<p class="admin-hint">这是热度去重，不会阻止用户打开影片。登录和搜索限流建议保持开启，避免滥用。</p>';
    button('保存限流设置'); echo '</form>';
},true);
