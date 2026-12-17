#!/usr/bin/env bash
set -euo pipefail

repo="$(cd "$(dirname "$0")/.." && pwd)"
plugin=os-ai-background-remover
version="$(awk '/^ \* Version: / {print $3; exit}' "$repo/wordpress-plugin/$plugin/$plugin.php")"
[[ "$version" =~ ^[0-9]+\.[0-9]+\.[0-9]+$ ]] || { echo 'Cannot read plugin version.' >&2; exit 1; }
destination="${1:-$repo/.staging/$plugin-$version.zip}"
mkdir -p "$(dirname "$destination")"
destination="$(cd "$(dirname "$destination")" && pwd)/$(basename "$destination")"
temporary="$(mktemp -d "$(dirname "$destination")/.osbg-package.XXXXXX")"
trap 'rm -rf "$temporary"' EXIT

cd "$repo/wordpress-plugin"
zip -q -r "$temporary/$plugin.zip" "$plugin" -x "$plugin/tests/*" "$plugin/tests/" '*/.DS_Store'
unzip -tq "$temporary/$plugin.zip" >/dev/null
mv "$temporary/$plugin.zip" "$destination"
printf '%s\n' "$destination"
