<?php
require __DIR__.'/includes/bootstrap.php';
requireAdmin();

$defaults = [
    'contentApi' => 'https://ysmao.cc/api.php/provide/vod/',
    'captchaEnabled' => false,
    'captchaProvider' => 'captchala',
    'captchaAppKey' => '',
    'captchaAppSecret' => '',
    'vaptchaVid' => '',
    'vaptchaKey' => ''
];
$saved = yscat_store_get('search', []);
if (!is_array($saved)) $saved = [];
$settings = array_merge($defaults, $saved);
$stats = yscat_store_get('search_stats', []);
if (!is_array($stats)) $stats = [];
uasort($stats, static function ($a, $b) { return (int)($b['count'] ?? 0) <=> (int)($a['count'] ?? 0); });
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    checkCsrf();
    $endpoint = trim((string)($_POST['contentApi'] ?? ''));
    $provider = $_POST['captchaProvider'] ?? 'captchala';
    $enabled = isset($_POST['captchaEnabled']);
    if (!filter_var($endpoint, FILTER_VALIDATE_URL) || parse_url($endpoint, PHP_URL_SCHEME) !== 'https' || parse_url($endpoint, PHP_URL_USER) || parse_url($endpoint, PHP_URL_PASS) || parse_url($endpoint, PHP_URL_QUERY) || parse_url($endpoint, PHP_URL_FRAGMENT)) {
        $error = '内容接口地址必须是完整的 HTTPS 地址，且不能包含查询参数。';
    } elseif (!in_array($provider, ['captchala', 'vaptcha'], true)) {
        $error = '请选择有效的人机验证服务。';
    } else {
        $appKey = trim((string)($_POST['captchaAppKey'] ?? ''));
        $appSecret = trim((string)($_POST['captchaAppSecret'] ?? ''));
        $vid = trim((string)($_POST['vaptchaVid'] ?? ''));
        $vkey = trim((string)($_POST['vaptchaKey'] ?? ''));
        if ($appKey === '') $appKey = (string)$settings['captchaAppKey'];
        if ($appSecret === '') $appSecret = (string)$settings['captchaAppSecret'];
        if ($vid === '') $vid = (string)$settings['vaptchaVid'];
        if ($vkey === '') $vkey = (string)$settings['vaptchaKey'];
        if ($enabled && $provider === 'captchala' && ($appKey === '' || $appSecret === '')) {
            $error = '启用 CaptchaLa 前，请填写 App Key 和 App Secret。';
        } elseif ($enabled && $provider === 'vaptcha' && ($vid === '' || $vkey === '')) {
            $error = '启用 VAPTCHA 前，请填写 VID 和验证密钥。';
        } elseif (strlen($endpoint) > 4096 || strlen($appKey) > 4096 || strlen($appSecret) > 4096 || strlen($vid) > 4096 || strlen($vkey) > 4096) {
            $error = '配置内容过长，请检查输入。';
        } else {
            try {
                yscat_store_set('search', [
                    'contentApi' => $endpoint,
                    'captchaEnabled' => $enabled,
                    'captchaProvider' => $provider,
                    'captchaAppKey' => $appKey,
                    'captchaAppSecret' => $appSecret,
                    'vaptchaVid' => $vid,
                    'vaptchaKey' => $vkey
                ]);
                go('search.php?saved=1');
            } catch (Throwable $e) {
                error_log('yscat search settings: '.$e->getMessage());
                $error = '保存失败，请检查文件存储状态。';
            }
        }
    }
}

layout('搜索服务', function () use ($settings, $stats, $error) {
    notice($error);
    if (isset($_GET['saved'])) echo '<p class="admin-success">搜索配置已保存。</p>';
    echo '<p class="admin-intro">搜索请求由本站后端转发至内容 API。默认使用主站 AppleCMS 视频接口；验证码默认关闭，配置并验证密钥后再启用。</p>';
    echo '<form class="admin-form" method="post">';
    hiddenToken();
    field('contentApi', '内容 API 地址', (string)$settings['contentApi'], 'url', true);
    echo '<div class="admin-section-title">人机验证</div>';
    echo '<label class="admin-check"><input type="checkbox" name="captchaEnabled" value="1"'.(!empty($settings['captchaEnabled'])?' checked':'').'> 启用搜索人机验证</label>';
    echo '<label class="admin-field">验证服务<select name="captchaProvider"><option value="captchala"'.($settings['captchaProvider']==='captchala'?' selected':'').'>CaptchaLa</option><option value="vaptcha"'.($settings['captchaProvider']==='vaptcha'?' selected':'').'>VAPTCHA</option></select></label>';
    field('captchaAppKey', 'CaptchaLa App Key', (string)$settings['captchaAppKey'], 'text');
    echo '<p class="admin-hint">'.(!empty($settings['captchaAppSecret'])?'App Secret 已保存；留空则保持原值。':'尚未配置 App Secret。').'</p>';
    field('captchaAppSecret', 'CaptchaLa App Secret（留空不修改）', '', 'password');
    field('vaptchaVid', 'VAPTCHA VID', (string)$settings['vaptchaVid']);
    echo '<p class="admin-hint">'.(!empty($settings['vaptchaKey'])?'VAPTCHA 密钥已保存；留空则保持原值。':'尚未配置 VAPTCHA 密钥。').'</p>';
    field('vaptchaKey', 'VAPTCHA 验证密钥（留空不修改）', '', 'password');
    button('保存搜索配置');
    echo '</form>';
    echo '<section class="admin-subsection"><h2>搜索统计</h2><p class="admin-hint">仅统计成功返回至少一条影片结果的搜索，不记录空结果和失败请求。</p>';
    if (!$stats) echo '<p class="admin-empty">暂时没有有效搜索记录。</p>';
    else {
        echo '<div class="admin-table-wrap"><table class="admin-table"><thead><tr><th>关键词</th><th>有效搜索次数</th><th>最近搜索</th></tr></thead><tbody>';
        foreach (array_slice($stats, 0, 100, true) as $word => $item) {
            echo '<tr><td>'.esc((string)$word).'</td><td>'.(int)($item['count'] ?? 0).'</td><td>'.(!empty($item['last_at'])?esc(date('Y-m-d H:i', (int)$item['last_at'])):'—').'</td></tr>';
        }
        echo '</tbody></table></div>';
    }
    echo '</section>';
}, true);
