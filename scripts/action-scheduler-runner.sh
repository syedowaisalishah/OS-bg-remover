#!/bin/sh
# Run Action Scheduler once for every plugin group. A lock prevents overlapping runs.
# This does not install a production crontab. Set OSBG_INSTALL_CRON=1 only on a machine you intend to schedule.
set -eu
wp_path="${OSBG_WP_PATH:-}"
[ -f "$wp_path/wp-config.php" ] || { printf 'error: set OSBG_WP_PATH\n' >&2; exit 1; }
php_bin="${OSBG_PHP:-php}"
php_ini="${OSBG_PHP_INI:-}"
wp_cli="${OSBG_WP_CLI:-wp}"
lock="${OSBG_RUNNER_LOCK:-/tmp/osbg-action-scheduler.lock}"
php_cmd="$php_bin"
if [ -n "$php_ini" ]; then
	php_cmd="$php_bin -c $php_ini"
fi
(
	flock -n 9 || { printf 'runner already active\n'; exit 0; }
	for group in osbg-automatic-processing osbg-gallery-processing osbg-bulk-processing osbg-maintenance; do
		# shellcheck disable=SC2086
		$php_cmd "$wp_cli" --path="$wp_path" action-scheduler run --group="$group" --batch-size=5 --batches=1 >/dev/null 2>&1 || true
	done
) 9>"$lock"
if [ "${OSBG_INSTALL_CRON:-}" = "1" ]; then
	printf 'error: production cron installation is not performed by this script\n' >&2
	exit 2
fi
