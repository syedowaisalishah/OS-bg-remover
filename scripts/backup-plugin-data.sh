#!/bin/bash
# Export plugin-owned tables when WP-CLI can see them. Image files stay in the uploads backup.
set -euo pipefail
. "$(dirname "$0")/lib/common.sh"
wp_path="${OSBG_WP_PATH:-}"
[ -f "$wp_path/wp-config.php" ] || osbg_die "Set OSBG_WP_PATH to a WordPress root."
wp_cli="${OSBG_WP_CLI:-wp}"
if [ -n "${OSBG_MYSQL_BIN:-}" ]; then
	export PATH="$(dirname "$OSBG_MYSQL_BIN"):$PATH"
fi
tables="$(osbg_php "$wp_cli" --path="$wp_path" db tables --all-tables-with-prefix | awk '/osbg_/')"
[ -n "$tables" ] || osbg_die "No plugin tables were found. Activate the plugin before exporting plugin data."
csv="$(printf '%s\n' "$tables" | paste -sd, -)"
raw="$(osbg_dest plugin-data).sql"
dest="$raw.gz"
osbg_php "$wp_cli" --path="$wp_path" db export "$raw" --add-drop-table --tables="$csv"
gzip -c "$raw" > "$dest"
rm -f "$raw"
[ -s "$dest" ] || osbg_die "Plugin data export is empty."
set +o pipefail
gzip -dc "$dest" | grep -q 'CREATE TABLE'
found=$?
set -o pipefail
[ "$found" -eq 0 ] || osbg_die "Plugin data export does not contain table definitions."
osbg_checksum "$dest"
manifest="${dest%.sql.gz}.manifest"
: > "$manifest"
osbg_manifest_line backup_id "$(basename "${dest%.sql.gz}")" "$manifest"
osbg_manifest_line created_at "$(date -u +%Y-%m-%dT%H:%M:%SZ)" "$manifest"
osbg_manifest_line component plugin-tables "$manifest"
osbg_manifest_line tables "$(printf '%s' "$tables" | tr '\n' ' ')" "$manifest"
osbg_manifest_line file "$(basename "$dest")" "$manifest"
osbg_manifest_line sha256 "$(awk '{print $1}' "$dest.sha256")" "$manifest"
osbg_manifest_line verification passed "$manifest"
osbg_manifest_line note "This export does not contain image bytes." "$manifest"
printf 'created %s\n' "$dest"
