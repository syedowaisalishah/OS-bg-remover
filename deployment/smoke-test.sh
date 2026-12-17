#!/bin/bash
# Reads the API key from OSBG_API_KEY_FILE, not from the command line.
set -euo pipefail
: "${OSBG_API_URL:?Set OSBG_API_URL to the HTTPS origin, with no path.}"
: "${OSBG_API_KEY_FILE:?Set OSBG_API_KEY_FILE to a mode 600 file containing only the key.}"
: "${OSBG_SMOKE_IMAGE:?Set OSBG_SMOKE_IMAGE to a local JPEG, PNG, or WebP.}"
key="$(tr -d '\r\n' < "$OSBG_API_KEY_FILE")"
[[ "$key" =~ ^[!-~]{1,512}$ ]] || { echo 'The API key file must contain one printable key.' >&2; exit 1; }
printf 'X-API-Key: %s\n' "$key" | curl --fail --silent --show-error --max-time 180 \
	-X POST "$OSBG_API_URL/api/v1/remove-background" \
	-H @- \
	-F "image=@${OSBG_SMOKE_IMAGE}" \
	-F "background=#FFFFFF" \
	-F "format=JPEG" \
	-F "model=${OSBG_SMOKE_MODEL:-u2netp}" \
	--output "${OSBG_SMOKE_OUTPUT:-processed-smoke.jpg}"
echo "Wrote ${OSBG_SMOKE_OUTPUT:-processed-smoke.jpg}"
