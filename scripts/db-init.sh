#!/usr/bin/env bash
# Creates the MySQL database, loads the schema and seeds demo data.
# Usage: bash scripts/db-init.sh
set -euo pipefail

ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"

bash "$ROOT/scripts/php.sh" "$ROOT/scripts/migrate.php"
bash "$ROOT/scripts/php.sh" "$ROOT/scripts/seed.php"
