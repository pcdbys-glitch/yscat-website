<?php
require __DIR__.'/includes/bootstrap.php';
requireAdmin();

const YSCAT_UPDATE_REPO = 'pcdbys-glitch/yscat-website';
const YSCAT_UPDATE_ASSET = 'site-update.zip';
const YSCAT_UPDATE_CHECKSUM = 'site-update.zip.sha256';

function yscat_update_http(string $url, int $limit = 1048576): string {
    if (strpos($url, 'https://api.github.com/') !== 0 && strpos($url, 'https://github.com/') !== 0 && strpos($url, 'https://release-assets.githubusercontent.com/') !== 0) {
        throw new RuntimeException('更新地址不在可信 GitHub 域名范围内。');
    }
    $context = stream_context_create(['http'=>[
        'timeout'=>25, 'follow_location'=>1, 'max_redirects'=>3, 'ignore_errors'=>true,
        'header'=>"User-Agent: YSCat-Updater\r\nAccept: application/vnd.github+json\r\nConnection: close\r\n"
    ], 'ssl'=>['verify_peer'=>true,'verify_peer_name'=>true]]);
    $data = @file_get_contents($url, false, $context, 0, $limit + 1);
    if ($data === false || strlen($data) > $limit) throw new RuntimeException('无法下载更新信息或文件超过大小限制。');
    $statusLines = [];
    foreach (($http_response_header ?? []) as $headerLine) {
        if (preg_match('~^HTTP/\\S+\\s+(\\d{3})\\b~', $headerLine, $statusMatch)) $statusLines[] = (int)$statusMatch[1];
    }
    $finalStatus = $statusLines ? end($statusLines) : 0;
    if ($finalStatus === 404 && strpos($url, '/releases/latest') !== false) {
        throw new RuntimeException('尚未发布首个正式更新版本。请先在 GitHub 为 main 分支对应的提交发布一个 v 开头的正式版本标签；发布完成后这里会自动显示更新。');
    }
    if ($finalStatus !== 200) throw new RuntimeException('GitHub 返回异常状态：HTTP '.$finalStatus);
    return $data;
}
function yscat_update_latest(): array {
    $json = yscat_update_http('https://api.github.com/repos/'.YSCAT_UPDATE_REPO.'/releases/latest');
    $release = json_decode($json, true);
    if (!is_array($release) || !empty($release['draft']) || !empty($release['prerelease']) || !isset($release['tag_name'], $release['assets']) || !is_array($release['assets'])) {
        throw new RuntimeException('仓库尚未发布可用的正式版本。');
    }
    if (!preg_match('/^v?[0-9]+\.[0-9]+\.[0-9]+(?:[-+][A-Za-z0-9.-]+)?$/D', (string)$release['tag_name'])) throw new RuntimeException('Release 版本号格式不正确。');
    $assets = [];
    foreach ($release['assets'] as $asset) if (isset($asset['name'], $asset['browser_download_url'])) $assets[$asset['name']] = $asset['browser_download_url'];
    if (empty($assets[YSCAT_UPDATE_ASSET]) || empty($assets[YSCAT_UPDATE_CHECKSUM])) throw new RuntimeException('此版本缺少更新包或 SHA-256 校验文件。');
    return ['tag'=>$release['tag_name'],'name'=>(string)($release['name'] ?? $release['tag_name']),'body'=>(string)($release['body'] ?? ''),'url'=>(string)($release['html_url'] ?? ''),'zip'=>$assets[YSCAT_UPDATE_ASSET],'checksum'=>$assets[YSCAT_UPDATE_CHECKSUM]];
}
function yscat_update_version(): string {
    $file = dirname(__DIR__).'/VERSION';
    return is_file($file) ? trim((string)file_get_contents($file)) : '未标记版本';
}
function yscat_update_allowed(string $path): bool {
    if ($path === '' || strpos($path, '/') === 0 || strpos($path, '\\') !== false || preg_match('#(^|/)\.\.?(/|$)#', $path)) return false;
    if ($path === 'VERSION' || $path === '.htaccess') return true;
    if (strpos($path, 'storage/') === 0 || strpos($path, '.git/') === 0 || strpos($path, '.github/') === 0 || strpos($path, 'tests/') === 0) return false;
    if (preg_match('#^(assets|admin|api)/#', $path)) return true;
    return strpos($path, '/') === false && preg_match('/\.(php|html|htm|txt|xml|json|webmanifest|ico|svg)$/i', $path);
}
function yscat_update_apply(array $release): void {
    if (version_compare(ltrim($release['tag'],'vV'), ltrim(yscat_update_version(),'vV'), '<=')) throw new RuntimeException('只允许安装更高版本，禁止重复安装或降级。');
    if (!class_exists('ZipArchive')) throw new RuntimeException('服务器未启用 PHP ZipArchive 扩展，无法安全更新。');
    $root = dirname(__DIR__);
    $storage = $root.'/storage';
    $work = $storage.'/updates/'.bin2hex(random_bytes(8));
    if (!is_dir($work) && !mkdir($work, 0700, true)) throw new RuntimeException('无法创建更新临时目录。');
    $zipPath = $work.'/package.zip';
    $backupPath = $storage.'/backups/update-'.date('Ymd-His').'.zip';
    try {
        $zipData = yscat_update_http($release['zip'], 52428800);
        if (file_put_contents($zipPath, $zipData, LOCK_EX) !== strlen($zipData)) throw new RuntimeException('更新包写入失败。');
        $sumText = yscat_update_http($release['checksum'], 4096);
        if (!preg_match('/^([a-f0-9]{64})\s+\*?site-update\.zip\s*$/i', trim($sumText), $m)) throw new RuntimeException('校验文件格式无效。');
        if (!hash_equals(strtolower($m[1]), hash_file('sha256', $zipPath))) throw new RuntimeException('更新包 SHA-256 校验失败，已取消更新。');

        $zip = new ZipArchive();
        if ($zip->open($zipPath) !== true) throw new RuntimeException('更新包不是有效 ZIP 文件。');
        $stage = $work.'/stage';
        mkdir($stage, 0700, true);
        $files = [];
        for ($i=0; $i<$zip->numFiles; $i++) {
            $stat = $zip->statIndex($i);
            $name = is_array($stat) ? (string)$stat['name'] : '';
            $prefix = 'yscat-website/';
            if (strpos($name, $prefix) !== 0) continue;
            $relative = substr($name, strlen($prefix));
            if ($relative === '' || substr($relative,-1)==='/') continue;
            if (!yscat_update_allowed($relative)) continue;
            $attributes = 0;
            $opsys = 0;
            if ($zip->getExternalAttributesIndex($i, $opsys, $attributes) && $opsys === ZipArchive::OPSYS_UNIX && (($attributes >> 16) & 0170000) === 0120000) throw new RuntimeException('更新包包含符号链接。');
            if (isset($files[$relative])) throw new RuntimeException('更新包包含重复文件路径。');
            $files[$relative] = $i;
            if (count($files) > 1000) throw new RuntimeException('更新包文件数量超过限制。');
            $target = $stage.'/'.$relative;
            $dir = dirname($target);
            if (!is_dir($dir) && !mkdir($dir, 0700, true)) throw new RuntimeException('无法展开更新文件。');
            $in = $zip->getStream($name);
            if (!$in) throw new RuntimeException('无法读取更新包文件。');
            $out = fopen($target,'wb');
            if (!$out) { fclose($in); throw new RuntimeException('无法写入暂存文件。'); }
            $copied = stream_copy_to_stream($in,$out,10485760);
            $complete = feof($in);
            fclose($in); fclose($out);
            if ($copied === false || $copied > 10485760 || !$complete) throw new RuntimeException('更新文件大小异常。');
        }
        $zip->close();
        if (!$files) throw new RuntimeException('更新包没有包含可部署的网站文件。');
        if (!is_dir(dirname($backupPath)) && !mkdir(dirname($backupPath),0700,true)) throw new RuntimeException('无法创建备份目录。');
        $backup = new ZipArchive();
        if ($backup->open($backupPath, ZipArchive::CREATE|ZipArchive::OVERWRITE)!==true) throw new RuntimeException('无法创建更新前备份。');
        $existing = [];
        foreach (array_keys($files) as $relative) {
            $source = $root.'/'.$relative;
            $parts = explode('/', $relative);
            $parent = $root;
            array_pop($parts);
            foreach ($parts as $part) {
                $parent .= '/'.$part;
                if (is_link($parent)) throw new RuntimeException('目标目录包含符号链接，已中止：'.$relative);
            }
            if (is_link($source)) throw new RuntimeException('目标文件是符号链接，已中止：'.$relative);
            if (is_file($source)) {
                if (!$backup->addFile($source,$relative)) throw new RuntimeException('无法备份文件：'.$relative);
                $existing[]=$relative;
            }
        }
        if (!$backup->close()) throw new RuntimeException('更新前备份未能完成。');
        $written = [];
        try {
            foreach (array_keys($files) as $relative) {
                $source = $stage.'/'.$relative;
                $target = $root.'/'.$relative;
                $dir = dirname($target);
                if (!is_dir($dir) && !mkdir($dir,0755,true)) throw new RuntimeException('无法创建目标目录：'.$relative);
                if (is_link($target)) throw new RuntimeException('目标文件是符号链接，已中止：'.$relative);
                $tmp = $target.'.update-'.bin2hex(random_bytes(4));
                if (!copy($source,$tmp) || !rename($tmp,$target)) { @unlink($tmp); throw new RuntimeException('替换文件失败：'.$relative); }
                $written[]=$relative;
            }
            $versionTmp = $root.'/VERSION.update';
            if (file_put_contents($versionTmp,$release['tag']."\n",LOCK_EX)===false || !rename($versionTmp,$root.'/VERSION')) throw new RuntimeException('无法写入版本标记。');
            if (function_exists('opcache_reset')) @opcache_reset();
            yscat_store_set('last_update',['version'=>$release['tag'],'at'=>time(),'backup'=>basename($backupPath)]);
        } catch (Throwable $e) {
            $restore = new ZipArchive();
            if ($restore->open($backupPath)===true) {
                $restore->extractTo($work.'/restore');
                $restore->close();
                foreach ($written as $relative) {
                    $old = $work.'/restore/'.$relative;
                    if (is_file($old)) @copy($old,$root.'/'.$relative); else @unlink($root.'/'.$relative);
                }
            }
            throw new RuntimeException('更新失败，已尝试恢复更新前文件：'.$e->getMessage());
        }
    } finally {
        $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($work,FilesystemIterator::SKIP_DOTS),RecursiveIteratorIterator::CHILD_FIRST);
        foreach ($it as $item) $item->isDir() ? @rmdir($item->getPathname()) : @unlink($item->getPathname());
        @rmdir($work);
    }
}

