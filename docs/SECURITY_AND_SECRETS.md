# Security and secrets

## Where the API key may live

- `OSBG_API_KEY` in `wp-config.php`, which overrides the saved option.
- The WordPress option `osbg_settings` when the constant is not defined. The settings field is a password input. Its placeholder shows twelve asterisks and the last four characters. A disposable test key ending in `-key` is shown as `************-key`. The full key is not placed in the HTML value.
- The backend environment `BG_API_KEY`, or `ai-backend/.env`, which is gitignored.

## Where the key must not appear

Diagnostic JSON and text downloads remove the settings key and run every string through redaction. Audit details are redacted before insert. Queue JavaScript receives only an admin AJAX URL and a nonce. Localized admin scripts do not receive the key.

A scan of `wordpress-plugin/os-ai-background-remover` PHP, JavaScript, CSS, Markdown, text, and JSON files found no copy of the local `api_key.txt` value. That file is listed in `.gitignore` and is not a tracked object. `ai-backend/.env` and `production.env` are gitignored. The backend backup archive excluded them.

## Rotation

If a key was ever pasted into a ticket, shell history, or a committed file, create a new backend key and update WordPress. Do not commit the new value. This validation did not print the contents of `api_key.txt` or `.env`.

## Restoration and cleanup authority

Backup, restoration, queue control, cleanup, and diagnostic download require `manage_options`, `manage_woocommerce`, and `upload_files`, plus the `osbg_reliability` nonce. A subscriber account on the disposable site was rejected. Store-wide restoration also requires the confirmation text `RESTORE STORE`.

## Filesystem

Physical backups stay off until the directory `realpath` is writable and outside the WordPress root. A path inside the web root is rejected. An `.htaccess` file is not treated as protection. Backup file lookup accepts only a 64-character checksum, then checks that the real path stays inside the backup directory and that the SHA-256 matches. Temporary cleanup deletes only `osbg-*` files inside `uploads/osbg-private-tmp`.

## Diagnostic exports

Reports include versions, circuit state, queue counts, storage numbers, and recent audit rows. They omit the API key. They are still admin-only downloads. Do not attach a report that you have edited to include a key or a customer export.
