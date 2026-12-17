# cPanel cron configuration

Do not install this on a production account until the site owner chooses the PHP and WP-CLI paths. The validation environment did not configure a cPanel crontab.

## Find the binaries

In cPanel Terminal or over SSH:

```bash
which php
which wp
wp --info
```

If `wp` is missing, install WP-CLI into the account home, not the web root:

```bash
curl -O https://raw.githubusercontent.com/wp-cli/builds/gh-pages/phar/wp-cli.phar
php wp-cli.phar --info
```

## Cron job

cPanel → Cron Jobs → once per minute. Replace the paths.

```bash
flock -n /home/USER/osbg-action-scheduler.lock /usr/local/bin/php /home/USER/wp-cli.phar action-scheduler run --path=/home/USER/public_html --batch-size=20 --batches=1 --quiet
```

Some hosts use `ea-php81` or `/opt/cpanel/ea-php81/root/usr/bin/php` instead of `/usr/local/bin/php`. Use the same PHP that has `mysqli`, `curl`, and `gd`.

This one command runs all due Action Scheduler hooks, including:

- `osbg-gallery-processing`
- `osbg-bulk-processing`
- `osbg-automatic-processing`
- `osbg-maintenance`

`flock -n` skips the minute when the previous runner is still working. That prevents overlapping inference. It does not cancel the job that is already running.

## HTTP cron fallback

If WP-CLI is unavailable, disable the built-in pseudo-cron and call `wp-cron.php` once a minute:

```bash
*/1 * * * * curl -s https://example.com/wp-cron.php?doing_wp_cron >/dev/null
```

And in `wp-config.php`:

```php
define( 'DISABLE_WP_CRON', true );
```

HTTP cron is slower and depends on the site answering. Prefer WP-CLI. System Health shows the disable-cron constant and whether a heartbeat has arrived. A constant alone is not a healthy queue.

## After saving the cron

Wait two minutes, then open **OS Background Remover → System Health**. Queue runner should be **healthy** and the last heartbeat should be within three minutes. If it stays **unverified**, the cron user cannot see `wp-config.php` or PHP is missing `mysqli`.
