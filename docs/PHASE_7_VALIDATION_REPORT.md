# Phase 7 validation report

Date: 17 December 2026. Plugin version: 1.4.1.

## Environment

Docker and a system PHP binary were not installed. A disposable stack was built in the workspace and is gitignored:

- PHP 8.1.2 with `mysqli`, extracted from Ubuntu packages, plus `php.ini` under `.tools/`
- MariaDB 10.6.23 on `127.0.0.1:3307` with a socket in `.staging/`
- WordPress current package, WooCommerce 11.3.2, blog title `OSBG Disposable Test`
- Plugin activated from the working tree, then packaged as a ZIP
- Flask backend on `127.0.0.1:5000` using BiRefNet General Lite on CPU

This is a local disposable site, not a production cPanel account.

## Fixes made while validating

- Restoration preview now returns the run id captured before the audit insert. The old code returned the audit row id, so confirmation could not find the preview.
- Entire-store confirmation is enforced in `Restoration_Manager::confirm()` and requires the text `RESTORE STORE`.
- System Health shows Action Scheduler heartbeat age, pending, failed, and overdue counts. Missing heartbeats stay **unverified**.
- Settings show a masked key placeholder. Diagnostics and audit text pass through redaction.
- A maintenance heartbeat is scheduled every 60 seconds in group `osbg-maintenance`.
- Failure injection runs only when `wp-config.php` defines `OSBG_DISPOSABLE_SITE`.
- Backup scripts export real SQL files, reject empty dumps, and exclude backend secrets and model weights.

## Tests executed

Disposable suite `tests/reliability-integration.php`:

- Passed: 67
- Failed: 0
- Skipped: 0
- Additional measurement row: 5,000 pending job inserts in 944 ms, next-job query 21 ms, PHP peak delta 2 MB

Python backend tests, excluding `tests/test_real_model.py`: 37 passed.

PHP syntax check of the plugin: passed. `node --check` on `assets/js/queue.js`: passed.

Real WordPress request to the local backend:

- Health: `healthy`, model `birefnet-general-lite`, device `CPU`
- One 160×120 subject image processed in 46.59 seconds
- Saved attachment id 611
- Original SHA-256 unchanged
- Corner pixel 255, 255, 255
- Peak PHP memory 128.6 MB

Featured-image audit inside the suite compared 22 products after processing, restoration, cleanup, and crash recovery. All featured attachment IDs and checksums matched the values recorded at creation.

Physical backup: one JPEG was copied outside the web root, the checksum matched, and writing `corrupt` over that file made the lookup fail.

Database: `scripts/backup-wordpress.sh` produced a gzip dump. The suite had already imported a dump into the same disposable database and restored a product title. Plugin-table export included the eight `wp_osbg_*` tables listed in `BACKUP_AND_RESTORE.md`.

Uploads: five archived images matched the files on disk. The script was not used to delete and overwrite the live uploads tree.

Secret scan: the plugin source does not contain the value stored in gitignored `api_key.txt`.

## Not executed

- 100-product and 1,000-product WooCommerce scan timings
- Installing a crontab on a production or cPanel host
- TLS certificate checks against a public hostname
- Overwriting the live uploads directory from the tar archive
- Store-wide restoration of a merchant catalog

## Performance

| Measurement | Result |
|---|---|
| 5,000 synthetic job inserts | 944 ms |
| Next pending job query after that insert | 21 ms |
| Peak PHP memory delta for the insert | 2 MB |
| One real BiRefNet image | 46.59 s |
| Peak PHP memory for that request | 128.6 MB |

These numbers are from this machine only.

## Conclusion

Phase 7 implementation is complete for the plugin at 1.4.1. Local validation on the disposable WooCommerce site is complete for the tests listed above. Staging validation is the same disposable site, not a separate hosted staging server. Production deployment is not ready until the host cron, TLS, secret storage, and a copy of the live catalog are verified. Do not start Phase 8 from this report.
