#!/bin/sh
set -eu
. "$(dirname "$0")/lib/common.sh"
osbg_need sha256sum
target="${1:-}"
[ -n "$target" ] && [ -f "$target" ] || osbg_die "Pass a backup file that has a sibling .sha256 file."
[ -f "$target.sha256" ] || osbg_die "Checksum file is missing."
sha256sum -c "$target.sha256"
printf 'verified %s\n' "$(basename "$target")"
