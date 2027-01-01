<?php
declare(strict_types=1);
require __DIR__.'/includes/bootstrap.php';
requireAdmin();
$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    checkCsrf();
    $action = $_POST['action'] ?? '';
    $word = $_POST['word'] ?? null;
    if ($action === 'delete' && (!is_string($word) || $word === '' || mb_strlen($word,'UTF-8') > 30)) {
        $error = '无效的关键词。';
    } elseif (!in_array($action, ['delete','clear'], true)) {
        $error = '无效操作。';
    } else {
        try {
            yscat_store_update(static function (&$state) use ($action, $word): void {
                if ($action === 'clear') {
                    $state['search_stats'] = [];
                    return;
                }
                if (isset($state['search_stats']) && is_array($state['search_stats'])) unset($state['search_stats'][$word]);
            });
            go('search-stats.php?result='.$action);
        } catch (Throwable $e) {
            error_log('yscat search stats: '.$e->getMessage());
            $error = '操作失败，请检查存储状态。';
        }
    }
}
$stats = yscat_store_get('search_stats', []);
if (!is_array($stats)) $stats = [];
$query = is_string($_GET['q'] ?? null) ? trim($_GET['q']) : '';
$query = mb_substr($query, 0, 30, 'UTF-8');
$rows = [];
$totalCount = 0;
foreach ($stats as $word => $entry) {
    if (!is_array($entry)) continue;
    $count = max(0, (int)($entry['count'] ?? 0));
    $totalCount += $count;
    if ($query !== '' && mb_stripos((string)$word, $query, 0, 'UTF-8') === false) continue;
    $rows[] = ['word'=>(string)$word,'count'=>$count,'last'=>(int)($entry['last_at'] ?? 0)];
}
usort($rows, static function ($a,$b) { return ($b['count'] <=> $a['count']) ?: (($b['last'] <=> $a['last']) ?: strcmp($a['word'],$b['word'])); });
$pages = max(1, (int)ceil(count($rows)/50));
$page = min($pages, max(1,(int)($_GET['page'] ?? 1)));
layout('热门搜索管理', static function () use ($error,$stats,$totalCount,$query,$rows,$page,$pages) {
    notice($error);
    $messages = ['delete'=>'关键词统计已删除。','clear'=>'搜索统计已清空。'];
    $result = is_string($_GET['result'] ?? null) ? $_GET['result'] : '';
    if (isset($messages[$result])) echo '<p class="admin-success">'.esc($messages[$result]).'</p>';
    echo '<p><a href="search.php">← 返回搜索服务配置</a></p>';
    echo '<p>仅统计成功返回至少一条有效影片的搜索。删除统计不会阻止用户继续搜索，后续有效搜索会重新计数。</p>';
    echo '<p>关键词 '.count($stats).' 个　累计有效搜索 '.$totalCount.' 次</p>';
    echo '<form method="get" class="admin-inline-form admin-filter-form"><label class="admin-field">筛选关键词<input name="q" maxlength="30" value="'.esc($query).'"></label><button class="admin-btn">查询</button></form>';
    if (!$rows) { echo '<p>暂无匹配统计。</p>'; return; }
    echo '<div class="admin-table-wrap"><table class="admin-table"><thead><tr><th>关键词</th><th>次数</th><th>最近搜索</th><th>操作</th></tr></thead><tbody>';
    foreach (array_slice($rows,($page-1)*50,50) as $row) {
        echo '<tr><td>'.esc($row['word']).'</td><td>'.$row['count'].'</td><td>'.($row['last'] ? esc(date('Y-m-d H:i',$row['last'])) : '—').'</td><td><form method="post" class="admin-table-action-form" onsubmit="return confirm(\'删除此关键词的统计？\')">';
        hiddenToken();
        echo '<input type="hidden" name="action" value="delete"><input type="hidden" name="word" value="'.esc($row['word']).'"><button class="admin-btn">删除</button></form></td></tr>';
    }
    echo '</tbody></table></div><p>第 '.$page.' / '.$pages.' 页</p>';
    for ($i=max(1,$page-2);$i<=min($pages,$page+2);$i++) {
        if ($i===$page) echo ' <strong>'.$i.'</strong> ';
        else echo ' <a href="search-stats.php?'.esc(http_build_query(['q'=>$query,'page'=>$i])).'">'.$i.'</a> ';
    }
    echo '<form method="post" class="admin-inline-form" onsubmit="return confirm(\'确认清空全部搜索统计？此操作不可撤销。\')">';
    hiddenToken();
    echo '<input type="hidden" name="action" value="clear"><button class="admin-btn">清空全部统计</button></form>';
},true);
