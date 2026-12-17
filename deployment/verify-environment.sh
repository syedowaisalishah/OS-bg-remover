#!/bin/bash
set -euo pipefail
source "$(dirname "$0")/lib.sh"
ROOT="$(osbg_root)"
cd "$ROOT/releases/v1.0.0"
sha256sum -c SHA256SUMS.txt
echo "Release checksums match."
osbg_need python3
python3 --version
echo "Disk:"
df -h "$ROOT" | awk 'NR==1 || NR==2 {print}'
if [[ -n "${OSBG_SSH_HOST:-}" ]]; then
	echo "OSBG_SSH_HOST is set. This script does not open that connection."
else
	echo "No OSBG_SSH_HOST is set. Server inspection was not performed."
fi
echo "Phase 8 archive is the rollback baseline. Phase 9 website keys live in the working tree."
