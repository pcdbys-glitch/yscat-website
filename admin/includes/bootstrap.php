<?php
declare(strict_types=1);
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');
function esc(string $s): string { return htmlspecialchars($s, ENT_QUOTES|ENT_SUBSTITUTE, 'UTF-8'); }
function go(string $page): never { header('Location: '.$page, true, 303); exit; }
function failPage(): never { http_response_code(503); exit('后台环境异常，请检查 PHP SQLite 扩展、数据库目录权限和服务器日志。'); }
try {
    if (PHP_VERSION_ID < 80100 || !extension_loaded('pdo_sqlite')) {
        throw new RuntimeException('PHP 8.1+ and pdo_sqlite are required');
    }
    $root=dirname(__DIR__,2);
    $dir=$root.'/storage/database';
    $configured=getenv('YSCAT_DB');
    // Ignore legacy paths outside this site's open_basedir-safe storage directory.
    $path=(is_string($configured) && $configured!=='' && str_starts_with($configured,$dir.'/'))
        ? $configured : $dir.'/yscat.sqlite';
    if (!is_dir($dir) && !@mkdir($dir,0700,true) && !is_dir($dir)) {
        throw new RuntimeException('Cannot create SQLite directory: '.$dir);
    }
    if (!is_writable($dir)) throw new RuntimeException('SQLite directory is not writable: '.$dir);
    $db=new PDO('sqlite:'.$path,null,null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
    $db->exec('PRAGMA busy_timeout=5000');
    $db->exec('CREATE TABLE IF NOT EXISTS admin_credentials (id INTEGER PRIMARY KEY CHECK(id=1), username TEXT NOT NULL, hash TEXT NOT NULL)');
    $db->exec('CREATE TABLE IF NOT EXISTS settings (id INTEGER PRIMARY KEY CHECK(id=1), data TEXT NOT NULL)');
    $db->exec('CREATE TABLE IF NOT EXISTS login_attempts (ip TEXT NOT NULL, attempted INTEGER NOT NULL)');
    $db->exec('CREATE INDEX IF NOT EXISTS attempts_idx ON login_attempts(ip,attempted)');
    if (is_file($path) && (fileperms($path)&0077)) @chmod($path,0600);
    $secure=!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS']!=='off';
    session_set_cookie_params(['lifetime'=>0,'path'=>'/','secure'=>$secure,'httponly'=>true,'samesite'=>'Strict']);
    session_start();
} catch(Throwable $e) { error_log('yscat admin: '.$e->getMessage()); failPage(); }
function credentials(): ?array {
    global $db;
    $u=getenv('YSCAT_ADMIN_USER'); $h=getenv('YSCAT_ADMIN_HASH');
    if ($u && $h) return [$u,$h];
    $v=$db->query('SELECT username,hash FROM admin_credentials WHERE id=1')->fetch(PDO::FETCH_ASSOC);
    return $v?[$v['username'],$v['hash']]:null;
}
function token(): string { if (!isset($_SESSION['csrf'])) $_SESSION['csrf']=bin2hex(random_bytes(32)); return $_SESSION['csrf']; }
function checkCsrf(): void {
    $v=$_POST['csrf']??null;
    if (!is_string($v)||!hash_equals(token(),$v)) { http_response_code(403); exit('会话已失效，请刷新页面。'); }
}
function loggedIn(): bool {
    if (empty($_SESSION['admin']) || time()-(int)($_SESSION['last_seen']??0)>1800) {
        unset($_SESSION['admin'],$_SESSION['last_seen']); return false;
    }
    $_SESSION['last_seen']=time(); return true;
}
function requireAdmin(): void { if (!credentials()) go('install.php'); if (!loggedIn()) go('login.php'); }
function layout(string $title, callable $body, bool $nav=false): void {
?><!doctype html><html lang="zh-CN"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex,nofollow"><title><?=esc($title)?> · 影视猫</title><link rel="stylesheet" href="../assets/css/admin-console.css"></head><body><main class="admin-main"><?php if($nav): ?><nav class="admin-card"><a href="index.php">概览</a>　<a href="settings.php">网站设置</a>　<form method="post" action="logout.php" style="display:inline"><?php hiddenToken(); ?><button type="submit">退出登录</button></form></nav><?php endif; ?><section class="admin-card"><h1><?=esc($title)?></h1><?php $body(); ?></section></main></body></html><?php
}
function hiddenToken(): void { echo '<input type="hidden" name="csrf" value="'.esc(token()).'">'; }
function notice(string $s): void { if ($s!=='') echo '<p role="alert">'.esc($s).'</p>'; }
function field(string $name,string $label,string $value='',string $type='text',bool $required=false): void {
    echo '<label class="admin-field">'.esc($label).'<input name="'.esc($name).'" type="'.esc($type).'" value="'.esc($value).'"'.($required?' required':'').'></label>';
}
function button(string $s): void { echo '<button class="admin-btn admin-btn--primary">'.esc($s).'</button>'; }
