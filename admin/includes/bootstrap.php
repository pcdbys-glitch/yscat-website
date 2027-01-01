<?php
declare(strict_types=1);
require_once __DIR__ . '/file-store.php';
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');
if (PHP_VERSION_ID < 70200) {
    http_response_code(503);
    exit('后台需要 PHP 7.2 或更新版本。');
}
$storageStatus = yscat_store_status();
if (!$storageStatus['ok']) {
    error_log('yscat admin storage: '.$storageStatus['message']);
    http_response_code(503);
    $message = htmlspecialchars((string)$storageStatus['message'], ENT_QUOTES|ENT_SUBSTITUTE, 'UTF-8');
    exit('<!doctype html><html lang="zh-CN"><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>存储目录需要修复</title><body style="font:16px/1.7 system-ui,sans-serif;max-width:680px;margin:12vh auto;padding:24px;color:#222"><h2>后台暂时无法启动</h2><p>网站数据目录不可写，系统已阻止后台继续运行，避免配置写入失败。</p><p><strong>检测信息：</strong>'.$message.'</p><h3>无需 SSH 的修复方式</h3><ol><li>打开宝塔面板的「文件」，进入网站根目录。</li><li>找到 <code>storage</code> 文件夹；没有则创建。</li><li>进入其中，确认存在 <code>data</code> 文件夹；没有则创建。</li><li>在宝塔的权限设置中，将 <code>storage</code> 及其子目录所有者设为该网站的 PHP 运行用户，并允许该用户读写。</li></ol><p>修复后刷新本页即可。不要将目录权限设置为 777。</p></body></html>');
}
$secure = !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';
session_set_cookie_params(0, '/; samesite=Strict', '', $secure, true);
session_start();
function esc(string $s): string { return htmlspecialchars($s, ENT_QUOTES|ENT_SUBSTITUTE, 'UTF-8'); }
function go(string $page): void { header('Location: '.$page, true, 303); exit; }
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
    $current = basename((string)($_SERVER['SCRIPT_NAME'] ?? ''));
    $navLink = static function(string $file, string $label) use ($current): void {
        $active = $current === $file;
        echo '<a href="'.esc($file).'"'.($active ? ' class="is-active" aria-current="page"' : '').'>'.esc($label).'</a>';
    };
?><!doctype html><html lang="zh-CN"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex,nofollow"><title><?=esc($title)?> · 影视猫</title><link rel="stylesheet" href="../assets/css/admin-console.css?v=<?= (int) @filemtime(__DIR__ . '/../../assets/css/admin-console.css') ?>"></head><body><main class="admin-main<?=$nav ? '' : ' admin-main--auth'?>"><?php if($nav): ?><header class="admin-header"><div class="admin-brand"><span class="admin-brand-mark">影</span><span><strong>影视猫管理后台</strong><small>ADMIN CONSOLE</small></span></div><nav class="admin-nav" aria-label="后台主导航"><div class="admin-nav-group"><span>工作台</span><?php $navLink('index.php','概览'); ?></div><div class="admin-nav-group"><span>内容与配置</span><?php $navLink('settings.php','网站设置'); ?><?php $navLink('search.php','搜索服务'); ?><?php $navLink('movies.php','影片数据'); ?><?php $navLink('home.php','首页管理'); ?></div><div class="admin-nav-group"><span>安全管理</span><?php $navLink('limits.php','安全与限流'); ?><?php $navLink('security.php','安全中心'); ?></div><div class="admin-nav-group"><span>系统</span><?php $navLink('app-download.php','APP 下载'); ?><?php $navLink('update.php','系统更新'); ?></div><form method="post" action="logout.php"><?php hiddenToken(); ?><button class="admin-btn" type="submit">退出登录</button></form></nav></header><?php endif; ?><section class="admin-card admin-content"><div class="admin-page-heading"><span>管理控制台</span><h1><?=esc($title)?></h1></div><?php $body(); ?></section></main></body></html><?php
}
function hiddenToken(): void { echo '<input type="hidden" name="csrf" value="'.esc(token()).'">'; }
function notice(string $s): void { if ($s!=='') echo '<p role="alert">'.esc($s).'</p>'; }
function field(string $name,string $label,string $value='',string $type='text',bool $required=false): void {
    echo '<label class="admin-field">'.esc($label).'<input name="'.esc($name).'" type="'.esc($type).'" value="'.esc($value).'"'.($required?' required':'').'></label>';
}
function textareaField(string $name,string $label,string $value='',int $rows=4): void {
    echo '<label class="admin-field">'.esc($label).'<textarea name="'.esc($name).'" rows="'.max(2,min(10,$rows)).'">'.esc($value).'</textarea></label>';
}
function button(string $s): void { echo '<button class="admin-btn admin-btn--primary">'.esc($s).'</button>'; }
