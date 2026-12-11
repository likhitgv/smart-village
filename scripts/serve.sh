#!/usr/bin/env bash
# Starts the Smart Village app with the PHP built-in server.
# Usage: bash scripts/serve.sh [port]
set -euo pipefail

ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
PORT="${1:-${PORT:-4000}}"

PHP_BIN="${PHP_BIN:-}"
if [ -z "$PHP_BIN" ]; then
  if command -v php >/dev/null 2>&1; then
    PHP_BIN="$(command -v php)"
  elif [ -x "$HOME/.local/php/php" ]; then
    PHP_BIN="$HOME/.local/php/php"
  else
    echo "PHP not found. Install PHP 8.1+ or set PHP_BIN=/path/to/php" >&2
    exit 1
  fi
fi

echo "Smart Village running on http://0.0.0.0:${PORT}"
exec "$PHP_BIN" -S "0.0.0.0:${PORT}" -t "$ROOT/public" "$ROOT/public/router.php"
