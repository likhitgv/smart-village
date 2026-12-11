#!/usr/bin/env bash
# Resolves a usable PHP 8.1+ binary and runs it with the given script.
# Usage: bash scripts/php.sh scripts/seed.php [args...]
set -euo pipefail

ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"

if [ -n "${PHP_BIN:-}" ] && [ -x "${PHP_BIN}" ]; then
  PHP="${PHP_BIN}"
elif command -v php >/dev/null 2>&1; then
  PHP="$(command -v php)"
elif [ -x "$HOME/.local/php/php" ]; then
  PHP="$HOME/.local/php/php"
else
  echo "PHP 8.1+ not found. Install it or set PHP_BIN=/path/to/php." >&2
  exit 1
fi

exec "$PHP" "$@"
