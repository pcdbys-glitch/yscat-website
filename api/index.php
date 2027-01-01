<?php
declare(strict_types=1);

// Keep PHP warnings and partial output out of JSON responses.
ob_start();
ini_set('display_errors', '0');
ini_set('log_errors', '1');
set_error_handler(static function (int $severity, string $message, string $file, int $line): bool {
    if (!(error_reporting() & $severity)) return false;
    throw new ErrorException($message, 0, $severity, $file, $line);
});
register_shutdown_function(static function (): void {
    $error = error_get_last();
    if ($error === null || !in_array($error['type'], [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR, E_USER_ERROR], true)) return;
    error_log('yscat fatal: ' . $error['message']);
    if (ob_get_level()) ob_clean();
    if (!headers_sent()) {
        http_response_code(500);
        header('Content-Type: application/json; charset=utf-8');
    }
    echo '{"error":"internal_error"}';
});

// API entry point. Persistent state is stored in storage/data/state.php.
require_once __DIR__ . '/../admin/includes/file-store.php';
require_once __DIR__ . '/../admin/includes/movie-stats.php';
require_once __DIR__ . '/../admin/includes/home-settings.php';
require_once __DIR__ . '/poster-url.php';
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');

function reply(int $status, array $body): void {
    if (ob_get_level()) ob_clean();
    http_response_code($status);
    echo json_encode($body, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}
function body(): array {
    if ((int)($_SERVER['CONTENT_LENGTH'] ?? 0) > 32768) reply(413, ['error' => 'too_large']);
    $raw = file_get_contents('php://input', false, null, 0, 32769);
    if (strlen($raw) > 32768) reply(413, ['error' => 'too_large']);
    try { $data = json_decode($raw, true, 16); }
    catch (JsonException $e) { reply(400, ['error' => 'invalid_json']); }
    if (!is_array($data)) reply(400, ['error' => 'invalid_json']);
    return $data;
}
function requireMethod(string $method): void {
    if ($_SERVER['REQUEST_METHOD'] !== $method) reply(405, ['error' => 'method_not_allowed']);
}
function csrf(): void {
    $token = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
    if (!isset($_SESSION['csrf']) || !is_string($token) || !hash_equals($_SESSION['csrf'], $token))
        reply(403, ['error' => 'csrf_failed']);
}
function auth(): void {
    if (empty($_SESSION['admin']) || time() - (int)($_SESSION['last_seen'] ?? 0) > 1800) {
        unset($_SESSION['admin'], $_SESSION['last_seen']);
        reply(401, ['error' => 'unauthorized']);
    }
    $_SESSION['last_seen'] = time();
}
function token(): string {
    if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(32)); return $_SESSION['csrf'];
}

function yscat_search_settings(): array {
    $saved = yscat_store_get('search', []);
    if (!is_array($saved)) $saved = [];
    return array_merge([
        'contentApi' => ((getenv('YSCAT_CONTENT_API') !== false && getenv('YSCAT_CONTENT_API') !== '') ? getenv('YSCAT_CONTENT_API') : 'https://ysmao.cc/api.php/provide/vod/'),
        'captchaEnabled' => false,
        'captchaProvider' => 'captchala',
        'captchaAppKey' => '',
        'captchaAppSecret' => '',
        'vaptchaVid' => '',
        'vaptchaKey' => ''
    ], $saved);
}

