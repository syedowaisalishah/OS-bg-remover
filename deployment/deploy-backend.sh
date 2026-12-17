#!/bin/bash
# Install the working backend tree into a private release directory.
# The Phase 8 archive is copied beside it and is not overwritten.
set -euo pipefail
source "$(dirname "$0")/lib.sh"
ROOT="$(osbg_root)"
bash "$ROOT/deployment/verify-environment.sh"
osbg_confirm_apply
mkdir -p "$OSBG_DEPLOY_ROOT/releases" "$OSBG_DEPLOY_ROOT/shared/config" "$OSBG_DEPLOY_ROOT/shared/models" "$OSBG_DEPLOY_ROOT/shared/logs" "$OSBG_DEPLOY_ROOT/shared/tmp" "$OSBG_DEPLOY_ROOT/backups"
base="$OSBG_DEPLOY_ROOT/releases/v1.0.0-phase8"
if [[ ! -d "$base" ]]; then
	mkdir -p "$base"
	tar -xzf "$ROOT/releases/v1.0.0/os-ai-backend-v1.0.0.tar.gz" -C "$base"
fi
dest="$OSBG_DEPLOY_ROOT/releases/v1.0.0-phase9"
rm -rf "$dest"
mkdir -p "$dest"
tar -C "$ROOT" -cf - \
	--exclude 'ai-backend/venv' \
	--exclude 'ai-backend/.env' \
	--exclude 'ai-backend/production.env' \
	--exclude 'ai-backend/**/__pycache__' \
	--exclude 'ai-backend/**/*.pyc' \
	--exclude 'ai-backend/**/*.onnx' \
	ai-backend | tar -C "$dest" -xf -
echo "Installed source at $dest"
echo "Point the current symlink only after health-check.sh succeeds:"
echo "  ln -sfn $dest/ai-backend $OSBG_DEPLOY_ROOT/current"
