#!/bin/bash
set -euo pipefail
source "$(dirname "$0")/lib.sh"
osbg_confirm_apply
app="${OSBG_APP_DIR:-$OSBG_DEPLOY_ROOT/current}"
python="${PYTHON_EXECUTABLE:-python3}"
"$python" -m venv "$app/venv"
"$app/venv/bin/python" -m pip install --upgrade pip
"$app/venv/bin/pip" install -r "$app/requirements.txt"
"$app/venv/bin/pip" check
"$app/venv/bin/python" -c 'import flask, PIL, rembg, onnxruntime, gunicorn; print("imports_ok")'
