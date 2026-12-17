# Backup and restore

These scripts live in `scripts/`. They write timestamped files under `OSBG_BACKUP_DIR` and refuse to replace an existing file with the same name. They do not print database passwords or API keys. A manifest records filenames and SHA-256 checksums. It does not contain image bytes or credentials.

Set these variables for the local disposable site. Replace the paths on any other machine.

```bash
export OSBG_WP_PATH=/absolute/path/to/wordpress
export OSBG_PHP=/usr/bin/php
export OSBG_PHP_INI=/etc/php/8.1/cli/php.ini   # omit when php already loads mysqli
export OSBG_WP_CLI=/usr/local/bin/wp
export OSBG_MYSQL_BIN=/usr/bin/mariadb         # directory must also contain mariadb-dump
export OSBG_BACKUP_DIR=/absolute/path/to/backups
export LD_LIBRARY_PATH=/path/to/libaio   # only when MariaDB is unpacked outside the system
```

## Commands

```bash
./scripts/backup-wordpress.sh
./scripts/backup-uploads.sh
./scripts/backup-plugin-data.sh
./scripts/backup-ai-backend.sh
./scripts/verify-backup.sh /path/to/backup-file
```

`backup-wordpress.sh` exports the full WordPress database, including WooCommerce rows, attachment metadata, gallery jobs, campaigns, automation events, gallery versions, audit rows, and restoration runs.

`backup-uploads.sh` archives `wp-content/uploads` and keeps the directory structure.

`backup-plugin-data.sh` exports only tables whose names contain `osbg_`. That file is a mapping manifest, not a copy of the images.

`backup-ai-backend.sh` archives the backend source, `requirements.txt`, `gunicorn.conf.py`, and `passenger_wsgi.py`. It excludes `.env`, `production.env`, the virtual environment, logs, uploads, outputs, and model weight files. Model weights for BiRefNet General Lite can be restored from the verified cache used by Rembg (`~/.u2net/birefnet-general-lite.onnx` on this machine). Do not put an unencrypted API key in the archive.

## Restore

`scripts/restore-staging.sh` restores only when `OSBG_DISPOSABLE=1` and `OSBG_WP_PATH` contains `staging` or `disposable`. It will not restore onto an arbitrary path.

```bash
export OSBG_DISPOSABLE=1
./scripts/restore-staging.sh database /path/to/wordpress-db-TIMESTAMP.sql.gz
./scripts/restore-staging.sh uploads /path/to/uploads-TIMESTAMP.tar.gz
```

## Secrets

Keep production `BG_API_KEY` and database passwords outside these archives. Store them in the host's secret store or a root-only file that is not part of the backup tarball. After restoring a server, place the key in `wp-config.php` as `OSBG_API_KEY` or in the backend environment, then test the connection from the plugin settings screen.

## What was verified locally

On 16 December 2026 the disposable site produced a database dump containing `CREATE TABLE` statements, a plugin dump of these tables:

- `wp_osbg_audit`
- `wp_osbg_automation_events`
- `wp_osbg_backups`
- `wp_osbg_campaigns`
- `wp_osbg_gallery_jobs`
- `wp_osbg_gallery_versions`
- `wp_osbg_history`
- `wp_osbg_restore_runs`

The reliability suite imported a database dump back into that disposable site and confirmed a changed product title returned to the dumped value. Five image files extracted from the uploads archive matched the live files by SHA-256. The live uploads directory was not overwritten during that comparison. The AI backend archive contained 49 entries and no `.env`, virtualenv, or `.onnx` files.
