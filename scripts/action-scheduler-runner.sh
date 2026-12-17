#!/bin/sh
# Run Action Scheduler once for every plugin group. A lock prevents overlapping runs.
# This does not install a production crontab. Set OSBG_INSTALL_CRON=1 only on a machine you intend to schedule.
set -eu
wp_path="${OSBG_WP_PATH:-}"
[ -f "$wp_path/wp-config.php" ] || { printf 'error: set OSBG_WP_PATH\n' >&2; exit 1; }
php_bin="${OSBG_PHP:-php}"
php_ini="${OSBG_PHP_INI:-}"
wp_cli="${OSBG_WP_CLI:-wp}"
wp_cli="$(command -v "$wp_cli")" || { printf 'error: WP-CLI is not available\n' >&2; exit 1; }
lock="${OSBG_RUNNER_LOCK:-/tmp/osbg-action-scheduler.lock}"
run_wp() {
	if [ -n "$php_ini" ]; then
		"$php_bin" -c "$php_ini" "$wp_cli" "$@"
	else
		"$php_bin" "$wp_cli" "$@"
	fi
}
(
	flock -n 9 || { printf 'runner already active\n'; exit 0; }
	groups="$(run_wp --path="$wp_path" eval '
		foreach ( array( "osbg-automatic-processing", "osbg-gallery-processing", "osbg-bulk-processing", "osbg-maintenance" ) as $group ) {
			if ( ActionScheduler::store()->query_actions( array( "group" => $group, "status" => "pending", "per_page" => 1 ) ) ) {
				echo $group . PHP_EOL;
			}
		}
	')"
	failed=0
	for group in $groups; do
		if ! run_wp --path="$wp_path" action-scheduler run --group="$group" --batch-size=5 --batches=1 --quiet; then
			printf 'Action Scheduler failed for %s\n' "$group" >&2
			failed=1
		fi
	done
	exit "$failed"
) 9>"$lock"
if [ "${OSBG_INSTALL_CRON:-}" = "1" ]; then
	printf 'error: production cron installation is not performed by this script\n' >&2
	exit 2
fi
