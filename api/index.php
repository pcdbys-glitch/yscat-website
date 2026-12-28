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

// API entry point. Configure YSCAT_DB, YSCAT_ADMIN_USER and YSCAT_ADMIN_HASH
// in the PHP environment. The password hash must be generated with password_hash().
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');

function reply(int $status, array $body): never {
    if (ob_get_level()) ob_clean();
    http_response_code($status);
    echo json_encode($body, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}
function envRequired(string $key): string {
    $value = getenv($key);
    if ($value === false || $value === '') reply(503, ['error' => 'not_configured']);
    return $value;
}
function body(): array {
    if ((int)($_SERVER['CONTENT_LENGTH'] ?? 0) > 32768) reply(413, ['error' => 'too_large']);
    $raw = file_get_contents('php://input', false, null, 0, 32769);
    if (strlen($raw) > 32768) reply(413, ['error' => 'too_large']);
    try { $data = json_decode($raw, true, 16, JSON_THROW_ON_ERROR); }
    catch (JsonException) { reply(400, ['error' => 'invalid_json']); }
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
    return $_SESSION['csrf'] ??= bin2hex(random_bytes(32));
}

function verifySearchCaptcha(array $captcha): void {
    $provider = getenv('YSCAT_SEARCH_VERIFICATION');
    if ($provider === 'disabled') return;
    if ($provider === 'vaptcha') {
        if (($captcha['provider'] ?? '') !== 'vaptcha' || !is_array($captcha['proof'] ?? null)) reply(403,['error'=>'verification_required']);
        $proof=$captcha['proof'];
        foreach (['token'=>4096,'knock'=>1024,'dfu'=>1024,'ip'=>64] as $field=>$limit) {
            if (!isset($proof[$field]) || !is_string($proof[$field]) || strlen($proof[$field])>$limit || ($field!=='dfu' && $proof[$field]==='')) reply(403,['error'=>'verification_required']);
        }
        if (!filter_var($proof['ip'],FILTER_VALIDATE_IP)) reply(403,['error'=>'verification_required']);
        $vid=envRequired('YSCAT_VAPTCHA_VID'); $vkey=envRequired('YSCAT_VAPTCHA_VKEY');
        $parts=explode('.',$proof['token']);
        if (count($parts)!==3 || !ctype_digit($parts[0]) || !preg_match('/^[A-Za-z0-9_-]{1,128}$/D',$parts[1]) || !preg_match('/^[a-f0-9]{64}$/D',$parts[2])) reply(403,['error'=>'verification_failed']);
        $now=time(); $ts=(int)$parts[0];
        if (abs($now-$ts)>3 || !hash_equals(hash_hmac('sha256',$parts[0].'.'.$proof['ip'].'.'.$proof['dfu'].'.'.$proof['knock'],$vkey),$parts[2])) reply(403,['error'=>'verification_failed']);
        global $db;
        $db->exec('CREATE TABLE IF NOT EXISTS captcha_used (digest TEXT PRIMARY KEY, expires INTEGER NOT NULL)');
        $db->beginTransaction();
        $db->prepare('DELETE FROM captcha_used WHERE expires < ?')->execute([$now]);
        $q=$db->prepare('INSERT OR IGNORE INTO captcha_used VALUES (?,?)');
        $q->execute([hash('sha256',$proof['token']),$now+5]);
        $fresh=$q->rowCount()===1; $db->commit();
        if (!$fresh) reply(403,['error'=>'verification_failed']);
        return;
    }
    if ($provider !== 'captchala') reply(503, ['error'=>'verification_not_configured']);
    if (($captcha['provider'] ?? '') !== 'captchala') reply(403, ['error'=>'verification_required']);
    $ticket = $captcha['token'] ?? '';
    if (!is_string($ticket) || !preg_match('/^pt_[A-Za-z0-9_-]{8,2045}$/D', $ticket))
        reply(403, ['error'=>'verification_required']);
    $key = envRequired('YSCAT_CAPTCHA_APP_KEY');
    $secret = envRequired('YSCAT_CAPTCHA_APP_SECRET');
    if (str_contains($key, "\r") || str_contains($key, "\n") || str_contains($secret, "\r") || str_contains($secret, "\n"))
        reply(503, ['error'=>'invalid_captcha_config']);
    $payload = json_encode(['pass_token'=>$ticket, 'expected_action'=>'search'], JSON_THROW_ON_ERROR);
    $context = stream_context_create(['http'=>[
        'method'=>'POST','timeout'=>5,'follow_location'=>0,'ignore_errors'=>true,
        'header'=>"Content-Type: application/json\r\nX-App-Key: ".$key."\r\nX-App-Secret: ".$secret."\r\nConnection: close\r\n",
        'content'=>$payload
    ]]);
    $response = @file_get_contents('https://verify.captcha.la/v1/validate', false, $context, 0, 65537);
    if ($response === false || strlen($response)>65536 || !preg_match('/^HTTP\/\S+ 200\b/', $http_response_header[0]??''))
        reply(503, ['error'=>'verification_unavailable']);
    $result = json_decode($response,true);
    if (($result['code']??null)!==0 || ($result['data']['valid']??null)!==true || !empty($result['data']['test']) || ($result['data']['action']??null)!=='search')
        reply(403, ['error'=>'verification_failed']);
}

try {
    $route = $_GET['route'] ?? '';
    if (!is_string($route)) reply(400, ['error'=>'invalid_route']);
    if (PHP_VERSION_ID < 80100 || !extension_loaded('pdo_sqlite')) {
        error_log('yscat api: PHP 8.1+ and pdo_sqlite are required');
        reply(503, ['error'=>'database_driver_unavailable']);
    }
    $root = dirname(__DIR__);
    $storage = $root . '/storage/database';
    $configured = getenv('YSCAT_DB');
    // Ignore stale database paths outside this site's open_basedir-safe storage directory.
    $dbPath = (is_string($configured) && $configured !== '' && str_starts_with($configured, $storage . '/'))
        ? $configured : $storage . '/yscat.sqlite';
    if (!is_dir($storage) && !@mkdir($storage, 0700, true) && !is_dir($storage)) {
        error_log('yscat api: cannot create SQLite directory: ' . $storage);
        reply(503, ['error'=>'invalid_storage']);
    }
    if (!is_writable($storage)) {
        error_log('yscat api: SQLite directory is not writable: ' . $storage);
        reply(503, ['error'=>'invalid_storage']);
    }
    $db = new PDO('sqlite:' . $dbPath, null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
    $db->exec('PRAGMA busy_timeout=5000');
    $db->exec('CREATE TABLE IF NOT EXISTS settings (id INTEGER PRIMARY KEY CHECK(id=1), data TEXT NOT NULL)');
    $db->exec('CREATE TABLE IF NOT EXISTS login_attempts (ip TEXT NOT NULL, attempted INTEGER NOT NULL)');
    $db->exec('CREATE INDEX IF NOT EXISTS attempts_idx ON login_attempts(ip, attempted)');
    $db->exec('CREATE TABLE IF NOT EXISTS admin_credentials (id INTEGER PRIMARY KEY CHECK(id=1), username TEXT NOT NULL, hash TEXT NOT NULL)');
    if (is_file($dbPath) && (fileperms($dbPath) & 0077)) @chmod($dbPath, 0600);

    $secure = !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';
    session_set_cookie_params(['lifetime'=>0,'path'=>'/','secure'=>$secure,'httponly'=>true,'samesite'=>'Strict']);
    session_start();
    if ($route === 'install/status') {
        requireMethod('GET');
        $configured = (bool)$db->query('SELECT COUNT(*) FROM admin_credentials')->fetchColumn() || (getenv('YSCAT_ADMIN_USER') && getenv('YSCAT_ADMIN_HASH'));
        reply(200,['installed'=>(bool)$configured,'csrf'=>token()]);
    }
    if ($route === 'install') {
        requireMethod('POST'); csrf();
        $data=body();
        $user=$data['username']??null; $pass=$data['password']??null;
        if (!is_string($user) || !preg_match('/^[A-Za-z0-9_.-]{4,32}$/D',$user) || !is_string($pass) || strlen($pass)<12 || strlen($pass)>72)
            reply(422,['error'=>'invalid_install_credentials']);
        $hash=password_hash($pass,PASSWORD_DEFAULT);
        $db->beginTransaction();
        $exists=$db->query('SELECT COUNT(*) FROM admin_credentials')->fetchColumn();
        if ($exists || (getenv('YSCAT_ADMIN_USER') && getenv('YSCAT_ADMIN_HASH'))) {
            $db->rollBack(); reply(409,['error'=>'already_installed']);
        }
        $q=$db->prepare('INSERT INTO admin_credentials VALUES(1,?,?)');
        $q->execute([$user,$hash]); $db->commit();
        unset($_SESSION['csrf']);
        reply(201,['installed'=>true,'csrf'=>token()]);
    }
    if ($route === 'search/config') {
        requireMethod('GET');
        $provider = getenv('YSCAT_SEARCH_VERIFICATION');
        if ($provider === 'disabled') reply(200,['enabled'=>false]);
        if ($provider === 'vaptcha') reply(200,['enabled'=>true,'provider'=>'vaptcha','vaptcha'=>['vid'=>envRequired('YSCAT_VAPTCHA_VID'),'lang'=>'zh-CN']]);
        if ($provider !== 'captchala') reply(503,['error'=>'verification_not_configured']);
        reply(200,['enabled'=>true,'provider'=>'captchala','captchala'=>[
            'appKey'=>envRequired('YSCAT_CAPTCHA_APP_KEY'),'product'=>'bind','action'=>'search','lang'=>'zh-CN'
        ]]);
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
        $adminUser = getenv('YSCAT_ADMIN_USER');
        $adminHash = getenv('YSCAT_ADMIN_HASH');
        if (!$adminUser || !$adminHash) {
            $credentials=$db->query('SELECT username,hash FROM admin_credentials WHERE id=1')->fetch(PDO::FETCH_ASSOC);
            if (!$credentials) reply(503,['error'=>'not_configured']);
            $adminUser=$credentials['username']; $adminHash=$credentials['hash'];
        }
        if (!preg_match('/^\$(2[aby]|argon2id|argon2i)\$/', $adminHash)) reply(503, ['error'=>'invalid_password_hash']);
        $data = body();
        $user = $data['username'] ?? '';
        $pass = $data['password'] ?? '';
        if (!is_string($user) || !is_string($pass) || strlen($user)>128 || strlen($pass)>1024)
            reply(400, ['error'=>'invalid_input']);
        $ip = hash('sha256', $_SERVER['REMOTE_ADDR'] ?? 'unknown');
        $now = time();
        $db->beginTransaction();
        $db->prepare('DELETE FROM login_attempts WHERE attempted < ?')->execute([$now-900]);
        $q = $db->prepare('SELECT COUNT(*) FROM login_attempts WHERE ip=? AND attempted>=?');
        $q->execute([$ip,$now-900]);
        if ((int)$q->fetchColumn() >= 5) {
            $db->commit();
            reply(429, ['error'=>'rate_limited']);
        }
        $db->prepare('INSERT INTO login_attempts VALUES (?,?)')->execute([$ip,$now]);
        $db->commit();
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
        if ($kw === '' || mb_strlen($kw) > 30) reply(400,['error'=>'invalid_keyword']);
        $ip = hash('sha256', $_SERVER['REMOTE_ADDR'] ?? 'unknown');
        $now = time();
        $db->beginTransaction();
        $db->exec('CREATE TABLE IF NOT EXISTS search_attempts (ip TEXT NOT NULL, attempted INTEGER NOT NULL)');
        $db->exec('CREATE INDEX IF NOT EXISTS search_attempts_idx ON search_attempts(ip,attempted)');
        $db->prepare('DELETE FROM search_attempts WHERE attempted < ?')->execute([$now-60]);
        $q=$db->prepare('SELECT COUNT(*) FROM search_attempts WHERE ip=? AND attempted>=?');
        $q->execute([$ip,$now-60]);
        if ((int)$q->fetchColumn() >= 10) { $db->commit(); reply(429,['error'=>'rate_limited']); }
        $db->prepare('INSERT INTO search_attempts VALUES (?,?)')->execute([$ip,$now]);
        $db->commit();
        // Search is closed unless an operator explicitly disables verification.
        // A browser-supplied token is not proof of verification.
        verifySearchCaptcha(is_array($data['captcha'] ?? null) ? $data['captcha'] : []);
        $endpoint=getenv('YSCAT_CONTENT_API');
        if (!$endpoint) reply(503,['error'=>'content_not_configured']);
        $url=filter_var($endpoint,FILTER_VALIDATE_URL);
        if (!$url || parse_url($url,PHP_URL_SCHEME)!=='https' || parse_url($url,PHP_URL_USER) || parse_url($url,PHP_URL_PASS) || parse_url($url,PHP_URL_QUERY) || parse_url($url,PHP_URL_FRAGMENT)) reply(503,['error'=>'invalid_content_endpoint']);
        $context=stream_context_create(['http'=>['timeout'=>5,'follow_location'=>0,'ignore_errors'=>true,'header'=>"Accept: application/json\\r\\nConnection: close\\r\\n"]]);
        $upstream=@file_get_contents($url.'?'.http_build_query(['ac'=>'detail','wd'=>$kw,'pg'=>1]),false,$context,0,1048577);
        if ($upstream===false || strlen($upstream)>1048576 || !preg_match('/^HTTP\\/\\S+ 200\\b/',$http_response_header[0]??'')) reply(502,['error'=>'content_unavailable']);
        $payload=json_decode($upstream,true);
        if (!is_array($payload) || !isset($payload['list']) || !is_array($payload['list'])) reply(502,['error'=>'invalid_content_response']);
        $items=[];
        foreach (array_slice($payload['list'],0,30) as $vod) {
            if (!is_array($vod)) continue;
            $id=(string)($vod['vod_id']??'');
            $title=$vod['vod_name']??'';
            if (!preg_match('/^[1-9][0-9]{0,15}$/D',$id) || !is_string($title) || trim($title)==='') continue;
            $clean=static fn($v,$limit)=>is_string($v)?mb_substr(trim(strip_tags($v)),0,$limit):'';
            $items[]=['id'=>$id,'title'=>$clean($title,200),'pic'=>$clean($vod['vod_pic']??'',2000),'rate'=>$clean((string)(($vod['vod_douban_score']??'')?:($vod['vod_score']??'')),20),'cast'=>$clean($vod['vod_actor']??'',500),'desc'=>$clean($vod['vod_content']??$vod['vod_blurb']??'',3000)];
        }
        reply(200,['items'=>$items]);
    }
    if ($route === 'detail') {
        requireMethod('GET');
        $id = $_GET['id'] ?? '';
        if (!is_string($id) || !preg_match('/^[1-9][0-9]{0,15}$/D', $id)) reply(400,['error'=>'invalid_id']);
        $endpoint = getenv('YSCAT_CONTENT_API');
        if (!$endpoint) reply(503,['error'=>'content_not_configured']);
        $url = filter_var($endpoint, FILTER_VALIDATE_URL);
        if (!$url || parse_url($url, PHP_URL_SCHEME) !== 'https' || parse_url($url, PHP_URL_USER) || parse_url($url, PHP_URL_PASS) || parse_url($url, PHP_URL_QUERY) || parse_url($url, PHP_URL_FRAGMENT))
            reply(503,['error'=>'invalid_content_endpoint']);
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
        if ((string)($vod['vod_id'] ?? '') !== $id) reply(502,['error'=>'invalid_content_response']);
        $field = static function($value, int $limit): string {
            return is_string($value) ? mb_substr(trim(strip_tags($value)),0,$limit) : '';
        };
        reply(200,['item'=>[
            'id'=>$id,'title'=>$field($vod['vod_name']??'',200),
            'pic'=>$field($vod['vod_pic']??'',2000),
            'rate'=>$field((string)(($vod['vod_douban_score']??'') ?: ($vod['vod_score']??'')),20),
            'cast'=>$field($vod['vod_actor']??'',500),
            'desc'=>$field($vod['vod_content']??$vod['vod_blurb']??'',3000)
        ]]);
    }
    $allowed = ['siteName'=>100,'title'=>200,'description'=>1000,'keywords'=>500,'icp'=>100,'footer'=>1000];
    if ($route === 'config') {
        requireMethod('GET');
        $q=$db->query('SELECT data FROM settings WHERE id=1');
        $saved=json_decode($q->fetchColumn() ?: '{}',true);
        reply(200, ['config'=>is_array($saved)?$saved:[]]);
    }
    if ($route === 'admin/config') {
        auth();
        if ($_SERVER['REQUEST_METHOD']==='GET') {
            $q=$db->query('SELECT data FROM settings WHERE id=1');
            reply(200,['config'=>json_decode($q->fetchColumn() ?: '{}',true)]);
        }
        requireMethod('PUT'); csrf();
        $data=body(); $clean=[];
        foreach ($allowed as $key=>$limit) {
            $value=$data[$key]??'';
            if (!is_string($value) || mb_strlen($value)>$limit) reply(422,['error'=>'invalid_field','field'=>$key]);
            $clean[$key]=trim($value);
        }
        $q=$db->prepare('INSERT INTO settings(id,data) VALUES(1,?) ON CONFLICT(id) DO UPDATE SET data=excluded.data');
        $q->execute([json_encode($clean,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR)]);
        reply(200,['config'=>$clean]);
    }
    reply(404,['error'=>'not_found']);
} catch (Throwable $e) {
    error_log('yscat api: '.$e->getMessage());
    reply(500,['error'=>'internal_error']);
}
