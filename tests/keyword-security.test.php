<?php
declare(strict_types=1);
require __DIR__ . '/../admin/includes/file-store.php';

$settings = ['blockedKeywords'=>[], 'blockedKeywordIndex'=>[], 'blockDomains'=>true];
$cases = [
    '网络赌博平台' => true,
    '博彩 推广' => true,
    '未成年色情内容' => true,
    'K粉出售' => true,
    '院线电影枪版资源' => true,
    'HTTP慢速攻击脚本' => true,
    'Selenium批量爬虫' => true,
    'or 1=1' => true,
    'union select' => true,
    'union/**/select' => true,
    'select/* injected comment */from' => true,
    '%75nion%20select' => true,
    'ｕｎｉｏｎ ｓｅｌｅｃｔ' => true,
    '庆余年' => false,
    '流浪地球' => false,
    '普通电影搜索' => false
];
foreach ($cases as $query=>$expected) {
    $actual = yscat_search_block_match($query, $settings);
    if ($actual !== $expected) {
        fwrite(STDERR, 'Unexpected blacklist result for: '.$query.PHP_EOL);
        exit(1);
    }
}
$detail = yscat_search_block_match_detail('网络赌博平台', $settings);
if (!is_array($detail) || ($detail['category'] ?? '') !== 'gambling' || ($detail['source'] ?? '') !== 'builtin') exit(2);
yscat_store_set('security_legacy_keywords', ['旧版迁移关键词']);
$legacyDetail = yscat_search_block_match_detail('这是旧版迁移关键词测试', $settings);
if (!is_array($legacyDetail) || ($legacyDetail['source'] ?? '') !== 'legacy' || ($legacyDetail['category'] ?? '') !== 'legacy') exit(17);
yscat_store_set('security_disabled_categories', ['legacy']);
if (yscat_search_block_match('这是旧版迁移关键词测试', $settings)) exit(18);
yscat_store_set('security_disabled_categories', []);
yscat_store_set('security_legacy_keywords', []);
$custom = ['blockedKeywords'=>['自定义拦截词'], 'blockedKeywordIndex'=>['自定义拦截词'=>true], 'blockDomains'=>false];
if (!yscat_search_block_match('这是自定义拦截词测试', $custom)) exit(3);
if (yscat_search_block_match('庆余年', ['blockedKeywords'=>[], 'blockedKeywordIndex'=>[], 'blockDomains'=>false])) exit(4);
yscat_store_set('security_custom_rules', [
    'test-rule'=>['term'=>'管理员自定义风控词','category'=>'other','label'=>'测试规则','severity'=>'high','mode'=>'contains','enabled'=>true]
]);
$customDetail = yscat_search_block_match_detail('这是管理员自定义风控词测试', $settings);
if (!is_array($customDetail) || ($customDetail['source'] ?? '') !== 'custom_rule') exit(5);
yscat_store_set('security_disabled_categories', ['other']);
if (yscat_search_block_match('这是管理员自定义风控词测试', $settings)) exit(11);
yscat_store_set('security_disabled_categories', []);
yscat_store_set('security_custom_rules', [
    'exact-rule'=>['term'=>'完整匹配测试词','category'=>'other','label'=>'测试规则','severity'=>'medium','mode'=>'exact','enabled'=>true]
]);
if (yscat_search_block_match('前缀完整匹配测试词后缀', $settings)) exit(12);
if (!yscat_search_block_match('完整匹配测试词', $settings)) exit(13);
yscat_store_set('security_custom_rules', []);
yscat_store_set('security_search_allowlist', ['色情资源','网络赌博平台']);
if (yscat_search_block_match('色情资源', $settings)) exit(14);
if (!yscat_search_block_match('这是色情资源分享', $settings)) exit(15);
if (!yscat_search_block_match('网络赌博平台', $settings)) exit(16);
yscat_store_set('security_search_allowlist', []);
$libraryPath = dirname(__DIR__) . '/security/keyword-rules.json';
$library = json_decode((string)file_get_contents($libraryPath), true);
if (!is_array($library) || !is_array($library['rules'] ?? null) || count($library['rules']) < 1000) exit(6);
$seen = [];
foreach ($library['rules'] as $rule) {
    if (!is_array($rule) || !is_string($rule['term'] ?? null) || !is_string($rule['category'] ?? null)) exit(7);
    $key = mb_strtolower($rule['term'], 'UTF-8');
    if (isset($seen[$key])) exit(8);
    $seen[$key] = true;
}
yscat_store_set('security_disabled_categories', ['gambling']);
if (yscat_search_block_match('网络赌博平台', $settings)) exit(9);
yscat_store_set('security_disabled_categories', []);
if (!yscat_search_block_match('网络赌博平台', $settings)) exit(10);
echo "Keyword security rules OK\n";
