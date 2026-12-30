<?php
require __DIR__.'/includes/bootstrap.php';
requireAdmin();

$error = '';
$saved = yscat_store_get('app_download', []);
if (!is_array($saved)) $saved = [];
$mirrors = is_array($saved['mirrors'] ?? null) ? $saved['mirrors'] : [];
$url = is_string($saved['url'] ?? null) ? $saved['url'] : '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    checkCsrf();
    if (($_POST['action'] ?? '') === 'check') {
        $checkUrl = is_string($saved['url'] ?? null) ? $saved['url'] : '';
        if (!preg_match('~^https://github\.com/pcdbys-glitch/[^/]+/releases/(?:download/[^/]+|latest/download)/[^/?#]+\.apk(?:[?#].*)?$~iD', $checkUrl)) {
            $error = '请先保存本账号 GitHub Release APK 地址，再检测线路。';
        } else {
            $results = [];
            foreach (['direct'=>'','ghproxy'=>'https://gh-proxy.com/','ghfast'=>'https://ghfast.top/','ghproxynet'=>'https://ghproxy.net/'] as $key=>$prefix) {
                $start = microtime(true);
                $ctx = stream_context_create(['http'=>['method'=>'GET','timeout'=>5,'follow_location'=>1,'max_redirects'=>6,'ignore_errors'=>true,'header'=>"Range: bytes=0-3\\r\\nUser-Agent: YSCat-Download-Check\\r\\nConnection: close\\r\\n"]]);
                $fp = @fopen($prefix.$checkUrl, 'rb', false, $ctx);
                $headers = $fp ? stream_get_meta_data($fp)['wrapper_data'] : [];
                $status = 0;
                foreach ($headers as $h) if (preg_match('~^HTTP/\\S+ (\\d{3})~', $h, $m)) $status = (int)$m[1];
                $bytes = $fp ? fread($fp, 4) : '';
                if ($fp) fclose($fp);
                $results[$key] = ['ok'=>in_array($status,[200,206],true) && $bytes === "PK\\x03\\x04", 'status'=>$status, 'ms'=>(int)round((microtime(true)-$start)*1000)];
            }
            yscat_store_set('app_download_health',['urlHash'=>hash('sha256',$checkUrl),'checkedAt'=>time(),'results'=>$results]);
            go('app-download.php?checked=1');
        }
    }
    $posted = $_POST['url'] ?? '';
    $posted = is_string($posted) ? trim($posted) : '';
    if ($posted !== '' && (
        strlen($posted) > 4096 ||
        !filter_var($posted, FILTER_VALIDATE_URL) ||
        parse_url($posted, PHP_URL_SCHEME) !== 'https' ||
        parse_url($posted, PHP_URL_USER) ||
        parse_url($posted, PHP_URL_PASS) ||
        preg_match('/[\\r\\n\\x00-\\x1F]/', $posted)
    )) {
        $error = '下载地址必须是有效的 HTTPS URL，不能包含账号密码或控制字符。';
    } else {
        try {
            $enabled = array_values(array_intersect(['ghproxy','ghfast','ghproxynet'], is_array($_POST['mirrors'] ?? null) ? $_POST['mirrors'] : []));
            if ($enabled && !preg_match('~^https://github\.com/pcdbys-glitch/[^/]+/releases/(?:download/[^/]+|latest/download)/[^/?#]+\.apk(?:[?#].*)?$~iD', $posted)) throw new RuntimeException('镜像仅支持本账号 GitHub Release APK 直链');
            yscat_store_set('app_download', ['url'=>$posted, 'mirrors'=>$enabled, 'updatedAt'=>time()]);
            go('app-download.php?saved=1');
        } catch (Throwable $e) {
            error_log('yscat app download settings: '.$e->getMessage());
            $error = $e instanceof RuntimeException ? $e->getMessage() : '保存失败，请检查 storage/data 目录权限。';
        }
    }
}
$health = yscat_store_get('app_download_health', []);
if (!is_array($health) || ($health['urlHash'] ?? '') !== hash('sha256',$url)) $health = [];
$stats = yscat_store_get('app_download_stats', []);
if (!is_array($stats)) $stats = [];
layout('APP 下载管理', function () use ($url, $error, $stats, $mirrors, $health) {
    notice($error);
    if (isset($_GET['saved'])) echo '<p class="admin-success">APP 下载设置已保存。</p>';
    $total = (int)($stats['total'] ?? 0);
    $daily = is_array($stats['daily'] ?? null) ? $stats['daily'] : [];
    $today = (int)($daily[gmdate('Y-m-d')] ?? 0);
    echo '<div class="admin-section-title">下载入口统计</div>';
    echo '<div class="admin-intro">本站入口累计请求 <strong>'.number_format($total).'</strong> 次，今日 <strong>'.number_format($today).'</strong> 次。统计的是跳转请求，不代表 APK 实际下载完成次数。</div>';
    echo '<form method="post" class="admin-form">';
    hiddenToken();
    field('url', 'APP 下载源 HTTPS 地址', $url, 'url');
    echo '<p class="admin-hint">固定最新版本可填写 https://github.com/pcdbys-glitch/yscat-download/releases/latest/download/AppleTV.apk，发布新版本后无需手动更新。也可填写指定版本或 CDN 地址。保存为空会关闭下载入口。不要填写需要登录的网页地址。</p>';
    echo '<p class="admin-hint">默认防刷：同一 IP 每 60 秒最多请求 5 次。可到「安全与限流」调整。本站使用 302 跳转，不代理文件，因此不会让 PHP 主机承担 APK 流量；但最终源地址会被浏览器看到，不能阻止用户复制公开地址。</p>';
    echo '<div class="admin-section-title">线路检测</div>';
    echo '<form method="post" class="admin-form">';
    hiddenToken();
    echo '<input type="hidden" name="action" value="check">';
    if (!empty($health['checkedAt'])) echo '<p>上次检测：'.date('Y-m-d H:i:s',(int)$health['checkedAt']).'（服务器时间）</p>';
    foreach (['direct'=>'GitHub 原始线路','ghproxy'=>'GH-Proxy','ghfast'=>'GHFast','ghproxynet'=>'GHProxy.net'] as $key=>$label) {
        $result = $health['results'][$key] ?? null;
        $status = !$result ? '未检测' : (!empty($result['ok']) ? '可用 · '.$result['ms'].' ms' : (($result['status'] ?? 0) ? '不可用 · HTTP '.$result['status'] : '连接失败或超时'));
        echo '<p>'.htmlspecialchars($label,ENT_QUOTES,'UTF-8').'：<strong style="color:'.(!$result?'#777':(!empty($result['ok'])?'#16803d':'#c62828')).'">'.htmlspecialchars($status,ENT_QUOTES,'UTF-8').'</strong></p>';
    }
    echo '<p class="admin-hint">检测从网站服务器发起，读取 APK 文件头并验证 ZIP 签名，不下载完整文件。耗时不代表用户手机的实际速度。</p>';
    button('检测线路');
    echo '</form>';
    echo '<p>下载加速线路（仅限 pcdbys-glitch 仓库的 Release APK 直链）：</p>';
    foreach (['ghproxy'=>'GH-Proxy','ghfast'=>'GHFast','ghproxynet'=>'GHProxy.net'] as $key=>$label) echo '<label><input type="checkbox" name="mirrors[]" value="'.$key.'" '.(in_array($key,$mirrors,true)?'checked':'').'> '.htmlspecialchars($label, ENT_QUOTES, 'UTF-8').'</label><br>';
    echo '<p class="admin-hint">启用后按上方顺序跳转；原始 GitHub 直链保留。第三方镜像由独立服务运营，无法保证速度或可用性。</p>';
    button('保存下载设置');
    echo '</form>';
}, true);
