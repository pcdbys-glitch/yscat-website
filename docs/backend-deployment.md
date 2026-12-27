# Backend deployment (first phase)

This branch is not production-ready until deployed and tested on the actual host.

Requirements: PHP 8.1+, PDO SQLite, mbstring, HTTPS. Configure PHP session storage outside the public web root. Set environment variables in the web server / PHP-FPM pool, not in committed files. `YSCAT_DB` is required for API access; `YSCAT_ADMIN_USER` and `YSCAT_ADMIN_HASH` are read only by the login route, so public config and detail requests do not depend on administrator credentials:

- YSCAT_DB: absolute SQLite file path in a private writable directory outside document root.
- YSCAT_ADMIN_USER: administrator username.
- YSCAT_ADMIN_HASH: output of password_hash() (e.g. php -r 'echo password_hash(readline("Password: "), PASSWORD_DEFAULT);').

Do not use shell history or commit secrets. Back up SQLite with its backup API or a consistent snapshot. Restrict the database and its directory to the PHP service account. Verify the database path cannot be served by the web server. Enable HTTPS; the application does not trust forwarded HTTPS headers automatically, so configure the reverse proxy and PHP-FPM correctly. Set session.use_strict_mode=1, session.use_only_cookies=1 and a private session save path. Login limiting uses REMOTE_ADDR; shared reverse-proxy addresses may cause shared limits. Configure the web server to supply a trustworthy client address, never trust user-provided forwarding headers directly.

API: GET session, POST login, POST logout, GET config, authenticated GET/PUT admin/config. Mutations require X-CSRF-Token obtained from session or login. Public config currently only exposes non-secret text fields.

Remaining work: connect public pages to config, migrate captcha and content APIs, implement password rotation and session expiry, add automated and deployment integration tests. Do not use the old static admin script or publish this branch as a finished release.

## Content detail proxy

Set `YSCAT_CONTENT_API` to the exact trusted HTTPS AppleCMS API endpoint (without query string), e.g. `https://example.invalid/api.php/provide/vod/`. This is a deployment example, not the actual upstream. Enable PHP HTTPS stream access and verify TLS. The proxy requests detail by numeric ID, disables redirects, limits the response to 1 MiB and uses a five-second timeout. Test a known ID, nonexistent ID and invalid ID before release. This endpoint is read-only and does not provide search or captcha verification.

## Automated checks

The backend maintenance branch runs `.github/workflows/backend-checks.yml` on push. It checks PHP and JavaScript syntax, public configuration, login/CSRF, settings persistence, invalid detail IDs and unauthorized writes. These smoke tests use a temporary SQLite database and do not contact the real content provider. A passing workflow does not verify production proxy routing, captcha, or the live AppleCMS response.
