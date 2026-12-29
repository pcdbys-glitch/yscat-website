<?php
declare(strict_types=1);
require __DIR__.'/includes/bootstrap.php';
require __DIR__.'/includes/movie-sync.php';
requireAdmin();
$error='';
$result=yscat_store_get('movie_sync',[]);
if (!is_array($result)) $result=[];
$page=filter_var($_POST['page'] ?? 1,FILTER_VALIDATE_INT);
if ($_SERVER['REQUEST_METHOD']==='POST') {
    checkCsrf();
    if ($page===false || $page===null || $page<1 || $page>10000) $error='页码必须在 1 至 10000 之间。';
    else {
        $settings=yscat_store_get('search',[]);
        $endpoint=is_array($settings) ? ($settings['contentApi'] ?? '') : '';
        if (!$endpoint) $endpoint=getenv('YSCAT_CONTENT_API') ?: 'https://ysmao.cc/api.php/provide/vod/';
        try {
            $data=yscat_sync_fetch((string)$endpoint,$page);
            $result=yscat_sync_import($data['list'],$page,$data['pages']);
        } catch (Throwable $e) {
            error_log('yscat movie sync: '.$e->getMessage());
            $error=$e->getMessage();
        }
    }
}
$next=max(1,(int)($result['page'] ?? 0)+1);
layout('影片目录同步',static function () use ($error,$result,$next) {
    notice($error);
    echo '<p><a href="movies.php">← 返回影片数据管理</a></p>';
    echo '<p>从搜索服务配置的内容接口主动读取影片目录。每次只同步一页（最多30条），不会记录用户搜索次数或增加影片热度。排除名单始终生效。</p>';
    echo '<p>这是手动同步，不会自动遍历全部页面。重复同步会更新已有影片，不会重复创建。</p>';
    if ($result) {
        echo '<h2>最近一次同步</h2><p>第 '.(int)($result['page'] ?? 0).' 页'.(isset($result['pages']) ? ' / '.(int)$result['pages'].' 页' : '').'，新增 '.(int)($result['added'] ?? 0).'，更新 '.(int)($result['updated'] ?? 0).'，跳过 '.(int)($result['skipped'] ?? 0).'，'.esc(date('Y-m-d H:i:s',(int)($result['at'] ?? 0))).'</p>';
    }
    echo '<form method="post" class="admin-form">'; hiddenToken();
    echo '<label class="admin-field">同步页码<input type="number" name="page" min="1" max="10000" value="'.$next.'" required></label>';
    echo '<button class="admin-btn admin-btn--primary" type="submit">同步指定页</button></form>';
},true);
