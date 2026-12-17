#!/bin/sh
set -eu
. "$(dirname "$0")/lib/common.sh"
osbg_need tar
wp_path="${OSBG_WP_PATH:-}"
uploads="$wp_path/wp-content/uploads"
[ -d "$uploads" ] || osbg_die "Uploads directory was not found. Set OSBG_WP_PATH."
dest="$(osbg_dest uploads).tar.gz"
tar -C "$wp_path/wp-content" -czf "$dest" uploads
[ -s "$dest" ] || osbg_die "Uploads archive is empty."
osbg_checksum "$dest"
manifest="${dest%.tar.gz}.manifest"
: > "$manifest"
osbg_manifest_line backup_id "$(basename "${dest%.tar.gz}")" "$manifest"
osbg_manifest_line created_at "$(date -u +%Y-%m-%dT%H:%M:%SZ)" "$manifest"
osbg_manifest_line component wordpress-uploads "$manifest"
osbg_manifest_line file "$(basename "$dest")" "$manifest"
osbg_manifest_line sha256 "$(awk '{print $1}' "$dest.sha256")" "$manifest"
osbg_manifest_line verification passed "$manifest"
printf 'created %s\n' "$dest"
