#!/bin/bash
set -euo pipefail
source "$(dirname "$0")/lib.sh"
osbg_confirm_apply
stamp="$(date -u +%Y%m%dT%H%M%SZ)"
dest="$OSBG_DEPLOY_ROOT/backups/config-$stamp.tar.gz"
tar -C "$OSBG_DEPLOY_ROOT/shared/config" -czf "$dest" .
chmod 600 "$dest"
echo "Config archive: $dest"
echo "This archive can contain API key hashes. Store it outside the VPS as well."
