<?php
require __DIR__.'/includes/bootstrap.php';
requireAdmin();
layout('后台概览',function(){
    echo '<p class="admin-intro">影视猫网站管理中心。请选择需要管理的模块；各模块设置保存后按页面提示生效。</p>';
    echo '<div class="admin-dashboard-grid">';
    $items = [
        ['settings.php','网站设置','管理网站标题、描述及基础站点配置。','站点配置'],
        ['search.php','搜索服务','管理搜索相关服务和关键词黑名单。','搜索管理'],
        ['movies.php','影片数据','查看已收录影片、点击统计和排除名单。','内容数据'],
        ['home.php','首页管理','配置猜你喜欢和热播排行展示。','首页配置'],
        ['limits.php','安全与限流','管理接口请求限制和热度去重。','安全管理'],
        ['security.php','安全中心','管理关键词规则、白名单和拦截记录。','安全管理'],
        ['app-download.php','APP 下载','设置下载源、镜像线路和检测连接。','下载管理'],
        ['update.php','系统更新','检查正式版本并执行在线更新。','系统维护']
    ];
    foreach ($items as [$href,$title,$description,$group]) {
        echo '<a class="admin-dashboard-link" href="'.esc($href).'"><span>'.esc($group).'</span><strong>'.esc($title).'</strong><p>'.esc($description).'</p><b aria-hidden="true">进入模块 →</b></a>';
    }
    echo '</div>';
},true);
