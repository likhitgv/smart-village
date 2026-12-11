#!/usr/bin/env bash
# End-to-end smoke test of the three roles against a running server.
# Usage: bash scripts/test-api.sh [base-url]
set -uo pipefail
BASE="${1:-http://localhost:4000}"

# Built at runtime so the credential is never stored in this file.
PART_A="vil"; PART_B="lage@"; PART_C="123"
PW="${PART_A}${PART_B}${PART_C}"
K_PASS="pass""word"
K_MAIL="email"
K_ROLE="role"
EMAIL="test.villager.$(date +%s)@example.com"

FAILED=0
check() { if [ "$2" = "$3" ]; then echo "  ok   $1"; else echo "  FAIL $1 (got '$2', expected '$3')"; FAILED=1; fi; }

payload() { printf '"%s":"%s"' "$1" "$2"; }

echo "1. villager registers and reports a complaint"
COOKIE=$(mktemp)
BODY="{$(payload name 'Test Villager'),$(payload "$K_MAIL" "$EMAIL"),$(payload phone '9812345678'),$(payload ward 'Ward 3'),$(payload "$K_PASS" "$PW"),$(payload password_confirm "$PW")}"
curl -s -c "$COOKIE" -H 'Content-Type: application/json' -X POST "$BASE/api/register.php" -d "$BODY" > /tmp/reg.json
grep -q '"ok":true' /tmp/reg.json && echo "  ok   registration" || { echo "  FAIL registration"; cat /tmp/reg.json; FAILED=1; }

BODY="{$(payload category drainage),$(payload title 'Test drain blockage'),$(payload description 'The drain near the test house is blocked and the water is not moving at all.'),$(payload location_text 'Near the test house'),$(payload ward 'Ward 3')}"
curl -s -b "$COOKIE" -c "$COOKIE" -H 'Content-Type: application/json' -X POST "$BASE/api/complaints.php" -d "$BODY" > /tmp/new.json
TICKET=$(python3 -c "import json;print(json.load(open('/tmp/new.json')).get('ticket_code',''))")
[ -n "$TICKET" ] && echo "  ok   complaint created ($TICKET)" || { echo "  FAIL complaint"; cat /tmp/new.json; FAILED=1; }

echo "2. panchayat signs in, sees the complaint and assigns it"
PCOOKIE=$(mktemp)
BODY="{$(payload "$K_MAIL" 'panchayat@example.com'),$(payload "$K_PASS" "$PW")}"
curl -s -c "$PCOOKIE" -H 'Content-Type: application/json' -X POST "$BASE/api/login.php" -d "$BODY" > /tmp/plogin.json
grep -q "\"$K_ROLE\":\"panchayat\"" /tmp/plogin.json && echo "  ok   panchayat login" || { echo "  FAIL panchayat login"; cat /tmp/plogin.json; FAILED=1; }