function yscat_update_is_current(string $current, string $latest): bool {
    return ltrim(trim($current), 'vV') === ltrim(trim($latest), 'vV');
}

$error = '';
$release = null;
$checked = false;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    checkCsrf();
    $action = $_POST['action'] ?? '';
    if ($action === 'check') {
        $checked = true;
        try {
            $release = yscat_update_latest();
        } catch (Throwable $e) {
            $error = $e->getMessage();
        }
    } elseif ($action === 'apply') {
        try {
            // Always re-fetch the latest release immediately before installation.
            $release = yscat_update_latest();
            $current = yscat_update_version();
            if (yscat_update_is_current($current, $release['tag'])) {
                throw new RuntimeException('当前已经是最新版本，无需重复更新。');
            }
            yscat_update_apply($release);
            go('update.php?updated=1');
        } catch (Throwable $e) {
            $error = $e->getMessage();
        }
    } else {
        http_response_code(400);
        exit('Invalid action');
    }
}
$history = yscat_store_get('last_update', []);
layout('系统在线更新',function() use ($release,$error,$history,$checked) {
    $current = yscat_update_version();
    notice($error);
    if (isset($_GET['updated'])) echo '<p class="admin-success">更新已完成。请刷新前台页面检查网站运行情况。</p>';
    echo '<div class="admin-subsection"><h2>版本信息</h2><p>当前版本：<strong>'.esc($current).'</strong></p>';
    echo '<form method="post" class="admin-inline-form">';
    hiddenToken();
    echo '<input type="hidden" name="action" value="check"><button class="admin-btn" type="submit">手动检测更新</button></form>';
    if ($checked && $release) {
        if (yscat_update_is_current($current, $release['tag'])) {
            echo '<p class="admin-success">检测完成：当前已是最新版本（'.esc($release['tag']).'）。</p>';
        } else {
            echo '<p class="admin-hint">检测完成：发现新版本，请查看更新说明后决定是否安装。</p>';
        }
        echo '<p>最新正式版本：<strong>'.esc($release['tag']).'</strong></p><p>'.nl2br(esc(mb_substr($release['body'],0,8000,'UTF-8'))).'</p>';
        echo '<p><a href="'.esc($release['url']).'" target="_blank" rel="noopener noreferrer">查看 GitHub 发布说明</a></p>';
        if (version_compare(ltrim($release['tag'],'vV'), ltrim($current,'vV'), '>')) {
            echo '<form method="post" class="admin-inline-form" onsubmit="return confirm(\'更新前会自动备份程序文件，确定开始在线更新吗？\')">';
            hiddenToken();
            echo '<input type="hidden" name="action" value="apply"><button class="admin-btn admin-btn--primary" type="submit">下载并安装更新</button></form>';
        }
    } elseif ($checked) {
        echo '<p>本次检测未能获取可用版本，请根据上方提示检查网络或稍后重试。</p>';
    } else {
        echo '<p class="admin-hint">点击“手动检测更新”后，系统会连接 GitHub 查询最新正式版本；不会自动安装。</p>';
    }
    echo '</div><div class="admin-subsection"><h2>更新安全说明</h2><ul><li>仅接受本项目 GitHub 正式 Release。</li><li>下载后先校验 SHA-256，再暂存文件。</li><li>更新前备份将被替换的程序文件。</li><li>不会覆盖 storage 数据、管理员账号、搜索配置和上传目录。</li><li>服务器需启用 ZipArchive，并允许 PHP 写入网站程序目录。</li></ul></div>';
    if (is_array($history) && !empty($history['version'])) echo '<p class="admin-hint">最近更新：'.esc((string)$history['version']).' · '.esc(date('Y-m-d H:i',(int)$history['at'])).' · 备份：'.esc((string)$history['backup']).'</p>';
    echo '<p class="admin-hint">更新包来自 GitHub 正式发布版本；开发分支提交不会自动推送到网站。</p>';
},true);
