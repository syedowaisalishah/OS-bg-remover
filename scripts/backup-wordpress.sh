#!/bin/bash
# Export a WordPress database. Credentials stay in the process environment and are not written to the manifest.
set -euo pipefail
. "$(dirname "$0")/lib/common.sh"
osbg_need gzip
if [ -n "${OSBG_MYSQL_BIN:-}" ]; then
	export PATH="$(dirname "$OSBG_MYSQL_BIN"):$PATH"
fi
wp_path="${OSBG_WP_PATH:-}"
[ -n "$wp_path" ] && [ -f "$wp_path/wp-config.php" ] || osbg_die "Set OSBG_WP_PATH to a WordPress root."
raw="$(osbg_dest wordpress-db).sql"
dest="$raw.gz"
if command -v wp >/dev/null 2>&1 && [ -z "${OSBG_WP_CLI:-}" ]; then
	wp --path="$wp_path" db export "$raw" --add-drop-table
else
	wp_cli="${OSBG_WP_CLI:-}"
	[ -n "$wp_cli" ] && [ -f "$wp_cli" ] || osbg_die "WP-CLI was not found. Set OSBG_WP_CLI or install wp."
	osbg_php "$wp_cli" --path="$wp_path" db export "$raw" --add-drop-table
fi
gzip -c "$raw" > "$dest"
rm -f "$raw"
[ -s "$dest" ] || osbg_die "Database export is empty."
set +o pipefail
gzip -dc "$dest" | grep -q 'CREATE TABLE'
found=$?
set -o pipefail
[ "$found" -eq 0 ] || osbg_die "Database export does not contain table definitions."
osbg_checksum "$dest"
manifest="${dest%.sql.gz}.manifest"
: > "$manifest"
osbg_manifest_line backup_id "$(basename "${dest%.sql.gz}")" "$manifest"
osbg_manifest_line created_at "$(date -u +%Y-%m-%dT%H:%M:%SZ)" "$manifest"
osbg_manifest_line component wordpress-database "$manifest"
osbg_manifest_line file "$(basename "$dest")" "$manifest"
osbg_manifest_line sha256 "$(awk '{print $1}' "$dest.sha256")" "$manifest"
osbg_manifest_line verification passed "$manifest"
osbg_manifest_line credentials excluded "$manifest"
printf 'created %s\n' "$dest"
