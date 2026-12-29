# Backend deployment

This branch uses a PHP file store. It does not require SQLite, MySQL, or PDO database drivers.

## Requirements

- PHP 7.2 or newer.
- PHP-FPM/web-server user can create and write `storage/data/`.
- PHP `mbstring` extension (required for UTF-8 validation and content processing).
- HTTPS for the site and content API.
- PHP HTTPS stream access enabled.

## Storage and first setup

The application stores administrator credentials and settings in `storage/data/state.php`. First visit `/admin/install.php` once to create `storage/data/`, then place a random secret of at least 32 characters in `storage/data/install.key` (or set the PHP-FPM environment variable `YSCAT_INSTALL_KEY`). Refresh the installer and enter that one-time key to create the first administrator. A file-based key is deleted automatically after successful installation; remove the environment variable manually if you used one. The password is stored using `password_hash()`. Do not make the whole site writable; only the storage directory needs write access.

The installer remains locked when no valid setup key exists. Public search does not require an admin account or an installation key.

For Nginx (宝塔), deny direct requests to `/storage/` in the site's server block:

```nginx
location ^~ /storage/ {
    deny all;
    return 404;
}
```

The PHP state file returns a PHP array and does not print its contents when requested directly, but the web-server deny rule is still required.

## Search service

The search proxy uses the AppleCMS Provide API. The default endpoint is:

`https://ysmao.cc/api.php/provide/vod/`

Search uses `ac=list&wd=关键词&pg=1&pagesize=30`; detail lookup uses `ac=detail&ids=影片ID`. Configure or change the endpoint in **后台 → 搜索服务**. The endpoint must be HTTPS and must not include a query string.

Human verification is disabled by default so a fresh installation can search immediately. Enable CaptchaLa or VAPTCHA only after entering the corresponding credentials in the search service settings. Secret keys are stored only in the private PHP file store and are never included in public configuration responses.

Search statistics count only successful searches that return at least one valid result. Empty results and failed requests are not counted.

Public search requests are limited to 10 per minute per `REMOTE_ADDR`; detail lookups are limited to 30 per minute. If the site is behind Cloudflare or another reverse proxy, configure the web server to set `REMOTE_ADDR` to the verified client IP using only trusted proxy ranges. Do not trust arbitrary `X-Forwarded-For` values.

## Automated checks

GitHub Actions runs PHP syntax checks on PHP 7.2 and 8.2, JavaScript syntax checks, and API smoke tests. Automated tests do not prove that the production content provider is online or that the production server has correct DNS, TLS, and filesystem permissions. Test the configured endpoint from the live site after deployment.
