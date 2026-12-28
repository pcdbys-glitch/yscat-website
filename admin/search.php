<?php
require __DIR__.'/includes/bootstrap.php';
requireAdmin();

$defaults = [
    'contentApi' => ((getenv('YSCAT_CONTENT_API') !== false && getenv('YSCAT_CONTENT_API') !== '') ? getenv('YSCAT_CONTENT_API') : 'https://ysmao.cc/api.php/provide/vod/'),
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
$testResult = null;

function yscat_test_content_api($endpoint, $keyword) {
    if (!filter_var($endpoint, FILTER_VALIDATE_URL) || parse_url($endpoint, PHP_URL_SCHEME) !== 'https' || parse_url($endpoint, PHP_URL_USER) || parse_url($endpoint, PHP_URL_PASS) || parse_url($endpoint, PHP_URL_QUERY) || parse_url($endpoint, PHP_URL_FRAGMENT)) {
        return ['ok'=>false,'message'=>'接口地址格式无效，必须是完整 HTTPS 地址且不带查询参数。'];
    }
    $url = $endpoint . '?' . http_build_query(['ac'=>'list','wd'=>$keyword,'pg'=>1,'pagesize'=>5]);
    $context = stream_context_create(['http'=>[
        'timeout'=>8,'follow_location'=>0,'ignore_errors'=>true,
        'header'=>"Accept: application/json\r\nConnection: close\r\n"
    ]]);
    $body = @file_get_contents($url, false, $context, 0, 1048577);
    $statusLine = isset($http_response_header[0]) ? $http_response_header[0] : '';
    preg_match('/^HTTP\\/\\S+\\s+(\\d+)/', $statusLine, $matches);
    $status = isset($matches[1]) ? (int)$matches[1] : 0;
    if ($body === false) return ['ok'=>false,'message'=>'服务器无法连接内容 API。请检查 DNS、TLS、出站网络及接口 IP 白名单。','http'=>$status];
    if (strlen($body) > 1048576) return ['ok'=>false,'message'=>'接口响应超过 1 MB，已拒绝读取。','http'=>$status];
    if ($status !== 200) return ['ok'=>false,'message'=>'内容 API 返回非 200 状态。请检查接口地址和服务端 IP 白名单。','http'=>$status];
    $payload = json_decode($body, true);
    if (!is_array($payload)) return ['ok'=>false,'message'=>'接口已连接，但返回内容不是有效 JSON。','http'=>$status];
    if (!isset($payload['list']) || !is_array($payload['list'])) {
        $providerMessage = isset($payload['msg']) && is_string($payload['msg']) ? mb_substr($payload['msg'],0,120,'UTF-8') : '响应中没有 AppleCMS list 数组';
        return ['ok'=>false,'message'=>'接口响应结构不符合 AppleCMS Provide API：'.$providerMessage,'http'=>$status];
    }
    $titles = [];
    foreach ($payload['list'] as $item) {
        if (is_array($item) && isset($item['vod_name']) && is_string($item['vod_name']) && trim($item['vod_name']) !== '') {
            $titles[] = mb_substr(trim(strip_tags($item['vod_name'])),0,100,'UTF-8');
        }
    }
    return ['ok'=>true,'http'=>$status,'count'=>count($payload['list']),'titles'=>array_slice($titles,0,5),'message'=>count($titles) ? '接口连通，搜索返回了有效影片。' : '接口连通，但该关键词没有返回有效影片。'];
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    checkCsrf();
    $postedEndpoint = $_POST['contentApi'] ?? '';
    $endpoint = is_string($postedEndpoint) ? trim($postedEndpoint) : '';
    // Preserve non-secret submitted values when validation fails so the form
    // does not silently revert to the previously saved configuration.
    $settings['contentApi'] = $endpoint;
    $settings['captchaEnabled'] = isset($_POST['captchaEnabled']);
    $settings['captchaProvider'] = is_string($_POST['captchaProvider'] ?? null) ? $_POST['captchaProvider'] : 'captchala';
    $postedAppKey = $_POST['captchaAppKey'] ?? $settings['captchaAppKey'];
    $settings['captchaAppKey'] = is_string($postedAppKey) ? trim($postedAppKey) : (string)$settings['captchaAppKey'];
    $postedVid = $_POST['vaptchaVid'] ?? $settings['vaptchaVid'];
    $settings['vaptchaVid'] = is_string($postedVid) ? trim($postedVid) : (string)$settings['vaptchaVid'];
    if (($_POST['action'] ?? '') === 'test') {
        $postedKeyword = $_POST['testKeyword'] ?? '庆余年';
        $keyword = is_string($postedKeyword) ? trim($postedKeyword) : '';
        if ($keyword === '' || mb_strlen($keyword, 'UTF-8') > 30) {
            $error = '测试关键词不能为空，且不能超过 30 个字符。';
        } else {
            $testResult = yscat_test_content_api($endpoint, $keyword);
            $settings['contentApi'] = $endpoint;
            $settings['testKeyword'] = $keyword;
        }
    } else {
    $provider = $_POST['captchaProvider'] ?? 'captchala';
    if (!is_string($provider)) $provider = '';
    $enabled = isset($_POST['captchaEnabled']);
    if (!filter_var($endpoint, FILTER_VALIDATE_URL) || parse_url($endpoint, PHP_URL_SCHEME) !== 'https' || parse_url($endpoint, PHP_URL_USER) || parse_url($endpoint, PHP_URL_PASS) || parse_url($endpoint, PHP_URL_QUERY) || parse_url($endpoint, PHP_URL_FRAGMENT)) {
        $error = '内容接口地址必须是完整的 HTTPS 地址，且不能包含查询参数。';
    } elseif (!in_array($provider, ['captchala', 'vaptcha'], true)) {
        $error = '请选择有效的人机验证服务。';
    } else {
        $rawAppKey = $_POST['captchaAppKey'] ?? '';
        $rawAppSecret = $_POST['captchaAppSecret'] ?? '';
        $rawVid = $_POST['vaptchaVid'] ?? '';
        $rawVkey = $_POST['vaptchaKey'] ?? '';
        $appKey = is_string($rawAppKey) ? trim($rawAppKey) : '';
        $appSecret = is_string($rawAppSecret) ? trim($rawAppSecret) : '';
        $vid = is_string($rawVid) ? trim($rawVid) : '';
        $vkey = is_string($rawVkey) ? trim($rawVkey) : '';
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
}

layout('搜索服务', function () use ($settings, $stats, $error, $testResult) {
    notice($error);
    if (isset($_GET['saved'])) echo '<p class="admin-success">搜索配置已保存。</p>';
    echo '<p class="admin-intro">搜索请求由本站服务器转发至 AppleCMS Provide API。先执行服务器端连接测试，确认当前主机能访问接口并拿到影片数据，再保存启用。验证码默认关闭。</p>';
    echo '<form class="admin-form" method="post">';
    hiddenToken();
    // Make Enter in a field save settings by default, not run the API test.
    echo '<button class="admin-default-submit" type="submit" name="action" value="save" tabindex="-1" aria-hidden="true">保存配置</button>';
    field('contentApi', '内容 API 地址', (string)$settings['contentApi'], 'url', true);
    echo '<div class="admin-section-title">真实接口连通性测试</div>';
    field('testKeyword', '测试关键词', (string)($settings['testKeyword'] ?? '庆余年'));
    echo '<button class="admin-btn" type="submit" name="action" value="test">从当前服务器实际请求 API</button>';
    if (is_array($testResult)) {
        echo '<div class="'.(!empty($testResult['ok'])?'admin-success':'admin-error').'">'.esc($testResult['message']).(!empty($testResult['http'])?'（HTTP '.(int)$testResult['http'].'）':'').'</div>';
        if (!empty($testResult['ok'])) {
            echo '<p class="admin-hint">接口返回 '.(int)$testResult['count'].' 条记录。样例：'.esc(implode('、',$testResult['titles'])).'</p>';
        }
    }
    echo '<div class="admin-section-title">人机验证</div>';
    echo '<label class="admin-check"><input type="checkbox" name="captchaEnabled" value="1"'.(!empty($settings['captchaEnabled'])?' checked':'').'> 启用搜索人机验证</label>';
    echo '<label class="admin-field">验证服务<select name="captchaProvider"><option value="captchala"'.($settings['captchaProvider']==='captchala'?' selected':'').'>CaptchaLa</option><option value="vaptcha"'.($settings['captchaProvider']==='vaptcha'?' selected':'').'>VAPTCHA</option></select></label>';
    field('captchaAppKey', 'CaptchaLa App Key', (string)$settings['captchaAppKey'], 'text');
    echo '<p class="admin-hint">'.(!empty($settings['captchaAppSecret'])?'App Secret 已保存；留空则保持原值。':'尚未配置 App Secret。').'</p>';
    field('captchaAppSecret', 'CaptchaLa App Secret（留空不修改）', '', 'password');
    field('vaptchaVid', 'VAPTCHA VID', (string)$settings['vaptchaVid']);
    echo '<p class="admin-hint">'.(!empty($settings['vaptchaKey'])?'VAPTCHA 密钥已保存；留空则保持原值。':'尚未配置 VAPTCHA 密钥。').'</p>';
    field('vaptchaKey', 'VAPTCHA 验证密钥（留空不修改）', '', 'password');
    echo '<button class="admin-btn admin-btn--primary" type="submit" name="action" value="save">保存搜索配置</button>';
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
