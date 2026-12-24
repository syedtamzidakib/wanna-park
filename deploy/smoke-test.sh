#!/bin/bash
# Quick check of a running online demo:  bash deploy/smoke-test.sh https://your-site
set -euo pipefail
SITE=${1%/}
JAR=$(mktemp); PAGE=$(mktemp)
H=(-H 'X-Forwarded-Proto: https')
[[ $SITE == https* ]] && H=()
fail() { echo "FAIL: $1"; exit 1; }
code() { curl -s -o "$PAGE" -w '%{http_code}' ${H[@]+"${H[@]}"} "$SITE/$1"; }

for p in "" search.php "facility.php?id=1" login.php register.php find-booking.php assets/css/app.css assets/images/logo.svg; do
    [[ $(code "$p") == 200 ]] || fail "/$p is not 200"
done
code "" >/dev/null; grep -q 'Public demo' "$PAGE" || fail "demo notice missing"
[[ $(code no-such-page) == 404 ]] || fail "missing page is not 404"
for p in config/database.php config/database.local.php sql/wanna_park.sql .git/config; do
    c=$(code "$p"); [[ $c == 403 || $c == 404 ]] || fail "/$p is reachable ($c)"
done
[[ $(code setup-check.php) == 302 ]] || fail "setup check is public"
echo "Pages and private files OK"

for who in customer:Customer partner:Partner admin:Admin; do
    role=${who%%:*}; : > "$JAR"
    # Secure cookies are only sent over https, so pass the cookie by hand for a local http check.
    head=$(curl -s -D - -o "$PAGE" ${H[@]+"${H[@]}"} "$SITE/login.php")
    grep -i '^set-cookie: wannapark_sid' <<<"$head" | grep -qi 'secure' || fail "cookie is not Secure"
    sid=$(grep -i '^set-cookie: wannapark_sid' <<<"$head" | sed -E 's/.*(wannapark_sid=[^;]+).*/\1/' | tr -d '\r')
    csrf=$(grep -oE 'name="csrf-token" content="[^"]+' "$PAGE" | sed 's/.*"//')
    head=$(curl -s -D - -o "$PAGE" ${H[@]+"${H[@]}"} -b "$sid" --data-urlencode "_csrf=$csrf" --data-urlencode "email=$role@wannapark.test" --data-urlencode "password=${who##*:}@123" "$SITE/login.php")
    grep -qi "^location: .*$role/dashboard.php" <<<"$head" || fail "$role login"
    sid=$(grep -i '^set-cookie: wannapark_sid' <<<"$head" | tail -1 | sed -E 's/.*(wannapark_sid=[^;]+).*/\1/' | tr -d '\r')
    c=$(curl -s -o "$PAGE" -w '%{http_code}' ${H[@]+"${H[@]}"} -b "$sid" "$SITE/$role/dashboard.php")
    [[ $c == 200 ]] || fail "$role dashboard ($c)"
    echo "$role login OK"
done
echo "All checks passed"
