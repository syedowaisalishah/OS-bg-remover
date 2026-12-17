#!/bin/bash
set -euo pipefail
source "$(dirname "$0")/lib.sh"
osbg_confirm_apply
: "${OSBG_CONFIG_ARCHIVE:?Set OSBG_CONFIG_ARCHIVE to a backup created by backup-config.sh.}"
mkdir -p "$OSBG_DEPLOY_ROOT/shared/config"
tar -xzf "$OSBG_CONFIG_ARCHIVE" -C "$OSBG_DEPLOY_ROOT/shared/config"
chmod 600 "$OSBG_DEPLOY_ROOT/shared/config/"*
echo "Configuration restored. Restart the service."
