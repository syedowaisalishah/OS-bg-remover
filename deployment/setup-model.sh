#!/bin/bash
# Download the default or explicitly requested models before the first request.
set -euo pipefail
source "$(dirname "$0")/lib.sh"
osbg_confirm_apply
app="${OSBG_APP_DIR:-$OSBG_DEPLOY_ROOT/current}"
export U2NET_HOME="${U2NET_HOME:-$OSBG_DEPLOY_ROOT/shared/models}"
export NUMBA_CACHE_DIR="${NUMBA_CACHE_DIR:-$OSBG_DEPLOY_ROOT/shared/tmp/numba}"
mkdir -p "$U2NET_HOME" "$NUMBA_CACHE_DIR"
cd "$app"
"$app/venv/bin/python" -m app.models_cli "$@"
