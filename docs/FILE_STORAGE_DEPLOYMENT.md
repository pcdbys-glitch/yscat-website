# PHP file storage deployment

This revision does not use SQLite, MySQL, or another database. The admin UI and API share one store at `storage/data/state.php`.

## Requirements

- PHP 7.2 or newer (the CI matrix checks PHP 7.2 and 8.2).
- The `mbstring` extension is required for UTF-8 validation and content-field processing.
- PHP-FPM/web-server user can create and write `storage/data/`.
- No PDO SQLite extension is required.

## Permissions

The application creates `storage/data/` on first request with restrictive permissions and writes the state file with mode 0600 where the host permits it. The PHP-FPM user must own the directory or have write permission. Do not make the whole site writable.

If the directory cannot be created automatically, create `storage/data` in the site root and grant write access to that directory only.

## Nginx (宝塔)

Add this rule inside the site's `server { }` block, then reload Nginx:

```nginx
location ^~ /storage/ {
    deny all;
    return 404;
}
```

Keep the existing PHP-FPM handler for the rest of the site. The rule prevents HTTP access to state files, lock files, and temporary files. The PHP state file itself also returns an empty PHP value rather than printing its contents when executed.

## Apache

The repository includes `storage/.htaccess` with `Require all denied`. Ensure Apache allows overrides for this directory.

## First login

Open `/admin/install.php` once to create `storage/data/`, then create `storage/data/install.key` containing a random string of at least 32 characters. Refresh the installer and enter this key to create the administrator account. The file-based key is deleted after a successful install. Alternatively, set `YSCAT_INSTALL_KEY` in the PHP-FPM environment and remove it after installation. Without a valid key the installer stays locked; public search remains available without installing the admin backend.

If an earlier SQLite installation was never completed, no account is migrated: the new file store starts fresh. Existing SQLite files are not read or deleted by this version; back them up before removing them manually.

## Troubleshooting

If the admin reports that storage is unavailable, check the PHP-FPM error log and confirm that the PHP-FPM user can write to `storage/data/`. Database extensions and database credentials are not involved.
