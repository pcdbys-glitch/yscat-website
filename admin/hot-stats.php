<?php
declare(strict_types=1);
require __DIR__.'/includes/bootstrap.php';
require __DIR__.'/includes/movie-stats.php';
requireAdmin();
$error = '';
$actions = ['recent'=>'重置近15天热度','all'=>'删除全部点击统计','recent_all'=>'清空所有近15天热度','all_all'=>'删除所有点击统计'];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    checkCsrf();
    $action = is_string($_POST['action'] ?? null) ? $_POST['action'] : '';
    $id = is_string($_POST['id'] ?? null) ? $_POST['id'] : '';
    $single = in_array($action, ['recent','all'], true);
    if (!isset($actions[$action]) || ($single && !preg_match('/^[1-9][0-9]{0,15}$/D', $id))) {
        $error = '无效的操作。';
    } else {
        try {
            $changed = yscat_store_update(static function (&$state) use ($action,$id,$single): int {
                $stats = is_array($state['movie_clicks'] ?? null) ? $state['movie_clicks'] : [];
                $ids = $single ? [$id] : array_keys($stats);
                $count = 0;
                foreach ($ids as $key) {
                    if (!isset($stats[$key]) || !is_array($stats[$key])) continue;
                    if ($action === 'all' || $action === 'all_all') {
                        unset($stats[$key]);
                    } else {
                        $stats[$key]['days'] = [];
                    }
                    $count++;
                }
                $state['movie_clicks'] = $stats;
                return $count;
            });
            go('hot-stats.php?result='.rawurlencode($action).'&count='.$changed);
        } catch (Throwable $e) {
            error_log('yscat hot stats: '.$e->getMessage());
            $error = '操作失败，请检查存储权限。';
        }
    }
}
$stats = yscat_store_get('movie_clicks', []);
$catalog = yscat_store_get('movie_catalog', []);
$stats = is_array($stats) ? $stats : [];
$catalog = is_array($catalog) ? $catalog : [];
$query = is_string($_GET['q'] ?? null) ? mb_substr(trim($_GET['q']),0,100,'UTF-8') : '';
$now = time();
$rows = [];
$active = 0;
$heat = 0;
foreach ($stats as $id=>$entry) {
    if (!is_array($entry)) continue;
    $id = (string)$id;
    $item = is_array($catalog[$id] ?? null) ? $catalog[$id] : (is_array($entry['item'] ?? null) ? $entry['item'] : []);
    $title = is_scalar($item['title'] ?? null) ? (string)$item['title'] : '';
    $window = yscat_click_window($entry,$now);
    if ($window['count'] > 0) $active++;
    $heat += $window['count'];
    if ($query !== '' && mb_stripos($id,$query,0,'UTF-8') === false && mb_stripos($title,$query,0,'UTF-8') === false) continue;
    $rows[] = ['id'=>$id,'title'=>$title,'recent'=>$window['count'],'total'=>max(0,(int)($entry['count'] ?? 0)),'last'=>$window['last_at']];
}
usort($rows, static function ($a,$b) { return ($b['recent'] <=> $a['recent']) ?: (($b['last'] <=> $a['last']) ?: strcmp($a['id'],$b['id'])); });
$pages = max(1,(int)ceil(count($rows)/50));
$page = min($pages,max(1,(int)($_GET['page'] ?? 1)));
layout('热播数据管理', function () use ($error,$actions,$query,$active,$heat,$rows,$page,$pages) {
    notice($error);
    $result = is_string($_GET['result'] ?? null) ? $_GET['result'] : '';
    if (isset($actions[$result])) echo '<p class="admin-success">操作完成，处理 '.max(0,(int)($_GET['count'] ?? 0)).' 条记录。</p>';
    echo '<p class="admin-intro">热播排行使用 UTC 自然日最近15天的有效点击。重置热度保留累计点击，删除统计同时清除累计点击；两者都不删除影片目录。</p>';
    echo '<p>当前有热度的影片：'.$active.'　近15天总点击：'.$heat.'</p>';
    echo '<p><a href="movies.php">返回影片目录</a></p>';
    echo '<form method="get" class="admin-inline-form admin-filter-form"><label class="admin-field">影片 ID 或名称<input name="q" maxlength="100" value="'.esc($query).'"></label><button class="admin-btn">搜索</button></form>';
    foreach (['recent_all','all_all'] as $action) {
        echo '<form method="post" class="admin-inline-form" onsubmit="return confirm(\'确认'.$actions[$action].'？此操作不可撤销。\')">';
        hiddenToken();
        echo '<input type="hidden" name="action" value="'.$action.'"><button class="admin-btn">'.$actions[$action].'</button></form>';
    }
    if (!$rows) { echo '<p class="admin-empty">暂无匹配的点击统计。</p>'; return; }
    echo '<div class="admin-table-wrap"><table class="admin-table"><thead><tr><th>影片</th><th>近15天点击</th><th>累计点击</th><th>近15天最近点击（UTC）</th><th>操作</th></tr></thead><tbody>';
    foreach (array_slice($rows,($page-1)*50,50) as $row) {
        echo '<tr><td><a href="movies.php?id='.rawurlencode($row['id']).'">'.esc($row['title'] ?: $row['id']).'</a></td><td>'.$row['recent'].'</td><td>'.$row['total'].'</td><td>'.($row['last'] ? esc(gmdate('Y-m-d H:i',$row['last'])) : '—').'</td><td>';
        foreach (['recent','all'] as $action) {
            echo '<form method="post" class="admin-table-action-form" onsubmit="return confirm(\'确认'.$actions[$action].'？\')">';
            hiddenToken();
            echo '<input type="hidden" name="action" value="'.$action.'"><input type="hidden" name="id" value="'.esc($row['id']).'"><button class="admin-btn">'.$actions[$action].'</button></form>';
        }
        echo '</td></tr>';
    }
    echo '</tbody></table></div><p>第 '.$page.' / '.$pages.' 页</p>';
    for ($i=max(1,$page-2);$i<=min($pages,$page+2);$i++) {
        if ($i === $page) echo ' <strong>'.$i.'</strong> ';
        else echo ' <a href="hot-stats.php?'.esc(http_build_query(['q'=>$query,'page'=>$i])).'">'.$i.'</a> ';
    }
},true);
