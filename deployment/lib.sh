#!/bin/bash
# Shared helpers. These scripts prepare a deployment. They do not contact a server
# unless OSBG_DEPLOY_CONFIRM=apply and OSBG_DEPLOY_ROOT is an absolute directory.
set -euo pipefail

osbg_root() {
	cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd
}

osbg_need() {
	command -v "$1" >/dev/null 2>&1 || { echo "Missing command: $1" >&2; exit 1; }
}

osbg_confirm_apply() {
	if [[ "${OSBG_DEPLOY_CONFIRM:-}" != "apply" ]]; then
		echo "Dry run only. No files were installed and no server was contacted."
		echo "On the VPS, set OSBG_DEPLOY_ROOT to an absolute private directory and OSBG_DEPLOY_CONFIRM=apply."
		exit 0
	fi
	case "${OSBG_DEPLOY_ROOT:-}" in
		/*) ;;
		*) echo "OSBG_DEPLOY_ROOT must be an absolute path." >&2; exit 1 ;;
	esac
	if [[ "$OSBG_DEPLOY_ROOT" == "/" || "$OSBG_DEPLOY_ROOT" == "/home" || "$OSBG_DEPLOY_ROOT" == "/var" ]]; then
		echo "Refusing to use $OSBG_DEPLOY_ROOT as the application root." >&2
		exit 1
	fi
}
