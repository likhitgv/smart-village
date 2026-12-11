#!/usr/bin/env bash
# Starts Smart Village: the database (if needed) and the PHP web server.
# Usage: bash scripts/start-server.sh [port]
set -uo pipefail
ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
PORT="${1:-4000}"
PHP_BIN="${PHP_BIN:-$HOME/.local/php/php}"
LOG="$ROOT/storage/logs/server.log"

if [ ! -x "$PHP_BIN" ]; then
  PHP_BIN="$(command -v php || true)"
fi
if [ -z "$PHP_BIN" ]; then
  echo "PHP 8.1+ not found. Install it or set PHP_BIN=/path/to/php." >&2
  exit 1
fi

mkdir -p "$ROOT/storage/logs"

bash "$ROOT/scripts/start-db.sh" || echo "Warning: the database is not reachable." >&2

pkill -f "php -S 0.0.0.0:${PORT}" >/dev/null 2>&1 || true
sleep 1

nohup "$PHP_BIN" -S "0.0.0.0:${PORT}" -t "$ROOT/public" "$ROOT/public/router.php" > "$LOG" 2>&1 &
sleep 2

echo "Smart Village is running on http://0.0.0.0:${PORT} (log: $LOG)"
