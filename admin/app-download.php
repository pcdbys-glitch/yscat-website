<?php
require __DIR__.'/includes/bootstrap.php';
requireAdmin();

$error = '';
$saved = yscat_store_get('app_download', []);
if (!is_array($saved)) $saved = [];
$mirrors = is_array($saved['mirrors'] ?? null) ? $saved['mirrors'] : [];
$url = is_string($saved['url'] ?? null) ? $saved['url'] : '';
$customMirror = is_string($saved['customMirror'] ?? null) ? $saved['customMirror'] : '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    checkCsrf();
    $posted = $_POST['url'] ?? '';
    $posted = is_string($posted) ? trim($posted) : '';
    $postedCustomMirror = $_POST['custom_mirror'] ?? '';
    $postedCustomMirror = is_string($postedCustomMirror) ? trim($postedCustomMirror) : '';
    if ($posted !== '' && (
        strlen($posted) > 4096 ||
        !filter_var($posted, FILTER_VALIDATE_URL) ||
        parse_url($posted, PHP_URL_SCHEME) !== 'https' ||
        parse_url($posted, PHP_URL_USER) ||
        parse_url($posted, PHP_URL_PASS) ||
        preg_match('/[\\r\\n\\x00-\\x1F]/', $posted)
    )) {
        $error = '下载地址必须是有效的 HTTPS URL，不能包含账号密码或控制字符。';
    } elseif ($postedCustomMirror !== '' && (
        strlen($postedCustomMirror) > 1024 ||
        !filter_var($postedCustomMirror, FILTER_VALIDATE_URL) ||
        parse_url($postedCustomMirror, PHP_URL_SCHEME) !== 'https' ||
        !parse_url($postedCustomMirror, PHP_URL_HOST) ||
        parse_url($postedCustomMirror, PHP_URL_USER) ||
        parse_url($postedCustomMirror, PHP_URL_PASS) ||
        parse_url($postedCustomMirror, PHP_URL_QUERY) ||
        parse_url($postedCustomMirror, PHP_URL_FRAGMENT) ||
        preg_match('/[\\r\\n\\x00-\\x20]/', $postedCustomMirror)
    )) {
        $error = '自定义镜像必须是有效的 HTTPS 前缀地址，不能包含账号密码、查询参数或片段。';
    } else {
        try {
            $enabled = array_values(array_intersect(['ghproxy','ghfast','ghproxynet','hkhub','custom'], is_array($_POST['mirrors'] ?? null) ? $_POST['mirrors'] : []));
            $postedCustomMirror = $postedCustomMirror !== '' ? rtrim($postedCustomMirror, '/') . '/' : '';
            if (in_array('custom', $enabled, true) && $postedCustomMirror === '') throw new RuntimeException('启用自定义镜像前，请先填写镜像前缀地址。');
            if ($enabled && !preg_match('~^https://github\\.com/pcdbys-glitch/[^/]+/releases/(?:download/[^/]+|latest/download)/[^/?#]+\\.apk(?:[?#].*)?$~iD', $posted)) throw new RuntimeException('镜像仅支持本账号 GitHub Release APK 直链');
            yscat_store_set('app_download', ['url'=>$posted, 'mirrors'=>$enabled, 'customMirror'=>$postedCustomMirror, 'updatedAt'=>time()]);
            go('app-download.php?saved=1');
        } catch (Throwable $e) {
            error_log('yscat app download settings: '.$e->getMessage());
            $error = $e instanceof RuntimeException ? $e->getMessage() : '保存失败，请检查 storage/data 目录权限。';
        }
    }
    $url = $posted;
    $customMirror = $postedCustomMirror !== '' ? rtrim($postedCustomMirror, '/') . '/' : '';
    $mirrors = array_values(array_intersect(['ghproxy','ghfast','ghproxynet','hkhub','custom'], is_array($_POST['mirrors'] ?? null) ? $_POST['mirrors'] : []));
}
$stats = yscat_store_get('app_download_stats', []);
if (!is_array($stats)) $stats = [];
layout('APP 下载管理', function () use ($url, $customMirror, $error, $stats, $mirrors) {
    notice($error);
    if (isset($_GET['saved'])) echo '<p class="admin-success">APP 下载设置已保存。</p>';
    $total = (int)($stats['total'] ?? 0);
    $daily = is_array($stats['daily'] ?? null) ? $stats['daily'] : [];
    $today = (int)($daily[gmdate('Y-m-d')] ?? 0);
    echo '<div class="admin-section-title">下载入口统计</div>';
    echo '<div class="admin-intro">本站入口累计请求 <strong>'.number_format($total).'</strong> 次，今日 <strong>'.number_format($today).'</strong> 次。统计的是跳转请求，不代表 APK 实际下载完成次数。</div>';
    echo '<form method="post" class="admin-form" id="app-download-form">';
    hiddenToken();
    field('url', 'APP 下载源 HTTPS 地址', $url, 'url');
    echo '<p class="admin-hint">固定最新版本可填写 https://github.com/pcdbys-glitch/yscat-download/releases/latest/download/AppleTV.apk，发布新版本后无需手动更新。保存为空会关闭下载入口。也可填写指定版本或 CDN 地址。</p>';
    echo '<p class="admin-hint">本站使用 302 跳转，不代理文件，因此不会让 PHP 主机承担 APK 流量。</p>';
    echo '<div class="admin-section-title">自定义镜像</div>';
    field('custom_mirror', '自定义镜像前缀 HTTPS 地址', $customMirror, 'url');
    echo '<p class="admin-hint">填写代理前缀而不是 APK 完整地址，例如 https://mirror.example.com/。系统会自动把 GitHub Release APK 直链拼接到前缀后面。</p>';
    echo '<div class="admin-section-title">镜像连通性检测</div>';
    echo '<p class="admin-hint">检测完全由当前管理员浏览器发起，目标站点直接收到管理员设备的请求，不经过本站服务器。每条线路需要手动点击检测；不会在打开页面、保存设置或用户下载时自动检测。跨域限制可能导致浏览器无法读取 HTTP 状态码，遇到这种情况会如实标记为“网络已响应，状态码不可读取”，不会误报为完全可用。</p>';
    $targets = [
        'direct' => ['label'=>'GitHub 原始线路','prefix'=>''],
        'ghproxy' => ['label'=>'GH-Proxy','prefix'=>'https://gh-proxy.com/'],
        'ghfast' => ['label'=>'GHFast','prefix'=>'https://ghfast.top/'],
        'ghproxynet' => ['label'=>'GHProxy.net','prefix'=>'https://ghproxy.net/'],
        'hkhub' => ['label'=>'香港节点（HK GH-Proxy）','prefix'=>'https://hk.gh-proxy.org/'],
        'custom' => ['label'=>'自定义镜像','prefix'=>$customMirror]
    ];
    echo '<div id="mirror-check-list">';
    foreach ($targets as $key=>$item) {
        echo '<div class="admin-mirror-check" style="display:flex;gap:10px;align-items:center;flex-wrap:wrap;margin:12px 0;padding:10px;border:1px solid #e5e7eb;border-radius:8px">';
        echo '<strong style="min-width:120px">'.htmlspecialchars($item['label'],ENT_QUOTES,'UTF-8').'</strong>';
        echo '<button type="button" class="admin-btn mirror-check-button" data-mirror="'.htmlspecialchars($key,ENT_QUOTES,'UTF-8').'">检测</button>';
        echo '<span class="mirror-check-result" data-result="'.htmlspecialchars($key,ENT_QUOTES,'UTF-8').'" aria-live="polite">未检测</span>';
        echo '</div>';
    }
    echo '</div>';
    echo '<p class="admin-hint">说明：浏览器跨域策略通常会隐藏第三方站点的 HTTP 状态码和响应内容。检测成功表示管理员当前网络已与目标地址建立请求响应，不等于已验证 APK 内容或所有用户都能访问。结果只保留在当前管理页面，不写入服务器。</p>';
    echo '<div class="admin-section-title">下载加速线路</div>';
    echo '<p>勾选需要用于用户下载的镜像：</p>';
    foreach (['ghproxy'=>'GH-Proxy','ghfast'=>'GHFast','ghproxynet'=>'GHProxy.net','hkhub'=>'香港节点（HK GH-Proxy）','custom'=>'自定义镜像'] as $key=>$label) echo '<label><input type="checkbox" name="mirrors[]" value="'.$key.'" '.(in_array($key,$mirrors,true)?'checked':'').'> '.htmlspecialchars($label, ENT_QUOTES, 'UTF-8').'</label><br>';
    echo '<p class="admin-hint">多个镜像同时勾选时，只使用优先级最高的已启用线路：GH-Proxy → GHFast → GHProxy.net → 香港节点 → 自定义镜像；不会同时请求，也不会自动测速择优。GitHub 原始地址保留为兜底。</p>';
    button('保存下载设置');
    echo '</form>';
    ?>
    <script>
    (() => {
      const form = document.getElementById('app-download-form');
      if (!form) return;
      const urlInput = form.querySelector('input[name="url"]');
      const buttons = [...form.querySelectorAll('.mirror-check-button')];
      const endpoints = {
        direct: '',
        ghproxy: 'https://gh-proxy.com/',
        ghfast: 'https://ghfast.top/',
        ghproxynet: 'https://ghproxy.net/',
        hkhub: 'https://hk.gh-proxy.org/',
        custom: ''
      };
      const customMirrorInput = form.querySelector('input[name="custom_mirror"]');
      const results = [...form.querySelectorAll('.mirror-check-result')];
      const resetResults = () => results.forEach(el => { el.textContent = '未检测'; el.removeAttribute('data-state'); });
      urlInput.addEventListener('input', resetResults);
      const isValidApkUrl = value =>
        /^https:\/\/github\.com\/pcdbys-glitch\/[^/]+\/releases\/(?:download\/[^/]+|latest\/download)\/[^/?#]+\.apk(?:[?#].*)?$/i.test(value);
      buttons.forEach(button => button.addEventListener('click', async () => {
        const key = button.dataset.mirror;
        const result = form.querySelector('[data-result="' + key + '"]');
        const source = urlInput.value.trim();
        if (!isValidApkUrl(source)) {
          result.textContent = '请填写有效的本账号 GitHub Release APK 直链';
          result.dataset.state = 'error';
          return;
        }
        const prefix = key === 'custom' ? (customMirrorInput.value.trim().replace(/\/+$/, '') + '/') : endpoints[key];
        if (key === 'custom') {
          let validCustom = false;
          try { const parsed = new URL(prefix); validCustom = parsed.protocol === 'https:' && !!parsed.hostname && prefix.endsWith('/'); } catch (_) {}
          if (!validCustom) { result.textContent = '请先填写有效的自定义 HTTPS 镜像前缀'; result.dataset.state = 'error'; return; }
        }
        const target = prefix + source;
        buttons.forEach(b => { b.disabled = true; });
        result.textContent = '正在从管理员设备检测…';
        result.dataset.state = 'checking';
        const started = performance.now();
        const controller = new AbortController();
        const timeout = setTimeout(() => controller.abort(), 12000);
        try {
          let response;
          let ttfb;
          let transferred = 0;
          let speed = '';
          try {
            response = await fetch(target, {
              method: 'GET',
              mode: 'cors',
              credentials: 'omit',
              redirect: 'follow',
              cache: 'no-store',
              headers: {'Range': 'bytes=0-1048575'},
              signal: controller.signal
            });
            ttfb = Math.round(performance.now() - started);
            if (!response.ok && response.status !== 206) {
              result.textContent = 'HTTP ' + response.status + ' · 首响应 ' + ttfb + ' ms';
              result.dataset.state = 'error';
              return;
            }
            if (response.body) {
              const reader = response.body.getReader();
              const bodyStarted = performance.now();
              while (transferred < 1048576) {
                const part = await reader.read();
                if (part.done) break;
                transferred += part.value.byteLength;
                if (transferred >= 1048576) { await reader.cancel(); break; }
              }
              const seconds = Math.max((performance.now() - bodyStarted) / 1000, 0.001);
              if (transferred > 0) speed = ' · 传输约 ' + (transferred / 1048576 / seconds).toFixed(2) + ' MB/s';
            }
            result.textContent = '可访问 · HTTP ' + response.status + ' · 首响应 ' + ttfb + ' ms' + speed;
            result.dataset.state = 'ok';
          } catch (corsError) {
            if (corsError && corsError.name === 'AbortError') throw corsError;
            const fallbackStarted = performance.now();
            response = await fetch(target, {
              method: 'GET',
              mode: 'no-cors',
              credentials: 'omit',
              redirect: 'follow',
              cache: 'no-store',
              headers: {'Range': 'bytes=0-0'},
              signal: controller.signal
            });
            ttfb = Math.round(performance.now() - fallbackStarted);
            result.textContent = '网络已响应（状态码/测速受跨域限制）· 首响应约 ' + ttfb + ' ms';
            result.dataset.state = 'reachable';
          }
        } catch (error) {
          result.textContent = error && error.name === 'AbortError' ? '检测超时（12 秒）' : '连接失败或被浏览器网络策略拦截';
          result.dataset.state = 'error';
        } finally {
          clearTimeout(timeout);
          buttons.forEach(b => { b.disabled = false; });
        }
      }));
    })();
    </script>
    <?php
}, true);
