# 影视猫网站

影视猫是独立的影视搜索与导航站点，包含首页、搜索结果页、影片详情页和 PHP 管理后台。前台使用 PHP 输出页面并配合原生 HTML/CSS/JavaScript，后台与 API 使用 PHP 文件存储，不依赖 SQLite、MySQL 或 PDO 数据库。

## 页面与请求流程

- `index.php`：正式首页，服务端输出首页内容、搜索入口、最近浏览与分类导航。
- `search.php`：正式搜索结果页。首页通过同源 `sessionStorage` 一次性传递关键词，不把关键词写入 URL；搜索页只消费这次传递，任意 `?q=` 参数不会自动触发搜索。
- `detail.php?id=影片ID`：正式影片详情页，由 PHP 输出影片信息；播放按钮跳转到主站对应影片详情。
- `index.html` 与 `xq.html?id=影片ID`：旧版静态入口兼容页，分别转到 `index.php` 与 `detail.php`，保留旧链接可访问性。
- `admin/`：PHP 管理后台。首次安装必须提供一次性安装密钥，创建管理员后可管理网站文字设置和搜索服务。
- `api/index.php`：公开搜索/详情 API 与后台 JSON API。
- `storage/data/state.php`：保存管理员凭据、网站设置、搜索设置和统计；目录由 PHP 首次请求时创建。

搜索流程为：搜索页读取首页传入的关键词 → 请求 `api/index.php?route=search/config` → 若启用了人机验证则先获取票据 → POST `api/index.php?route=search` → PHP 服务端请求 AppleCMS Provide API → 返回清洗后的结果。新安装默认关闭人机验证，因此不需要先创建后台账号才能搜索；但 PHP 必须能写入 `storage/data/`，因为限流和统计使用文件存储。

默认内容 API：

`https://ysmao.cc/api.php/provide/vod/`

搜索使用 `ac=list&wd=关键词&pg=1&pagesize=30`，详情使用 `ac=detail&ids=影片ID`。可通过后台「搜索服务」修改，并使用服务器端连接测试确认生产主机能否访问该接口。

## 环境要求

- PHP 7.2 或更新版本。
- PHP `mbstring` 扩展。
- PHP `ZipArchive` 扩展（后台在线更新需要）。
- PHP-FPM/Web 服务器用户能够创建并写入站点根目录下的 `storage/data/`。
- PHP 启用了 HTTPS 出站访问。
- 站点和内容 API 使用 HTTPS。

不需要安装 SQLite、MySQL 或 PDO 数据库扩展。

## 部署

1. 将仓库文件部署到站点根目录。
2. 确认 PHP-FPM 用户能够写入 `storage/data/`；不要给整个站点开放写权限。
3. 在宝塔 Nginx 的站点 `server { }` 配置中禁止访问存储目录：

   ```nginx
   location ^~ /storage/ {
       deny all;
       return 404;
   }
   ```

4. 重新加载 Nginx。
5. 首次访问 `/admin/install.php` 一次，让程序创建 `storage/data/`；在该目录创建 `install.key`，写入至少32位随机字符串（也可设置 PHP-FPM 环境变量 `YSCAT_INSTALL_KEY`）。
6. 刷新安装页，输入一次性密钥并创建管理员。使用文件密钥时，安装成功后程序会自动删除 `install.key`；使用环境变量时，安装后请移除该变量。
7. 登录后台，在「搜索服务」中测试默认内容 API；确认可访问后再按需修改配置或启用人机验证。

管理员安装密钥只保护首次后台创建；前台搜索不需要安装后台或提供该密钥。

Apache 环境需允许 `storage/.htaccess` 生效。存储目录必须被 Web 服务器禁止直接访问。

## 后台在线更新

后台新增「系统更新」页面。在线更新只读取本仓库 GitHub 正式 Release，不跟随开发分支；发布版本时推送符合 `v主版本.次版本.修订版本` 格式的 Git tag（例如 `v0.2.0`），GitHub Actions 会生成 `site-update.zip` 和 SHA-256 校验文件并附加到 Release。

更新前请确保 PHP-FPM 用户对网站程序目录有写权限，并启用 `ZipArchive`。更新器会校验 SHA-256、暂存文件并备份将要替换的程序文件；`storage/`、管理员凭据、站点配置和统计数据不会被更新包覆盖。备份保存在 `storage/backups/`，请在服务器侧限制该目录的 Web 访问，并定期清理旧备份。

**首次启用仍需人工部署一次包含更新器的版本**，因为旧网站尚不存在在线更新入口。之后才可从后台执行在线更新。更新器只部署 `assets/`、`admin/`、`api/` 和允许的站点根文件，不会把测试、工作流或开发文档部署到网站目录。

## 人机验证

人机验证默认关闭。启用前必须在后台配置对应服务的密钥：

- CaptchaLa：前端只接收 App Key，App Secret 仅保存在 PHP 文件存储中；服务端向官方验证 API 校验一次性票据。
- VAPTCHA：VID 用于前端初始化，VKEY 仅保存在服务端；服务端根据 SDK 返回的 `token/knock/dfu/ip` 与 VKEY 校验签名，并防止短时间重复使用。

不要把任何服务端密钥写入前端 JavaScript、HTML 或公开配置接口。

## 自动化检查

GitHub Actions 对 PHP 7.2 和 8.2 执行 PHP 语法与 API 冒烟测试，执行 JavaScript 语法检查和首页到搜索页的关键词传递回归测试。CI 使用本地模拟内容 API；它能验证本站请求链路和数据处理，但不能证明生产服务器的 DNS、TLS、目录权限或真实内容 API 可用。

生产内容 API 的连通性应通过后台「搜索服务」中的服务器端连接测试确认。


## APP 下载入口与防刷

详情页的「下载 APP」按钮统一进入 `api/index.php?route=app/download`。后台「APP 下载」仅保存 HTTPS 下载源，不把下载源硬编码进前端；下载请求按客户端直连 IP 限流（默认每 60 秒最多 5 次），并记录本站下载入口请求次数。限流设置可在「安全与限流」中调整。

本站只负责签发跳转，不代理 APK 文件，避免下载流量占用 PHP 主机带宽。**注意：HTTP 302 跳转后，最终下载地址对访问者可见，任何公开下载地址都可能被复制或直接访问；本站限流只能限制本站入口，不能限制绕过本站直接访问源站的流量。** 若需要限制最终文件的转发/盗链，应将 APK 放在支持 Token/签名 URL、到期策略和 CDN 侧限速的对象存储/CDN 上，并在后台配置其签名下载入口。不要将 APK 放在公开、无限制的本站 PHP 代理接口后面。
