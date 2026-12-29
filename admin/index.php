<?php
require __DIR__.'/includes/bootstrap.php';
requireAdmin();
layout('后台概览',function(){ echo '<p>影视猫网站管理中心</p><a href="settings.php">管理网站设置</a>　<a href="movies.php">管理影片数据</a>　<a href="home.php">管理首页推荐与热播</a>　<a href="limits.php">管理接口限流</a>'; },true);
