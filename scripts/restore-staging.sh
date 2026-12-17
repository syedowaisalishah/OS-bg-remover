#!/bin/sh
# Restore a database or uploads archive only into a path marked as disposable.
set -eu
. "$(dirname "$0")/lib/common.sh"
[ "${OSBG_DISPOSABLE:-}" = "1" ] || osbg_die "Set OSBG_DISPOSABLE=1. This script does not restore onto a live site."
wp_path="${OSBG_WP_PATH:-}"
case "$wp_path" in
	*staging*|*disposable*) ;;
	*) osbg_die "OSBG_WP_PATH must point at a staging or disposable WordPress directory." ;;
esac
kind="${1:-}"
file="${2:-}"
[ -f "$file" ] || osbg_die "Backup file was not found."
if [ -f "$file.sha256" ]; then
	sha256sum -c "$file.sha256"
fi
wp_cli="${OSBG_WP_CLI:-wp}"
case "$kind" in
	database)
		gzip -dc "$file" | osbg_php "$wp_cli" --path="$wp_path" db import -
		;;
	uploads)
		tar -tzf "$file" >/dev/null
		tar -xzf "$file" -C "$wp_path/wp-content"
		;;
	*)
		osbg_die "Use: restore-staging.sh database|uploads <backup-file>"
		;;
esac
printf 'restored %s into %s\n' "$kind" "$wp_path"
