<?php
declare(strict_types=1);
require_once __DIR__ . '/file-store.php';
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');
try {
    if (PHP_VERSION_ID < 80100) throw new RuntimeException('PHP 8.1 or newer is required');
    yscat_store_paths();
    $secure = !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';
    session_set_cookie_params(['lifetime'=>0,'path'=>'/','secure'=>$secure,'httponly'=>true,'samesite'=>'Strict']);
    session_start();
} catch (Throwable $e) {
    error_log('yscat admin storage: '.$e->getMessage());
    http_response_code(503);
    exit('后台存储不可用，请确认 storage/data 目录存在且 PHP 进程可写。');
}
function esc(string $s): string { return htmlspecialchars($s, ENT_QUOTES|ENT_SUBSTITUTE, 'UTF-8'); }
function go(string $page): never { header('Location: '.$page, true, 303); exit; }
function credentials(): ?array { return yscat_store_credentials(); }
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