function verifySearchCaptcha(array $captcha): void {
    $settings = yscat_search_settings();
    if (empty($settings['captchaEnabled'])) return;
    $provider = $settings['captchaProvider'] ?? '';
    if ($provider === 'vaptcha') {
        if (($captcha['provider'] ?? '') !== 'vaptcha' || !is_array($captcha['proof'] ?? null)) reply(403,['error'=>'verification_required']);
        $proof=$captcha['proof'];
        foreach (['token'=>4096,'knock'=>1024,'dfu'=>1024,'ip'=>64] as $field=>$limit) {
            if (!isset($proof[$field]) || !is_string($proof[$field]) || strlen($proof[$field])>$limit || ($field!=='dfu' && $proof[$field]==='')) reply(403,['error'=>'verification_required']);
        }
        if (!filter_var($proof['ip'],FILTER_VALIDATE_IP)) reply(403,['error'=>'verification_required']);
        $vid=(string)($settings['vaptchaVid'] ?? ''); $vkey=(string)($settings['vaptchaKey'] ?? '');
        if ($vid === '' || $vkey === '') reply(503,['error'=>'verification_not_configured']);
        // VAPTCHA V4: the official token lifetime is 30 seconds.
        // Verify the SDK snapshot locally within that window; the remote
        // endpoint is retained for snapshots that cannot be verified locally.
        $parts = explode('.', $proof['token']);
        $valid = false;
        if (count($parts) === 3 && ctype_digit($parts[0]) &&
            preg_match('/^[A-Za-z0-9_-]{1,128}$/D', $parts[1]) &&
            preg_match('/^[a-f0-9]{64}$/D', $parts[2])) {
            $age = time() - (int)$parts[0];
            if ($age >= -3 && $age <= 30) {
                $signature = hash_hmac('sha256', $parts[0].'.'.$proof['ip'].'.'.$proof['dfu'].'.'.$proof['knock'], $vkey);
                $valid = hash_equals($signature, $parts[2]);
            }
        }
        // Reserve before the remote call too, so concurrent requests cannot
        // redeem the same ticket. Never log the token or the secret.
        if (!yscat_store_consume_once('captcha', hash('sha256', $proof['token']), 35)) {
            reply(403, ['error'=>'verification_failed']);
        }
        if (!$valid) {
            $payload = json_encode([
                'vid'=>$vid, 'vkey'=>$vkey, 'token'=>$proof['token'],
                'knock'=>$proof['knock'], 'dfu'=>$proof['dfu'], 'ip'=>$proof['ip']
            ]);
            $context = stream_context_create(['http'=>[
                'method'=>'POST', 'timeout'=>8, 'follow_location'=>0, 'ignore_errors'=>true,
                'header'=>"Content-Type: application/json\r\nAccept: application/json\r\nConnection: close\r\n",
                'content'=>$payload
            ]]);
            $response = @file_get_contents('https://v41.vaptcha.com/api/verify', false, $context, 0, 65537);
            if ($response === false || strlen($response)>65536 ||
                !preg_match('/^HTTP\/\S+ 200\b/', $http_response_header[0]??'')) {
                reply(503, ['error'=>'verification_unavailable']);
            }
            $result = json_decode($response, true);
            if (!is_array($result) || !isset($result['data']) || !is_array($result['data'])) {
                reply(503, ['error'=>'verification_unavailable']);
            }
            if (($result['code']??null)!==0 || ($result['data']['code']??null)!==0 ||
                ($result['data']['result']??null)!==true ||
                (isset($result['data']['vid']) && $result['data']['vid'] !== $vid)) {
                reply(403, ['error'=>'verification_failed']);
            }
        }
        return;
    }
    if ($provider !== 'captchala') reply(503,['error'=>'verification_not_configured']);
    if (($captcha['provider'] ?? '') !== 'captchala') reply(403,['error'=>'verification_required']);
    $ticket = $captcha['token'] ?? '';
    if (!is_string($ticket) || !preg_match('/^pt_[A-Za-z0-9_-]{8,2045}$/D', $ticket)) reply(403,['error'=>'verification_required']);
    $key = (string)($settings['captchaAppKey'] ?? '');
    $secret = (string)($settings['captchaAppSecret'] ?? '');
    if ($key === '' || $secret === '') reply(503, ['error'=>'verification_not_configured']);
    if (strpos($key, "\r") !== false || strpos($key, "\n") !== false || strpos($secret, "\r") !== false || strpos($secret, "\n") !== false) reply(503, ['error'=>'invalid_captcha_config']);
    $payload = json_encode(['pass_token'=>$ticket, 'expected_action'=>'search']);
    $context = stream_context_create(['http'=>[
        'method'=>'POST','timeout'=>5,'follow_location'=>0,'ignore_errors'=>true,
        'header'=>"Content-Type: application/json\r\nX-App-Key: ".$key."\r\nX-App-Secret: ".$secret."\r\nConnection: close\r\n",
        'content'=>$payload
    ]]);
    $response = @file_get_contents('https://verify.captcha.la/v1/validate', false, $context, 0, 65537);
    if ($response === false || strlen($response)>65536 || !preg_match('/^HTTP\/\S+ 200\b/', $http_response_header[0]??'')) reply(503, ['error'=>'verification_unavailable']);
    $result = json_decode($response,true);
    if (($result['code']??null)!==0 || ($result['data']['valid']??null)!==true || !empty($result['data']['test']) || ($result['data']['action']??null)!=='search') reply(403, ['error'=>'verification_failed']);
}

