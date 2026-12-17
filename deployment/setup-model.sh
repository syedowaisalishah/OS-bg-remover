#!/bin/bash
# Download BiRefNet General Lite into U2NET_HOME before the first customer request.
set -euo pipefail
source "$(dirname "$0")/lib.sh"
osbg_confirm_apply
app="${OSBG_APP_DIR:-$OSBG_DEPLOY_ROOT/current}"
export U2NET_HOME="${U2NET_HOME:-$OSBG_DEPLOY_ROOT/shared/models}"
export NUMBA_CACHE_DIR="${NUMBA_CACHE_DIR:-$OSBG_DEPLOY_ROOT/shared/tmp/numba}"
mkdir -p "$U2NET_HOME" "$NUMBA_CACHE_DIR"
"$app/venv/bin/python" - << 'PY'
from rembg.sessions.birefnet_general_lite import BiRefNetSessionGeneralLite
path = BiRefNetSessionGeneralLite.download_models()
print("model_ready", path.rsplit("/", 1)[-1])
PY
