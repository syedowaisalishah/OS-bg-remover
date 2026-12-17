#!/bin/sh
# Shared helpers for local backup scripts. They refuse to print credential values.
set -eu

osbg_die() {
	printf 'error: %s\n' "$1" >&2
	exit 1
}

osbg_need() {
	command -v "$1" >/dev/null 2>&1 || osbg_die "Required command is not available: $1"
}

osbg_stamp() {
	date -u +%Y%m%dT%H%M%SZ
}

osbg_dest() {
	name="$1"
	root="${OSBG_BACKUP_DIR:-}"
	[ -n "$root" ] || osbg_die "Set OSBG_BACKUP_DIR to an existing backup directory."
	[ -d "$root" ] || osbg_die "Backup directory does not exist."
	printf '%s/%s-%s' "$root" "$name" "$(osbg_stamp)"
}

osbg_checksum() {
	file="$1"
	osbg_need sha256sum
	sha256sum "$file" > "$file.sha256"
	sha256sum -c "$file.sha256" >/dev/null
}

osbg_manifest_line() {
	printf '%s=%s\n' "$1" "$2" >> "$3"
}

osbg_php() {
	if [ -n "${OSBG_PHP_INI:-}" ]; then
		"${OSBG_PHP:-php}" -c "$OSBG_PHP_INI" "$@"
	else
		"${OSBG_PHP:-php}" "$@"
	fi
}