try {
    $route = $_GET['route'] ?? '';
    if (!is_string($route)) reply(400, ['error'=>'invalid_route']);
    if ($route === 'app/download') {
        requireMethod('GET');
        $source = yscat_store_get('app_download', []);
        $url = is_array($source) && is_string($source['url'] ?? null) ? trim($source['url']) : '';
        if ($url === '' || !filter_var($url, FILTER_VALIDATE_URL) || parse_url($url, PHP_URL_SCHEME) !== 'https' || parse_url($url, PHP_URL_USER) || parse_url($url, PHP_URL_PASS)) {
            reply(503, ['error'=>'app_download_unavailable','message'=>'APP 下载地址尚未配置，请稍后再试。']);
        }
        $mirrors = ['ghproxy'=>'https://gh-proxy.com/', 'ghfast'=>'https://ghfast.top/', 'ghproxynet'=>'https://ghproxy.net/', 'hkhub'=>'https://hk.gh-proxy.org/'];
        $customPrefix = is_array($source) && is_string($source['customMirror'] ?? null) ? trim($source['customMirror']) : '';
        if ($customPrefix !== '' && filter_var($customPrefix, FILTER_VALIDATE_URL) && parse_url($customPrefix, PHP_URL_SCHEME) === 'https' && !parse_url($customPrefix, PHP_URL_USER) && !parse_url($customPrefix, PHP_URL_PASS) && !parse_url($customPrefix, PHP_URL_QUERY) && !parse_url($customPrefix, PHP_URL_FRAGMENT)) {
            $mirrors['custom'] = rtrim($customPrefix, '/') . '/';
        }
        $enabled = is_array($source['mirrors'] ?? null) ? $source['mirrors'] : [];
        $line = $_GET['line'] ?? ($enabled[0] ?? 'direct');
        if (!is_string($line)) $line = 'direct';
        $githubApk = (bool)preg_match('~^https://github\.com/pcdbys-glitch/[^/]+/releases/(?:download/[^/]+|latest/download)/[^/?#]+\.apk(?:[?#].*)?$~iD', $url);
        if ($line !== 'direct' && $githubApk && isset($mirrors[$line]) && in_array($line, $enabled, true)) $url = $mirrors[$line].$url;
        // Trust only the direct peer address. Never accept arbitrary X-Forwarded-For
        // values here: clients can forge them and bypass IP-based throttling.
        $ip = (string)($_SERVER['REMOTE_ADDR'] ?? 'unknown');
        $identity = hash('sha256', $ip);
        if (!yscat_api_rate_limit('app-download', $identity)) {
            header('Retry-After: 60');
            reply(429, ['error'=>'rate_limited','message'=>'下载请求过于频繁，请稍后再试。']);
        }
        yscat_store_update(static function (&$state): void {
            $stats = is_array($state['app_download_stats'] ?? null) ? $state['app_download_stats'] : [];
            $stats['total'] = (int)($stats['total'] ?? 0) + 1;
            $today = gmdate('Y-m-d');
            $daily = is_array($stats['daily'] ?? null) ? $stats['daily'] : [];
            $daily[$today] = (int)($daily[$today] ?? 0) + 1;
            $stats['daily'] = array_slice($daily, -30, null, true);
            $stats['updatedAt'] = time();
            $state['app_download_stats'] = $stats;
        });
        if (ob_get_level()) ob_clean();
        header('Cache-Control: no-store, private');
        header('Referrer-Policy: no-referrer');
        header('X-Robots-Tag: noindex, nofollow');
        header('Location: ' . $url, true, 302);
        exit;
    }
    if (PHP_VERSION_ID < 70200) reply(503, ['error'=>'php_version_unsupported']);
    try {
        yscat_store_paths();
    } catch (Throwable $storageError) {
        error_log('yscat storage unavailable: ' . $storageError->getMessage());
        reply(503, ['error'=>'storage_unavailable']);
    }

    // Public routes do not use a PHP session. Avoid holding a session lock
    // while a search/detail request waits for the upstream content provider.
    $sessionRoutes = ['install/status','install','session','login','logout','admin/search','admin/config'];
    if (in_array($route, $sessionRoutes, true)) {
        $secure = !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';
        session_set_cookie_params(0, '/; samesite=Strict', '', $secure, true);
        session_start();
    }
    if ($route === 'install/status') {
        requireMethod('GET');
        $configured = (bool)yscat_store_credentials();
        reply(200,['installed'=>(bool)$configured,'installable'=>($configured ? false : yscat_install_key() !== ''),'csrf'=>token()]);
    }
    if ($route === 'install') {
        requireMethod('POST'); csrf();
        $data=body();
        if (yscat_store_credentials()) reply(409,['error'=>'already_installed']);
        $expectedKey=yscat_install_key();
        if ($expectedKey === '') reply(503,['error'=>'install_locked']);
        $providedKey=$data['installKey']??null;
        if (!is_string($providedKey) || !hash_equals($expectedKey,$providedKey)) reply(403,['error'=>'install_key_invalid']);
        $user=$data['username']??null; $pass=$data['password']??null;
        if (!is_string($user) || !preg_match('/^[A-Za-z0-9_.-]{4,32}$/D',$user) || !is_string($pass) || strlen($pass)<12 || strlen($pass)>72)
            reply(422,['error'=>'invalid_install_credentials']);
        $hash=password_hash($pass,PASSWORD_DEFAULT);
        if (!yscat_store_install($user,$hash)) reply(409,['error'=>'already_installed']);
        unset($_SESSION['csrf']);
        reply(201,['installed'=>true,'csrf'=>token()]);
    }
    if ($route === 'search/config') {
        requireMethod('GET');
        $settings = yscat_search_settings();
        if (empty($settings['captchaEnabled'])) reply(200,['enabled'=>false]);
        if (($settings['captchaProvider'] ?? '') === 'vaptcha') {
            $vid = (string)($settings['vaptchaVid'] ?? '');
            if ($vid === '') reply(503,['error'=>'verification_not_configured']);
            reply(200,['enabled'=>true,'provider'=>'vaptcha','vaptcha'=>['vid'=>$vid,'lang'=>'zh-CN']]);
        }
        if (($settings['captchaProvider'] ?? '') !== 'captchala') reply(503,['error'=>'verification_not_configured']);
        $appKey = (string)($settings['captchaAppKey'] ?? '');
        if ($appKey === '' || empty($settings['captchaAppSecret'])) reply(503,['error'=>'verification_not_configured']);
        reply(200,['enabled'=>true,'provider'=>'captchala','captchala'=>['appKey'=>$appKey,'product'=>'popup','action'=>'search','lang'=>'zh-CN']]);
    }
    if ($route === 'session') {
        requireMethod('GET');
        if (!empty($_SESSION['admin']) && time() - (int)($_SESSION['last_seen'] ?? 0) > 1800) {
            unset($_SESSION['admin'], $_SESSION['last_seen']);
        }
        reply(200, ['authenticated'=>!empty($_SESSION['admin']), 'csrf'=>token()]);
    }
    if ($route === 'login') {
        requireMethod('POST'); csrf();
        $credentials=yscat_store_credentials();
        if (!$credentials) reply(503,['error'=>'not_configured']);
        [$adminUser,$adminHash]=$credentials;
        if (!preg_match('/^\$(2[aby]|argon2id|argon2i)\$/', $adminHash)) reply(503, ['error'=>'invalid_password_hash']);
        $data = body();
        $user = $data['username'] ?? '';
        $pass = $data['password'] ?? '';
        if (!is_string($user) || !is_string($pass) || strlen($user)>128 || strlen($pass)>1024)
            reply(400, ['error'=>'invalid_input']);
        $ip = hash('sha256', $_SERVER['REMOTE_ADDR'] ?? 'unknown');
        $now = time();
        if (!yscat_api_rate_limit('api-login', $ip)) reply(429,['error'=>'rate_limited']);
        if (!hash_equals($adminUser,$user) || !password_verify($pass,$adminHash)) {
            usleep(200000);
            reply(401, ['error'=>'invalid_credentials']);
        }
        session_regenerate_id(true);
        $_SESSION['admin'] = true;
        $_SESSION['last_seen'] = $now;
        unset($_SESSION['csrf']);
        reply(200, ['csrf'=>token()]);
    }
    if ($route === 'logout') {
        requireMethod('POST'); auth(); csrf();
        $_SESSION = [];
        session_regenerate_id(true);
        reply(200, ['ok'=>true, 'csrf'=>token()]);
    }
    if ($route === 'search') {
        requireMethod('POST');
        $data = body();
        $kw = $data['q'] ?? '';
        if (!is_string($kw)) reply(400,['error'=>'invalid_keyword']);
        $kw = trim(preg_replace('/[\\x00-\\x1F\\x7F]/u','',$kw) ?? '');
        if ($kw === '' || mb_strlen($kw, 'UTF-8') > 30) reply(400,['error'=>'invalid_keyword']);
        $searchSettings = yscat_search_settings();
        // Rate-limit every search attempt before rule matching and audit writes,
        // so repeated blocked terms cannot flood persistent security logs.
        $ip = hash('sha256', $_SERVER['REMOTE_ADDR'] ?? 'unknown');
        if (!yscat_api_rate_limit('search', $ip)) reply(429,['error'=>'rate_limited']);
        $blockRule = yscat_search_block_match_detail($kw, $searchSettings);
        $domainBlocked = $blockRule === null && !empty($searchSettings['blockDomains']) &&
            (preg_match('/(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\\.)+(?:xn--[a-z0-9-]{2,59}|[a-z]{2,63})(?![a-z0-9-])/iu', yscat_search_block_normalize($kw)) === 1 ||
             preg_match('/(?<![0-9])(?:[0-9]{1,3}\\.){3}[0-9]{1,3}(?![0-9])/u', yscat_search_block_normalize($kw)) === 1);
        if ($blockRule !== null || $domainBlocked) {
            $remoteIp = (string)($_SERVER['REMOTE_ADDR'] ?? 'unknown');
            $entry = [
                'time'=>time(),
                'ip_hash'=>hash('sha256', $remoteIp),
                'keyword'=>mb_substr($kw, 0, 30, 'UTF-8'),
                'category'=>$blockRule['category'] ?? 'domain',
                'severity'=>$blockRule['severity'] ?? 'medium',
                'source'=>$blockRule['source'] ?? 'domain',
                'term'=>$blockRule['term'] ?? 'domain_or_ip'
            ];
            try {
                yscat_store_update(static function (&$state) use ($entry): void {
                    $logs = is_array($state['security_block_logs'] ?? null) ? $state['security_block_logs'] : [];
                    $logs[] = $entry;
                    if (count($logs) > 500) $logs = array_slice($logs, -500);
                    $state['security_block_logs'] = $logs;
                    $stats = is_array($state['security_block_stats'] ?? null) ? $state['security_block_stats'] : [];
                    $stats['total'] = (int)($stats['total'] ?? 0) + 1;
                    $category = (string)$entry['category'];
                    $categories = is_array($stats['categories'] ?? null) ? $stats['categories'] : [];
                    $categories[$category] = (int)($categories[$category] ?? 0) + 1;
                    $stats['categories'] = $categories;
                    $stats['updated_at'] = $entry['time'];
                    $state['security_block_stats'] = $stats;
                });
            } catch (Throwable $logError) {
                error_log('yscat security block log: '.$logError->getMessage());
            }
            reply(403,['error'=>'search_blocked','message'=>'该关键词不允许搜索。']);
        }
        // Verification is optional by default and enforced server-side when enabled.
        // A browser-supplied token is not proof of verification.
        verifySearchCaptcha(is_array($data['captcha'] ?? null) ? $data['captcha'] : []);
        $endpoint = trim((string)($searchSettings['contentApi'] ?? ''));
        if ($endpoint === '') reply(503,['error'=>'content_not_configured']);
        $url=filter_var($endpoint,FILTER_VALIDATE_URL);
        $scheme = $url ? parse_url($url, PHP_URL_SCHEME) : '';
        $host = $url ? strtolower((string)parse_url($url, PHP_URL_HOST)) : '';
        $localHttp = $scheme === 'http' && in_array($host, ['127.0.0.1','localhost','::1'], true);
        if (!$url || ($scheme !== 'https' && !$localHttp) || parse_url($url,PHP_URL_USER) || parse_url($url,PHP_URL_PASS) || parse_url($url,PHP_URL_QUERY) || parse_url($url,PHP_URL_FRAGMENT)) reply(503,['error'=>'invalid_content_endpoint']);
        $context=stream_context_create(['http'=>['timeout'=>5,'follow_location'=>0,'ignore_errors'=>true,'header'=>"Accept: application/json\r\nConnection: close\r\n"]]);
        $upstream=@file_get_contents($url.'?'.http_build_query(['ac'=>'detail','wd'=>$kw,'pg'=>1,'pagesize'=>30]),false,$context,0,1048577);
        if ($upstream===false || strlen($upstream)>1048576 || !preg_match('/^HTTP\\/\\S+ 200\\b/',$http_response_header[0]??'')) reply(502,['error'=>'content_unavailable']);
        $payload=json_decode($upstream,true);
        if (!is_array($payload) || !isset($payload['list']) || !is_array($payload['list'])) reply(502,['error'=>'invalid_content_response']);
        $items=[];
        foreach (array_slice($payload['list'],0,30) as $vod) {
            if (!is_array($vod)) continue;
            $id=(string)($vod['vod_id']??'');
            $title=$vod['vod_name']??'';
            if (!preg_match('/^[1-9][0-9]{0,15}$/D',$id) || !is_string($title) || trim($title)==='') continue;
            $clean=static function($v,$limit) { return is_string($v) ? mb_substr(trim(strip_tags($v)),0,$limit,'UTF-8') : ''; };
            $items[]=['id'=>$id,'title'=>$clean($title,200),'pic'=>yscat_poster_url($vod['vod_pic']??'', $endpoint),'rate'=>$clean((string)(($vod['vod_douban_score']??'')?:($vod['vod_score']??'')),20),'cast'=>$clean($vod['vod_actor']??'',500),'desc'=>$clean($vod['vod_content']??$vod['vod_blurb']??'',3000)];
        }
        if (count($items) > 0) {
            $items = yscat_store_update(static function (&$state) use ($kw, $items, $searchSettings): array {
                $currentSearchSettings = is_array($state['search'] ?? null) ? $state['search'] : [];
                if (yscat_search_block_match($kw, $currentSearchSettings)) return [];
                $excluded = is_array($state['movie_exclusions'] ?? null) ? $state['movie_exclusions'] : [];
                $items = array_values(array_filter($items, static function ($item) use ($excluded) { return !isset($excluded[(string)$item['id']]); }));
                if (!$items) return [];
                $catalog = $state['movie_catalog'] ?? [];
                if (!is_array($catalog)) $catalog = [];
                foreach ($items as $item) $catalog[(string)$item['id']] = $item;
                if (count($catalog) > 5000) $catalog = array_slice($catalog, -4000, null, true);
                $state['movie_catalog'] = $catalog;
                if (!isset($state['search_stats']) || !is_array($state['search_stats'])) $state['search_stats'] = [];
                $entry = $state['search_stats'][$kw] ?? ['count'=>0,'last_at'=>0];
                if (!is_array($entry)) $entry = ['count'=>0,'last_at'=>0];
                $entry['count'] = (int)($entry['count'] ?? 0) + 1;
                $entry['last_at'] = time();
                $state['search_stats'][$kw] = $entry;
                if (count($state['search_stats']) > 5000) $state['search_stats'] = array_slice($state['search_stats'], -4000, null, true);
                return $items;
            });
        }
        // Empty or fully excluded results are not handed off to a results page.
        // This also avoids creating useless empty sessions for failed title lookups.
        if (!$items) reply(200, ['items'=>[]]);

        // Store completed results only after the upstream request has finished.
        $secure = !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';
        session_set_cookie_params(0, '/; samesite=Strict', '', $secure, true);
        session_start();
        $handoff = bin2hex(random_bytes(24));
        $_SESSION['search_handoffs'] = array_filter($_SESSION['search_handoffs'] ?? [], static function ($entry) {
            return is_array($entry) && (int)($entry['time'] ?? 0) > time() - 600;
        });
        if (count($_SESSION['search_handoffs']) >= 5) array_shift($_SESSION['search_handoffs']);
        $_SESSION['search_handoffs'][$handoff] = ['keyword'=>$kw,'items'=>$items,'time'=>time()];
        session_write_close();
        reply(200,['items'=>$items,'handoff'=>$handoff]);
    }
    // Random recommendations are selected only from verified catalogue records.
    if ($route === 'recommend') {
        requireMethod('GET');
        $ip=hash('sha256', $_SERVER['REMOTE_ADDR'] ?? 'unknown');
        if (!yscat_api_rate_limit('recommend',$ip)) reply(429,['error'=>'rate_limited']);
        $home = yscat_home_settings();
        if (!$home['recommendEnabled']) reply(200, ['items'=>[], 'total'=>0]);
        $catalog = yscat_store_get('movie_catalog', []);
        if (!is_array($catalog)) $catalog = [];
        $candidates = [];
        $seenIds = [];
        $seenTitles = [];
        $excluded = yscat_movie_exclusions();
        foreach ($catalog as $catalogId => $item) {
            if (isset($excluded[(string)$catalogId])) continue;
            if (!is_array($item)) continue;
            $id = (string)$catalogId;
            $itemId = (string)($item['id'] ?? '');
            // The catalogue key and the record ID must both exist and match exactly.
            if (!preg_match('/^[1-9][0-9]{0,15}$/D', $id) || $itemId !== $id || isset($seenIds[$id])) continue;
            $title = trim((string)($item['title'] ?? ''));
            if ($title === '') continue;
            $normalizedTitle = mb_strtolower($title, 'UTF-8');
            $normalizedTitle = preg_replace('/[\\s\\p{P}\\p{S}]+/u', '', $normalizedTitle) ?? $normalizedTitle;
            if ($normalizedTitle === '' || isset($seenTitles[$normalizedTitle])) continue;
            $seenIds[$id] = true;
            $seenTitles[$normalizedTitle] = true;
            $pic = isset($item['pic']) && is_string($item['pic']) ? $item['pic'] : '';
            $candidates[] = ['id'=>$id, 'title'=>$title, 'pic'=>$pic];
        }
        if (count($candidates) > 1) shuffle($candidates);
        reply(200, ['items'=>array_slice($candidates, 0, $home['recommendCount']), 'total'=>count($candidates)]);
    }

    // Global movie click ranking. Only IDs previously returned by the content API are accepted.
    if ($route === 'hot') {
        requireMethod('GET');
        $ip=hash('sha256', $_SERVER['REMOTE_ADDR'] ?? 'unknown');
        if (!yscat_api_rate_limit('hot',$ip)) reply(429,['error'=>'rate_limited']);
        $home = yscat_home_settings();
        if (!$home['hotEnabled']) reply(200, ['items'=>[]]);
        $stats = yscat_store_get('movie_clicks', []);
        $catalog = yscat_store_get('movie_catalog', []);
        if (!is_array($stats)) $stats = [];
        if (!is_array($catalog)) $catalog = [];
        $now = time();
        $excluded = yscat_movie_exclusions();
        foreach ($stats as $id => $entry) {
            if (isset($excluded[(string)$id])) { unset($stats[$id]); continue; }
            if (!is_array($entry) || !isset($catalog[$id])) { unset($stats[$id]); continue; }
            $window = yscat_click_window($entry, $now);
            if ($window['count'] < 1) { unset($stats[$id]); continue; }
            $stats[$id]['window'] = $window;
        }
        uasort($stats, static function ($a, $b) {
            $count = $b['window']['count'] <=> $a['window']['count'];
            return $count ?: ($b['window']['last_at'] <=> $a['window']['last_at']);
        });
        $items = [];
        $seenIds = [];
        $seenTitles = [];
        foreach ($stats as $id => $stat) {
            $id = (string)$id;
            if ($id === '' || isset($seenIds[$id])) continue;
            $item = $catalog[$id] ?? null;
            if (!is_array($item)) continue;
            $title = trim((string)($item['title'] ?? ''));
            if ($title === '') continue;
            // 仅合并规范化后完全相同的标题，保留热度排序中最靠前的一条。
            $normalizedTitle = mb_strtolower($title, 'UTF-8');
            $normalizedTitle = preg_replace('/[\s\p{P}\p{S}]+/u', '', $normalizedTitle) ?? $normalizedTitle;
            if ($normalizedTitle === '' || isset($seenTitles[$normalizedTitle])) continue;
            $seenIds[$id] = true;
            $seenTitles[$normalizedTitle] = true;
            $item['id'] = $id;
            $items[] = $item;
            if (count($items) >= $home['hotCount']) break;
        }
        reply(200, ['items'=>$items]);
    }
    if ($route === 'movie-click') {
        requireMethod('POST');
        $data = body();
        $id = $data['id'] ?? '';
        if (!is_string($id) || !preg_match('/^[1-9][0-9]{0,15}$/D', $id)) reply(400,['error'=>'invalid_id']);
        $ip = hash('sha256', $_SERVER['REMOTE_ADDR'] ?? 'unknown');
        if (!yscat_api_rate_limit('movie-click', $ip)) reply(429,['error'=>'rate_limited']);
        $dedupeSeconds=yscat_limit_settings()['dedupeSeconds'];
        $recorded = yscat_store_update(static function (&$state) use ($id, $ip, $dedupeSeconds): int {
            if (isset($state['movie_exclusions'][$id]) || !isset($state['movie_catalog'][$id])) return 0;
            $now = time();
            if (!yscat_click_deduplicate($state, $id, $ip, $now, $dedupeSeconds)) return 2;
            $stats = $state['movie_clicks'] ?? [];
            if (!is_array($stats)) $stats = [];
            $entry = $stats[$id] ?? ['count'=>0,'last_at'=>0];
            $entry = yscat_click_record($entry, $now);
            $entry['item'] = $state['movie_catalog'][$id];
            $stats[$id] = $entry;
            if (count($stats) > 5000) {
                uasort($stats, static function ($a, $b) { return (int)($b['last_at'] ?? 0) <=> (int)($a['last_at'] ?? 0); });
                $stats = array_slice($stats, 0, 4000, true);
            }
            $state['movie_clicks'] = $stats;
            return 1;
        });
        if ($recorded === 0) reply(404,['error'=>'unknown_movie']);
        reply(200,['ok'=>true, 'counted'=>$recorded === 1]);
    }
    if ($route === 'related') {
        requireMethod('GET');
        $id = $_GET['id'] ?? '';
        if (!is_string($id) || !preg_match('/^[1-9][0-9]{0,15}$/D', $id)) reply(400,['error'=>'invalid_id']);
        $endpoint = trim((string)(yscat_search_settings()['contentApi'] ?? ''));
        $url = filter_var($endpoint, FILTER_VALIDATE_URL);
        $scheme = $url ? parse_url($url, PHP_URL_SCHEME) : '';
        $host = $url ? strtolower((string)parse_url($url, PHP_URL_HOST)) : '';
        if (!$url || ($scheme !== 'https' && !($scheme === 'http' && in_array($host, ['127.0.0.1','localhost','::1'], true))) || parse_url($url, PHP_URL_USER) || parse_url($url, PHP_URL_PASS) || parse_url($url, PHP_URL_QUERY) || parse_url($url, PHP_URL_FRAGMENT)) reply(503,['error'=>'invalid_content_endpoint']);
        $fetch = static function(array $params) use ($url): array {
            $context = stream_context_create(['http'=>['timeout'=>5,'follow_location'=>0,'ignore_errors'=>true,'header'=>"Accept: application/json\r\nConnection: close\r\n"]]);
            $body = @file_get_contents($url.'?'.http_build_query($params),false,$context,0,1048577);
            if ($body === false || strlen($body)>1048576 || !preg_match('/^HTTP\/\S+ 200\b/', $http_response_header[0] ?? '')) return [];
            $data = json_decode($body,true);
            return is_array($data['list'] ?? null) ? $data['list'] : [];
        };
        $cache = yscat_store_get('detail_cache', []);
        $cached = is_array($cache) ? ($cache[hash('sha256',$endpoint.'|'.$id)] ?? []) : [];
        $typeId = (string)($cached['item']['typeId'] ?? '');
        if (!preg_match('/^[1-9][0-9]{0,8}$/D',$typeId)) {
            $current = $fetch(['ac'=>'detail','ids'=>$id])[0] ?? [];
            if ((string)($current['vod_id'] ?? '') !== $id) reply(200,['items'=>[]]);
            $typeId = (string)($current['type_id'] ?? '');
        }
        if (!preg_match('/^[1-9][0-9]{0,8}$/D',$typeId)) reply(200,['items'=>[]]);
        $excluded = yscat_store_get('movie_exclusions', []);
        // Use the category list only to discover IDs. Hydrate card data through
        // the same upstream detail endpoint used for the current detail page.
        $candidateIds = [];
        foreach ($fetch(['ac'=>'list','t'=>$typeId,'pg'=>1]) as $vod) {
            $candidateId = (string)($vod['vod_id'] ?? '');
            if (!preg_match('/^[1-9][0-9]{0,15}$/D',$candidateId)
                || $candidateId === $id
                || isset($excluded[$candidateId])
                || (string)($vod['type_id'] ?? '') !== $typeId) continue;
            $candidateIds[$candidateId] = $candidateId;
            if (count($candidateIds) >= 12) break;
        }
        if (!$candidateIds) reply(200,['items'=>[]]);

        // Fetch all recommendation records in one detail request, avoiding
        // separate per-card requests and list-endpoint poster differences.
        $detailRows = $fetch(['ac'=>'detail','ids'=>implode(',', $candidateIds)]);
        $detailsById = [];
        foreach ($detailRows as $vod) {
            if (!is_array($vod)) continue;
            $detailId = (string)($vod['vod_id'] ?? '');
            if (isset($candidateIds[$detailId])) $detailsById[$detailId] = $vod;
        }
        $items = [];
        foreach ($candidateIds as $candidateId) {
            $vod = $detailsById[$candidateId] ?? null;
            if (!is_array($vod) || (string)($vod['vod_id'] ?? '') !== $candidateId) continue;
            if ((string)($vod['type_id'] ?? $typeId) !== $typeId) continue;
            $title = trim(strip_tags((string)($vod['vod_name'] ?? '')));
            if ($title === '') continue;
            $items[] = [
                'id'=>$candidateId,
                'title'=>mb_substr($title,0,200,'UTF-8'),
                'pic'=>yscat_poster_url($vod['vod_pic'] ?? '',$endpoint),
                'remarks'=>mb_substr(trim(strip_tags((string)($vod['vod_remarks'] ?? ''))),0,100,'UTF-8')
            ];
        }
        reply(200,['items'=>$items]);
    }
    if ($route === 'detail') {
        requireMethod('GET');
        $id = $_GET['id'] ?? '';
        if (!is_string($id) || !preg_match('/^[1-9][0-9]{0,15}$/D', $id)) reply(400,['error'=>'invalid_id']);
        $ip = hash('sha256', $_SERVER['REMOTE_ADDR'] ?? 'unknown');
        if (!yscat_api_rate_limit('detail', $ip)) reply(429, ['error'=>'rate_limited']);
        $searchSettings = yscat_search_settings();
        $endpoint = trim((string)($searchSettings['contentApi'] ?? ''));
        if ($endpoint === '') reply(503,['error'=>'content_not_configured']);
        $url = filter_var($endpoint, FILTER_VALIDATE_URL);
        $scheme = $url ? parse_url($url, PHP_URL_SCHEME) : '';
        $host = $url ? strtolower((string)parse_url($url, PHP_URL_HOST)) : '';
        $localHttp = $scheme === 'http' && in_array($host, ['127.0.0.1','localhost','::1'], true);
        if (!$url || ($scheme !== 'https' && !$localHttp) || parse_url($url, PHP_URL_USER) || parse_url($url, PHP_URL_PASS) || parse_url($url, PHP_URL_QUERY) || parse_url($url, PHP_URL_FRAGMENT))
            reply(503,['error'=>'invalid_content_endpoint']);
        // Reuse recently fetched details so repeat visits do not wait for the upstream CMS.
        $cacheKey = hash('sha256', $endpoint . '|' . $id);
        $detailCache = yscat_store_get('detail_cache', []);
        $cachedDetail = is_array($detailCache) ? ($detailCache[$cacheKey] ?? null) : null;
        if (is_array($cachedDetail)
            && (int)($cachedDetail['savedAt'] ?? 0) >= time() - 21600
            && is_array($cachedDetail['item'] ?? null)
            && isset($cachedDetail['item']['metadataVersion'])
            && (string)($cachedDetail['item']['id'] ?? '') === $id) {
            $cachedItem = $cachedDetail['item'];
            yscat_store_update(static function (&$state) use ($id, $cachedItem): void {
                $excluded = is_array($state['movie_exclusions'] ?? null) ? $state['movie_exclusions'] : [];
                if (isset($excluded[$id]) || trim((string)($cachedItem['title'] ?? '')) === '') return;
                $catalog = is_array($state['movie_catalog'] ?? null) ? $state['movie_catalog'] : [];
                $catalog[$id] = $cachedItem;
                if (count($catalog) > 5000) $catalog = array_slice($catalog, -4000, null, true);
                $state['movie_catalog'] = $catalog;
            });
            reply(200, ['item' => $cachedItem, 'cached' => true]);
        }

        $context = stream_context_create(['http'=>[
            'timeout'=>5,'follow_location'=>0,'ignore_errors'=>true,
            'header'=>"Accept: application/json\r\nConnection: close\r\n"
        ]]);
        $upstream = @file_get_contents($url.'?'.http_build_query(['ac'=>'detail','ids'=>$id]),false,$context,0,1048577);
        if ($upstream === false || strlen($upstream)>1048576 || !preg_match('/^HTTP\\/\\S+ 200\\b/', $http_response_header[0] ?? ''))
            reply(502,['error'=>'content_unavailable']);
        $payload = json_decode($upstream,true);
        if (!is_array($payload) || !isset($payload['list']) || !is_array($payload['list']))
            reply(502,['error'=>'invalid_content_response']);
        $vod = $payload['list'][0] ?? null;
        if (!is_array($vod)) reply(404,['error'=>'not_found']);
        if ((string)($vod['vod_id'] ?? '') !== $id || !is_string($vod['vod_name'] ?? null) || trim($vod['vod_name']) === '')
            reply(502,['error'=>'invalid_content_response']);
        $field = static function($value, int $limit): string {
            return is_string($value) ? mb_substr(trim(strip_tags($value)),0,$limit,'UTF-8') : '';
        };
        $detailItem = [
            'id'=>$id,'title'=>$field($vod['vod_name']??'',200),
            'pic'=>yscat_poster_url($vod['vod_pic']??'', $endpoint),
            'rate'=>$field((string)(($vod['vod_douban_score']??'') ?: ($vod['vod_score']??'')),20),
            'cast'=>$field($vod['vod_actor']??'',500),
            'metadataVersion'=>1,'typeId'=>(string)($vod['type_id']??''),'director'=>$field($vod['vod_director']??'',300),'year'=>$field((string)($vod['vod_year']??''),30),'area'=>$field($vod['vod_area']??'',100),'language'=>$field($vod['vod_lang']??'',100),'type'=>$field($vod['type_name']??'',100),'remarks'=>$field($vod['vod_remarks']??'',200),'duration'=>$field($vod['vod_duration']??'',100),'update'=>$field($vod['vod_time']??'',100),
            'desc'=>$field($vod['vod_content']??$vod['vod_blurb']??'',3000)
        ];
        // Keep a bounded cache: six-hour TTL, keyed by both provider endpoint and movie ID.
        yscat_store_update(static function (&$state) use ($cacheKey, $detailItem, $id): void {
            $cache = is_array($state['detail_cache'] ?? null) ? $state['detail_cache'] : [];
            $now = time();
            foreach ($cache as $key => $entry) {
                if (!is_array($entry) || (int)($entry['savedAt'] ?? 0) < $now - 21600) unset($cache[$key]);
            }
            if (count($cache) >= 250) $cache = array_slice($cache, -200, null, true);
            $cache[$cacheKey] = ['savedAt' => $now, 'item' => $detailItem];
            $state['detail_cache'] = $cache;

            // Any successfully resolved detail becomes a crawlable catalogue entry.
            $excluded = is_array($state['movie_exclusions'] ?? null) ? $state['movie_exclusions'] : [];
            if (!isset($excluded[$id])) {
                $catalog = is_array($state['movie_catalog'] ?? null) ? $state['movie_catalog'] : [];
                $catalog[$id] = $detailItem;
                if (count($catalog) > 5000) $catalog = array_slice($catalog, -4000, null, true);
                $state['movie_catalog'] = $catalog;
            }
        });
        reply(200,['item'=>$detailItem]);
    }
    $allowed = ['siteName'=>100,'title'=>200,'description'=>1000,'keywords'=>500,'icp'=>100,'footer'=>1000];
    if ($route === 'config') {
        requireMethod('GET');
        $saved=yscat_store_get('settings',[]);
        reply(200, ['config'=>is_array($saved)?$saved:[]]);
    }
    if ($route === 'admin/search') {
        auth();
        if ($_SERVER['REQUEST_METHOD'] === 'GET') {
            $settings = yscat_search_settings();
            $settings['captchaAppSecretConfigured'] = !empty($settings['captchaAppSecret']);
            $settings['vaptchaKeyConfigured'] = !empty($settings['vaptchaKey']);
            unset($settings['captchaAppSecret'], $settings['vaptchaKey']);
            $stats = yscat_store_get('search_stats', []);
            if (!is_array($stats)) $stats = [];
            uasort($stats, static function ($a, $b) { return (int)($b['count'] ?? 0) <=> (int)($a['count'] ?? 0); });
            reply(200,['settings'=>$settings,'stats'=>array_slice($stats,0,100,true)]);
        }
        requireMethod('PUT'); csrf();
        $data = body();
        $endpoint = trim((string)($data['contentApi'] ?? ''));
        if (!filter_var($endpoint,FILTER_VALIDATE_URL) || parse_url($endpoint,PHP_URL_SCHEME)!=='https' || parse_url($endpoint,PHP_URL_USER) || parse_url($endpoint,PHP_URL_PASS) || parse_url($endpoint,PHP_URL_QUERY) || parse_url($endpoint,PHP_URL_FRAGMENT)) reply(422,['error'=>'invalid_content_endpoint']);
        $enabled = !empty($data['captchaEnabled']);
        $provider = $data['captchaProvider'] ?? 'captchala';
        if (!in_array($provider,['captchala','vaptcha'],true)) reply(422,['error'=>'invalid_captcha_provider']);
        $old = yscat_search_settings();
        $appKey = trim((string)($data['captchaAppKey'] ?? ''));
        $appSecret = trim((string)($data['captchaAppSecret'] ?? ''));
        $vid = trim((string)($data['vaptchaVid'] ?? ''));
        $vkey = trim((string)($data['vaptchaKey'] ?? ''));
        if ($appKey === '') $appKey = (string)$old['captchaAppKey'];
        if ($appSecret === '') $appSecret = (string)$old['captchaAppSecret'];
        if ($vid === '') $vid = (string)$old['vaptchaVid'];
        if ($vkey === '') $vkey = (string)$old['vaptchaKey'];
        if ($enabled && $provider === 'captchala' && ($appKey === '' || $appSecret === '')) reply(422,['error'=>'captcha_credentials_required']);
        if ($enabled && $provider === 'vaptcha' && ($vid === '' || $vkey === '')) reply(422,['error'=>'vaptcha_credentials_required']);
        foreach ([$endpoint,$appKey,$appSecret,$vid,$vkey] as $value) if (strlen($value)>4096 || strpos($value,"\r")!==false || strpos($value,"\n")!==false) reply(422,['error'=>'invalid_search_setting']);
        yscat_store_set('search',['contentApi'=>$endpoint,'captchaEnabled'=>$enabled,'captchaProvider'=>$provider,'captchaAppKey'=>$appKey,'captchaAppSecret'=>$appSecret,'vaptchaVid'=>$vid,'vaptchaKey'=>$vkey]);
        reply(200,['saved'=>true,'captchaEnabled'=>$enabled,'captchaProvider'=>$provider]);
    }
    if ($route === 'admin/config') {
        auth();
        if ($_SERVER['REQUEST_METHOD']==='GET') {
            $saved=yscat_store_get('settings',[]);
            reply(200,['config'=>is_array($saved)?$saved:[]]);
        }
        requireMethod('PUT'); csrf();
        $data=body(); $clean=[];
        foreach ($allowed as $key=>$limit) {
            $value=$data[$key]??'';
            if (!is_string($value) || mb_strlen($value,'UTF-8')>$limit) reply(422,['error'=>'invalid_field','field'=>$key]);
            $clean[$key]=trim($value);
        }
        yscat_store_set('settings',$clean);
        reply(200,['config'=>$clean]);
    }
    reply(404,['error'=>'not_found']);
} catch (Throwable $e) {
    error_log('yscat api: '.$e->getMessage());
    reply(500,['error'=>'internal_error']);
}
