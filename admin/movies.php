<?php
declare(strict_types=1);
require __DIR__.'/includes/bootstrap.php';
require __DIR__.'/includes/movie-stats.php';
requireAdmin();

function movieAdminId($id): string {
    return is_string($id) && preg_match('/^[1-9][0-9]{0,15}$/D', $id) ? $id : '';
}
$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    checkCsrf();
    $id = movieAdminId($_POST['id'] ?? null);
    if ($id === '' || ($_POST['action'] ?? '') !== 'delete') {
        $error = '无效的删除请求。';
    } else {
        try {
            $deleted = yscat_store_update(static function (&$state) use ($id): bool {
                if (!isset($state['movie_catalog'][$id])) return false;
                unset($state['movie_catalog'][$id], $state['movie_clicks'][$id]);
                return true;
            });
            if ($deleted) go('movies.php?deleted=1');
            $error = '影片不存在，可能已被删除。';
        } catch (Throwable $e) {
            error_log('yscat movie delete: '.$e->getMessage());
            $error = '删除失败，请检查存储权限。';
        }
    }
}
$catalog = yscat_store_get('movie_catalog', []);
$stats = yscat_store_get('movie_clicks', []);
if (!is_array($catalog)) $catalog = [];
if (!is_array($stats)) $stats = [];
$id = movieAdminId($_GET['id'] ?? null);
$query = is_string($_GET['q'] ?? null) ? trim($_GET['q']) : '';
$query = mb_substr($query, 0, 100, 'UTF-8');
$page = max(1, (int)($_GET['page'] ?? 1));
$now = time();
$rows = [];
foreach ($catalog as $key => $item) {
    if (!is_array($item)) continue;
    $key = (string)$key;
    if ($query !== '' && mb_stripos($key, $query, 0, 'UTF-8') === false && mb_stripos((string)($item['title'] ?? ''), $query, 0, 'UTF-8') === false) continue;
    $entry = isset($stats[$key]) && is_array($stats[$key]) ? $stats[$key] : [];
    $window = yscat_click_window($entry, $now);
    $rows[] = ['id'=>$key, 'item'=>$item, 'recent'=>$window['count'], 'total'=>(int)($entry['count'] ?? 0), 'last'=>(int)($entry['last_at'] ?? 0)];
}
usort($rows, static function ($a, $b) { return ($b['recent'] <=> $a['recent']) ?: (($b['last'] <=> $a['last']) ?: strcmp($a['id'], $b['id'])); });
$total = count($rows);
$pages = max(1, (int)ceil($total / 20));
$page = min($page, $pages);
$selected = $id !== '' && isset($catalog[$id]) && is_array($catalog[$id]) ? $catalog[$id] : null;
$selectedStats = $selected !== null && isset($stats[$id]) && is_array($stats[$id]) ? $stats[$id] : [];
$recent = yscat_click_window($selectedStats, $now);
layout('影片数据管理', function () use ($error, $query, $page, $pages, $total, $rows, $id, $selected, $selectedStats, $recent) {
    notice($error);
    if (isset($_GET['deleted'])) echo '<p class="admin-success">影片及其点击统计已删除。</p>';
    echo '<p class="admin-intro">管理本站已收录的影片目录。点击排行按 UTC 日期统计最近 15 天，不包含历史累计数据。</p>';
    if ($id !== '') {
        echo '<p><a href="movies.php">← 返回影片列表</a></p>';
        if ($selected === null) { echo '<p class="admin-empty">没有找到该影片。</p>'; return; }
        echo '<h2>'.esc((string)($selected['title'] ?? '')).'</h2>';
        echo '<p>影片 ID：'.esc($id).'　近15天点击：'.$recent['count'].'　累计点击：'.(int)($selectedStats['count'] ?? 0).'</p>';
        echo '<dl>';
        foreach (['id'=>'影片 ID','title'=>'名称','pic'=>'封面','cast'=>'演员','rate'=>'评分','desc'=>'简介'] as $key=>$label) {
            if (!isset($selected[$key])) continue;
            $value = is_scalar($selected[$key]) ? (string)$selected[$key] : json_encode($selected[$key], JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);
            echo '<dt>'.esc($label).'</dt><dd>'.nl2br(esc((string)$value)).'</dd>';
        }
        echo '</dl>';
        echo '<p><a href="../xq.html?id='.rawurlencode($id).'" target="_blank" rel="noopener">查看前台详情</a></p>';
        echo '<form method="post" onsubmit="return confirm(\'确认删除此影片及点击统计？\')">'; hiddenToken();
        echo '<input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="'.esc($id).'">';
        echo '<button class="admin-btn" type="submit">删除影片数据</button></form>';
        return;
    }
    echo '<form method="get" class="admin-form"><label class="admin-field">按 ID 或名称搜索<input name="q" value="'.esc($query).'" maxlength="100"></label><button class="admin-btn" type="submit">搜索</button></form>';
    echo '<p>共 '.$total.' 条影片</p>';
    if (!$total) { echo '<p class="admin-empty">暂无匹配影片。</p>'; return; }
    echo '<div class="admin-table-wrap"><table class="admin-table"><thead><tr><th>ID</th><th>影片名称</th><th>近15天点击</th><th>累计点击</th><th>最近点击</th></tr></thead><tbody>';
    foreach (array_slice($rows, ($page-1)*20, 20) as $row) {
        echo '<tr><td>'.esc($row['id']).'</td><td><a href="movies.php?id='.rawurlencode($row['id']).'">'.esc((string)($row['item']['title'] ?? '')).'</a></td><td>'.$row['recent'].'</td><td>'.$row['total'].'</td><td>'.($row['last'] ? esc(date('Y-m-d H:i', $row['last'])) : '—').'</td></tr>';
    }
    echo '</tbody></table></div><p>第 '.$page.' / '.$pages.' 页</p>';
    for ($i=max(1,$page-2); $i<=min($pages,$page+2); $i++) {
        if ($i===$page) echo ' <strong>'.$i.'</strong> ';
        else echo ' <a href="movies.php?'.esc(http_build_query(['q'=>$query,'page'=>$i])).'">'.$i.'</a> ';
    }
}, true);
