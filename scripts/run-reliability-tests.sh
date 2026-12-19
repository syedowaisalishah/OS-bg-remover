#!/usr/bin/env bash
# Run the checks that are safe on this machine.
# Destructive WooCommerce tests run only when OSBG_DISPOSABLE=1 and OSBG_WP_PATH contains "staging" or "disposable".
set -euo pipefail
root="$(CDPATH= cd -- "$(dirname "$0")/.." && pwd)"
php_bin="${OSBG_PHP:-php}"
python_bin="$root/ai-backend/.venv/bin/python"
if [ ! -x "$python_bin" ]; then
	python_bin="$root/ai-backend/venv/bin/python"
fi
fail=0

if command -v "$php_bin" >/dev/null 2>&1 || [ -x "$php_bin" ]; then
	find "$root/wordpress-plugin/os-ai-background-remover" -name '*.php' -print0 | while IFS= read -r -d '' file; do
		if [ -n "${OSBG_PHP_INI:-}" ]; then
			"$php_bin" -c "$OSBG_PHP_INI" -l "$file" >/dev/null
		else
			"$php_bin" -l "$file" >/dev/null
		fi
	done
	printf 'php syntax: checked\n'
else
	printf 'php syntax: skipped, PHP was not found\n'
	fail=1
fi

if command -v node >/dev/null 2>&1; then
	find "$root/wordpress-plugin/os-ai-background-remover/assets/js" -name '*.js' -print0 | while IFS= read -r -d '' file; do
		node --check "$file"
	done
	printf 'javascript syntax: checked\n'
fi

if [ -x "$python_bin" ]; then
	( cd "$root/ai-backend" && NUMBA_CACHE_DIR="${NUMBA_CACHE_DIR:-/tmp/osbg-numba}" "$python_bin" -m pytest -q -m 'not integration' )
	printf 'python backend tests: completed\n'
else
	printf 'python backend tests: skipped, virtualenv was not found\n'
fi

python3 - "$root" << 'PY'
import pathlib, sys
root = pathlib.Path(sys.argv[1])
key_file = root / "api_key.txt"
needles = []
if key_file.is_file():
    value = key_file.read_text().strip()
    if len(value) >= 8:
        needles.append(value)
if not needles:
    print("secret scan: skipped, no legacy api_key.txt value to check")
    sys.exit(0)
for path in (root / "wordpress-plugin/os-ai-background-remover").rglob("*"):
    if path.suffix.lower() not in {".php", ".js", ".css", ".md", ".txt"} or not path.is_file():
        continue
    text = path.read_text(errors="ignore")
    for needle in needles:
        if needle in text:
            print(f"secret scan: tracked plugin file contains the local API key file value: {path.relative_to(root)}")
            sys.exit(1)
print("secret scan: plugin source does not contain the local API key file")
PY

if [ "${OSBG_DISPOSABLE:-}" = "1" ]; then
	case "${OSBG_WP_PATH:-}" in
		*staging*|*disposable*)
			osbg_php() { if [ -n "${OSBG_PHP_INI:-}" ]; then "$php_bin" -c "$OSBG_PHP_INI" "$@"; else "$php_bin" "$@"; fi; }
			osbg_php "${OSBG_WP_CLI:?Set OSBG_WP_CLI}" --path="$OSBG_WP_PATH" eval-file "$root/wordpress-plugin/os-ai-background-remover/tests/reliability-integration.php"
			;;
		*)
			printf 'disposable tests: refused, OSBG_WP_PATH is not a staging path\n'
			fail=1
			;;
	esac
else
	printf 'disposable WooCommerce tests: not requested\n'
fi

exit "$fail"
