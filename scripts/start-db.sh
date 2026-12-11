#!/usr/bin/env bash
# Starts the local MySQL-compatible server used for development/demo.
# Uses a user-space MariaDB build, so no root access is required.
set -uo pipefail

MARIADB_HOME="${MARIADB_HOME:-$HOME/.local/mariadb}"
SOCKET="${MARIADB_SOCKET:-$HOME/.local/mariadb/run/mysql.sock}"
PORT="${MARIADB_PORT:-3307}"
DATA_DIR="$MARIADB_HOME/data"
LOG_DIR="$MARIADB_HOME/run"

export LD_LIBRARY_PATH="$MARIADB_HOME/usr/lib/x86_64-linux-gnu:$MARIADB_HOME/usr/lib:$MARIADB_HOME/lib/x86_64-linux-gnu:${LD_LIBRARY_PATH:-}"

if [ ! -x "$MARIADB_HOME/usr/sbin/mariadbd" ]; then
  echo "MySQL server not found in $MARIADB_HOME (set MARIADB_HOME to override)." >&2
  exit 1
fi

mkdir -p "$DATA_DIR" "$LOG_DIR"

if "$MARIADB_HOME/usr/bin/mariadb" --socket="$SOCKET" -u smartvillage -psmartvillage -e "SELECT 1" >/dev/null 2>&1; then
  echo "MySQL is already running on port $PORT."
  exit 0
fi

if [ ! -d "$DATA_DIR/mysql" ]; then
  echo "Initialising the database directory…"
  "$MARIADB_HOME/usr/bin/mariadb-install-db" \
    --basedir="$MARIADB_HOME/usr" --datadir="$DATA_DIR" --user="$(id -un)" >/dev/null 2>&1
fi

nohup "$MARIADB_HOME/usr/sbin/mariadbd" \
  --basedir="$MARIADB_HOME/usr" \
  --datadir="$DATA_DIR" \
  --socket="$SOCKET" \
  --port="$PORT" \
  --bind-address=127.0.0.1 \
  --pid-file="$LOG_DIR/mysqld.pid" \
  --skip-name-resolve > "$LOG_DIR/server.log" 2>&1 &

for _ in $(seq 1 30); do
  sleep 1
  if "$MARIADB_HOME/usr/bin/mariadb" --socket="$SOCKET" -u smartvillage -psmartvillage -e "SELECT 1" >/dev/null 2>&1; then
    echo "MySQL is running on port $PORT."
    exit 0
  fi
done

echo "MySQL did not start in time. See $LOG_DIR/server.log" >&2
exit 1
