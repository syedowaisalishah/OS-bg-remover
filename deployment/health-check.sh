#!/bin/bash
set -euo pipefail
url="${OSBG_HEALTH_URL:-http://127.0.0.1:5000/api/v1/health}"
body="$(curl --fail --silent --show-error --max-time 20 "$url")"
printf '%s\n' "$body"
printf '%s\n' "$body" | grep -q '"status"' || { echo "Health response has no status." >&2; exit 1; }
