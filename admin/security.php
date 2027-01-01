<?php
require __DIR__.'/includes/bootstrap.php';
requireAdmin();

$stats = yscat_store_get('security_block_stats', []);
if (!is_array($stats)) $stats = [];
$logs = yscat_store_get('security_block_logs', []);
if (!is_array($logs)) $logs = [];
$search = yscat_store_get('search', []);
if (!is_array($search)) $search = [];
$rulesPath = dirname(__DIR__) . '/security/keyword-rules.json';
$rulesData = is_file($rulesPath) ? json_decode((string)file_get_contents($rulesPath), true) : [];
$rules = is_array($rulesData['rules'] ?? null) ? $rulesData['rules'] : [];
$categoryLabels = [
    'adult'=>'色情及非法成人引流','gambling'=>'赌博博彩','fraud'=>'诈骗及洗钱',
    'drugs'=>'毒品及违禁交易','finance'=>'非法金融','spam'=>'垃圾广告引流',
    'seo'=>'SEO作弊及站群','abuse'=>'恶意刷词与接口滥用',
    'piracy'=>'影视资源非法交易','injection'=>'网络攻击特征',
    'bot'=>'自动化滥用','other'=>'其他违法交易','custom'=>'管理员自定义','domain'=>'域名及 IP'
];
$categoryCounts = is_array($stats['categories'] ?? null) ? $stats['categories'] : [];
$logs = array_slice(array_reverse($logs), 0, 100);

layout('安全中心', function () use ($stats, $logs, $search, $rules, $categoryLabels, $categoryCounts) {
    $customCount = is_array($search['blockedKeywords'] ?? null) ? count($search['blockedKeywords']) : 0;
    $builtinCount = count(array_filter($rules, static function ($rule) { return is_array($rule) && !empty($rule['enabled']); }));
    echo '<p class="admin-intro">统一查看默认关键词规则库与搜索拦截记录。当前版本先提供可审计的默认规则和拦截日志；规则编辑、白名单及 IP 风控将在后续阶段接入。</p>';
    echo '<div class="admin-grid">';
    echo '<div class="admin-stat"><span>默认规则</span><strong>'.number_format($builtinCount).'</strong></div>';
    echo '<div class="admin-stat"><span>自定义关键词</span><strong>'.number_format($customCount).'</strong></div>';
    echo '<div class="admin-stat"><span>累计拦截</span><strong>'.number_format((int)($stats['total'] ?? 0)).'</strong></div>';
    echo '<div class="admin-stat"><span>当前日志</span><strong>'.number_format(count($logs)).' / 500</strong></div>';
    echo '</div>';
    echo '<div class="admin-section-title">分类命中统计</div>';
    if (!$categoryCounts) echo '<p class="admin-hint">暂时没有拦截记录。</p>';
    foreach ($categoryCounts as $key=>$count) {
        $label = $categoryLabels[$key] ?? $key;
        echo '<p class="admin-row"><strong>'.esc((string)$label).'</strong><span>'.number_format((int)$count).' 次</span></p>';
    }
    echo '<div class="admin-section-title">最近拦截记录（最多显示 100 条）</div>';
    if (!$logs) {
        echo '<p class="admin-hint">尚无命中记录。拦截事件会记录时间、关键词、分类、风险等级和匿名 IP 摘要。</p>';
    } else {
        echo '<div style="overflow-x:auto"><table class="admin-table"><thead><tr><th>时间</th><th>关键词</th><th>分类</th><th>等级</th><th>规则</th><th>IP 摘要</th></tr></thead><tbody>';
        foreach ($logs as $entry) {
            if (!is_array($entry)) continue;
            $time = (int)($entry['time'] ?? 0);
            $category = (string)($entry['category'] ?? 'other');
            $severity = (string)($entry['severity'] ?? 'medium');
            $ipHash = (string)($entry['ip_hash'] ?? '');
            echo '<tr><td>'.esc($time ? date('Y-m-d H:i:s', $time) : '-').'</td>';
            echo '<td>'.esc((string)($entry['keyword'] ?? '')).'</td>';
            echo '<td>'.esc($categoryLabels[$category] ?? $category).'</td>';
            echo '<td>'.esc($severity).'</td>';
            echo '<td>'.esc((string)($entry['term'] ?? '')).'</td>';
            echo '<td>'.esc($ipHash !== '' ? substr($ipHash, 0, 12) : '-').'</td></tr>';
        }
        echo '</tbody></table></div>';
    }
    echo '<p class="admin-hint">日志仅保留最近 500 条；IP 仅保存 SHA-256 摘要，不保存原始地址。清理和导出功能将在后续阶段补充。</p>';
    echo '<p><a class="admin-btn" href="search.php">管理搜索设置与自定义关键词</a> <a class="admin-btn" href="limits.php">查看接口限流</a></p>';
}, true);
