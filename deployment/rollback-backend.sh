#!/bin/bash
set -euo pipefail
source "$(dirname "$0")/lib.sh"
osbg_confirm_apply
previous="$OSBG_DEPLOY_ROOT/releases/v1.0.0-phase8/ai-backend"
if [[ ! -d "$previous" ]]; then
	echo "The Phase 8 release directory is not present at $previous" >&2
	exit 1
fi
ln -sfn "$previous" "$OSBG_DEPLOY_ROOT/current"
echo "current now points at the Phase 8 tree. Restart the service, then run health-check.sh."
