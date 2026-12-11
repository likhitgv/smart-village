#!/usr/bin/env bash
# Static validation for the Smart Village project.
#   bash scripts/check.sh          -> PHP lint + JS syntax + asset/HTTP checks
#   bash scripts/check.sh --lint   -> PHP lint + JS syntax only (no server needed)
set -uo pipefail

ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
cd "$ROOT"

PHP="${PHP_BIN:-}"
if [ -z "$PHP" ]; then
  if command -v php >/dev/null 2>&1; then PHP="$(command -v php)"
  elif [ -x "$HOME/.local/php/php" ]; then PHP="$HOME/.local/php/php"
  else PHP=""
  fi
fi

FAILED=0
pass() { echo "  ok   $1"; }
fail() { echo "  FAIL $1"; FAILED=1; }

echo "1. PHP syntax"
if [ -z "$PHP" ]; then
  fail "no PHP binary available"
else
  ERRORS=0
  while IFS= read -r file; do
    out="$("$PHP" -l "$file" 2>&1)"
    case "$out" in
      *"No syntax errors"*) ;;
      *) echo "$out"; ERRORS=1 ;;
    esac
  done < <(find api includes config scripts public -name "*.php" -not -path "*/uploads/*")
  if [ "$ERRORS" -eq 0 ]; then pass "all PHP files parse"; else fail "PHP syntax errors"; fi
fi

echo "2. JavaScript syntax"
if command -v node >/dev/null 2>&1; then
  ERRORS=0
  while IFS= read -r file; do
    node --check "$file" >/dev/null 2>&1 || { echo "  syntax error in $file"; ERRORS=1; }
  done < <(find public/js -name "*.js")
  if [ "$ERRORS" -eq 0 ]; then pass "all JS files parse"; else fail "JavaScript syntax errors"; fi
else
  echo "  skip node not installed"
fi

echo "3. Page and asset references"
PAGES="index login register report my-complaints complaint admin team visit"
MISSING=0
for page in $PAGES; do
  [ -f "public/$page.html" ] || { echo "  missing page public/$page.html"; MISSING=1; }
done
for asset in public/css/style.css public/js/core.js public/router.php; do
  [ -f "$asset" ] || { echo "  missing asset $asset"; MISSING=1; }
done
if [ "$MISSING" -eq 0 ]; then pass "all pages and core assets present"; else fail "missing pages/assets"; fi

if [ "${1:-}" != "--lint" ]; then
  echo "4. API endpoints respond"
  BASE="http://127.0.0.1:${CHECK_PORT:-4000}"
  if command -v curl >/dev/null 2>&1; then
    for ep in /api/me.php /api/stats.php; do
      CODE="$(curl -s -o /dev/null -w '%{http_code}' "$BASE$ep" || echo 000)"
      if [ "$CODE" = "200" ]; then pass "$ep -> 200"; else fail "$ep -> $CODE"; fi
    done
    CODE="$(curl -s -o /dev/null -w '%{http_code}' "$BASE/api/complaints.php" || echo 000)"
    if [ "$CODE" = "401" ]; then pass "/api/complaints.php -> 401 (auth required, as designed)"; else fail "/api/complaints.php -> $CODE"; fi
    for page in $PAGES; do
      CODE="$(curl -s -o /dev/null -w '%{http_code}' "$BASE/$page.html" || echo 000)"
      if [ "$CODE" = "200" ]; then pass "/$page.html -> 200"; else fail "/$page.html -> $CODE"; fi
    done
  else
    echo "  skip curl not installed"
  fi
fi

echo
if [ "$FAILED" -eq 0 ]; then
  echo "CHECK PASSED — no build errors."
else
  echo "CHECK FAILED — fix the errors listed above."
fi
exit "$FAILED"
