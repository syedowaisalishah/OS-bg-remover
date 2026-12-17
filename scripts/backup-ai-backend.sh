#!/bin/sh
# Archive the AI backend source without secrets, virtual environments, or model weights.
set -eu
. "$(dirname "$0")/lib/common.sh"
osbg_need tar
root="$(CDPATH= cd -- "$(dirname "$0")/.." && pwd)"
src="$root/ai-backend"
[ -d "$src" ] || osbg_die "AI backend directory was not found."
dest="$(osbg_dest ai-backend).tar.gz"
archive="$(basename "$dest")"
tar -C "$root" -czf "$dest" \
	--exclude='ai-backend/venv' \
	--exclude='ai-backend/.env' \
	--exclude='ai-backend/production.env' \
	--exclude='ai-backend/logs' \
	--exclude='ai-backend/outputs' \
	--exclude='ai-backend/uploads' \
	--exclude='ai-backend/**/__pycache__' \
	--exclude='ai-backend/**/*.onnx' \
	--exclude='ai-backend/**/*.pt' \
	--exclude='ai-backend/**/*.bin' \
	ai-backend
osbg_checksum "$dest"
manifest="${dest%.tar.gz}.manifest"
: > "$manifest"
osbg_manifest_line backup_id "$(basename "${dest%.tar.gz}")" "$manifest"
osbg_manifest_line created_at "$(date -u +%Y-%m-%dT%H:%M:%SZ)" "$manifest"
osbg_manifest_line component ai-backend-source "$manifest"
osbg_manifest_line file "$archive" "$manifest"
osbg_manifest_line sha256 "$(awk '{print $1}' "$dest.sha256")" "$manifest"
osbg_manifest_line verification passed "$manifest"
osbg_manifest_line secrets excluded "$manifest"
osbg_manifest_line models excluded "$manifest"
printf 'created %s\n' "$dest"