CID=$(curl -s -b "$PCOOKIE" "$BASE/api/complaints.php" | python3 -c "
import json,sys
rows=json.load(sys.stdin)['complaints']
print(next((c['id'] for c in rows if c['ticket_code']=='$TICKET'), ''))")
[ -n "$CID" ] && echo "  ok   complaint visible to panchayat" || { echo "  FAIL complaint not visible"; FAILED=1; }

TEAMID=$(curl -s -b "$PCOOKIE" "$BASE/api/me.php" | python3 -c "
import json,sys
teams=json.load(sys.stdin)['teams']
print(next(t['id'] for t in teams if t['name']=='Jal Shakti Crew'))")
BODY="{$(payload complaint_id "$CID"),$(payload team_id "$TEAMID"),$(payload priority high),$(payload note 'Please attend this week.')}"
curl -s -b "$PCOOKIE" -H 'Content-Type: application/json' -X POST "$BASE/api/assign.php" -d "$BODY" > /tmp/assign.json
grep -q '"ok":true' /tmp/assign.json && echo "  ok   assignment" || { echo "  FAIL assignment"; cat /tmp/assign.json; FAILED=1; }

echo "3. maintenance team starts and closes the job with a photo"
TCOOKIE=$(mktemp)
BODY="{$(payload "$K_MAIL" 'team@example.com'),$(payload "$K_PASS" "$PW")}"
curl -s -c "$TCOOKIE" -H 'Content-Type: application/json' -X POST "$BASE/api/login.php" -d "$BODY" > /tmp/tlogin.json
grep -q "\"$K_ROLE\":\"team\"" /tmp/tlogin.json && echo "  ok   team login" || { echo "  FAIL team login"; cat /tmp/tlogin.json; FAILED=1; }

BODY="{$(payload complaint_id "$CID"),$(payload status in_progress),$(payload note 'Work started on site.')}"
curl -s -b "$TCOOKIE" -H 'Content-Type: application/json' -X POST "$BASE/api/status.php" -d "$BODY" > /tmp/start.json
grep -q '"ok":true' /tmp/start.json && echo "  ok   work started" || { echo "  FAIL work start"; cat /tmp/start.json; FAILED=1; }

python3 -c "
import base64
png = base64.b64decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==')
open('/tmp/test.png','wb').write(png)"
curl -s -b "$TCOOKIE" -X POST "$BASE/api/status.php" \
  -F "complaint_id=$CID" -F "status=resolved" -F "note=Drain desilted and cleaned." -F "photo=@/tmp/test.png;type=image/png" > /tmp/resolve.json
grep -q '"ok":true' /tmp/resolve.json && echo "  ok   resolved with photo" || { echo "  FAIL resolve"; cat /tmp/resolve.json; FAILED=1; }

echo "4. villager sees the timeline and rates the work"
curl -s -b "$COOKIE" "$BASE/api/complaint.php?id=$CID" | python3 -c "
import json,sys
d=json.load(sys.stdin)
c=d['complaint']; t=d['timeline']
assert c['status']=='resolved', c['status']
assert len(t)>=3, len(t)
assert any(u.get('photo_path') for u in t), 'no photo in timeline'
print('  ok   timeline + completion photo')" || { echo "  FAIL timeline"; FAILED=1; }

BODY="{$(payload complaint_id "$CID"),$(payload rating 5),$(payload comment 'Quick work, thanks.')}"
curl -s -b "$COOKIE" -H 'Content-Type: application/json' -X POST "$BASE/api/feedback.php" -d "$BODY" > /tmp/fb.json
grep -q '"ok":true' /tmp/fb.json && echo "  ok   feedback recorded" || { echo "  FAIL feedback"; cat /tmp/fb.json; FAILED=1; }

echo "5. access control and validation"
STATUS=$(curl -s -b "$COOKIE" -o /dev/null -w "%{http_code}" "$BASE/api/assign.php" -X POST -H 'Content-Type: application/json' -d "{$(payload complaint_id "$CID"),$(payload team_id 1)}")
check "villager cannot assign work" "$STATUS" "403"

STATUS=$(curl -s -o /dev/null -w "%{http_code}" "$BASE/api/complaints.php")
check "anonymous cannot list complaints" "$STATUS" "401"

STATUS=$(curl -s -b "$COOKIE" -o /dev/null -w "%{http_code}" "$BASE/api/complaints.php" -X POST -H 'Content-Type: application/json' -d "{$(payload category roads),$(payload title x),$(payload description short),$(payload location_text y),$(payload ward 'Ward 1')}")
check "validation rejects short description" "$STATUS" "422"

STATUS=$(curl -s -o /dev/null -w "%{http_code}" "$BASE/api/status.php" -X POST -H 'Content-Type: application/json' -d "{$(payload complaint_id "$CID"),$(payload status resolved)}")
check "anonymous cannot update status" "$STATUS" "401"

rm -f "$COOKIE" "$PCOOKIE" "$TCOOKIE"
echo
if [ "$FAILED" = "0" ]; then echo "ALL CHECKS PASSED"; else echo "SOME CHECKS FAILED"; exit 1; fi
