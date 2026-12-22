#!/usr/bin/env bash
# =============================================================================
# staging/qa-loop.sh — repeatable full-project QA loop (portable).
#
# Runs the complete verification cycle N times (default 3). Every round must
# pass cleanly: PHP lint on every file, JSON/JS validation, SQLite integrity,
# handout catalog hashes, then a full route sweep (public pages, assets,
# covers, interactive handout lessons, PDF downloads, member pages, admin
# panel) against a freshly started server with a CLEAN environment.
#
# Usage:
#   staging/qa-loop.sh [rounds]        # php from PATH (or PHP_EXE=/path/php)
#
# Requires: PHP 8.2+ CLI (pdo_sqlite, mbstring, fileinfo, openssl, session),
#           curl, python3. Runs on Linux, macOS, and Windows (Git Bash).
# =============================================================================
set -u
ROOT="$(cd "$(dirname "$0")/.." && pwd)"
PHP="${PHP_EXE:-php}"
PORT="${QA_PORT:-8791}"
BASE="http://127.0.0.1:$PORT"
ROUNDS="${1:-3}"

command -v "$PHP" >/dev/null 2>&1 || { echo "PHP CLI not found (set PHP_EXE=/path/to/php)"; exit 1; }
command -v curl >/dev/null 2>&1 || { echo "curl not found"; exit 1; }

TOTAL_PASS=0; TOTAL_FAIL=0
declare -a FAILURES
ok() { if [ "$1" = "0" ]; then TOTAL_PASS=$((TOTAL_PASS+1)); else TOTAL_FAIL=$((TOTAL_FAIL+1)); FAILURES+=("$2"); echo "    FAIL: $2"; fi; }
code() { curl -s -m 15 -o /dev/null -w "%{http_code}" "$@"; }

lint_all() {
  echo "  [1] PHP lint"
  while IFS= read -r -d '' f; do
    "$PHP" -l "$f" 2>&1 | grep -q "No syntax errors" || ok 1 "php -l $f"
  done < <(find "$ROOT" -name '*.php' -not -path '*/node_modules/*' -print0)
  ok 0

  echo "  [2] JSON validation"
  while IFS= read -r -d '' f; do
    python3 -c "import json,sys; json.load(open(sys.argv[1]))" "$f" 2>/dev/null || ok 1 "json $f"
  done < <(find "$ROOT" -name '*.json' -print0)
  ok 0

  echo "  [3] JS syntax"
  if command -v node >/dev/null 2>&1; then
    while IFS= read -r -d '' f; do
      node --check "$f" 2>/dev/null || ok 1 "node --check $f"
    done < <(find "$ROOT" -name '*.js' -not -path '*/node_modules/*' -print0)
    ok 0
  else
    echo "      (node not available — skipped)"
  fi

  echo "  [4] Handout PDFs + catalog hashes"
  for k in dey7 dey8 dey9 junior olympiad; do
    [ -f "$ROOT/qcat/learning/private/$k.pdf" ] || ok 1 "missing private/$k.pdf"
  done
  python3 - "$ROOT" <<'EOF' || ok 1 "pdf-catalog mismatch"
import hashlib, json, sys
p = sys.argv[1]
cat = json.load(open(f"{p}/qcat/learning/pdf-catalog.json"))
for k in ("dey7.pdf","dey8.pdf","dey9.pdf"):
    b = open(f"{p}/qcat/learning/private/{k}","rb").read()
    e = cat[k]
    assert e["sha256"] == hashlib.sha256(b).hexdigest(), k
    assert e["bytes"] == len(b) and e["pages"] > 0, k
EOF
  ok 0
}

route_round() {
  RD=$1
  echo "  [round $RD route sweep]"
  J="/tmp/qa-jar-$RD.txt"

  for path in / /about /events /paradox /lab /library /education "/library?type=handout" "/library?grade=9"; do
    R=$(code "$BASE$path")
    [ "$R" = "200" ] && ok 0 || ok 1 "GET $path -> $R"
  done
  R=$(code "$BASE/definitely-not-a-page"); [ "$R" = "404" ] && ok 0 || ok 1 "404 route -> $R"

  for path in /account /account/login /account/register; do
    R=$(code "$BASE$path"); [ "$R" = "200" ] && ok 0 || ok 1 "GET $path -> $R"
  done

  for path in /qcat/shell.css /qcat/shell.js /qcat/type/fonts.css /qcat/type/dastkhat-regular.woff2 /qcat/type/vazirmatn-bold.woff2 /qcat/type/avenir-next-bold.woff2 /qcat/type/sign-painter.woff2 /qcat/learning/learning.css /qcat/learning/player.js /qcat/learning/notebook.js /qcat/learning/math.js /sw.js; do
    R=$(code "$BASE$path"); [ "$R" = "200" ] && ok 0 || ok 1 "asset $path -> $R"
  done
  for path in /qcat/learning/covers/dey7.webp /qcat/learning/covers/dey8.webp /qcat/learning/covers/dey9.webp /qcat/learning/covers/g7_b1.webp; do
    R=$(code "$BASE$path"); [ "$R" = "200" ] && ok 0 || ok 1 "cover $path -> $R"
  done
  R=$(code "$BASE/assets/katex/katex.min.js.php"); [ "$R" = "200" ] && ok 0 || ok 1 "katex -> $R"

  for k in dey7 dey8 dey9 junior olympiad; do
    curl -s -m 15 "$BASE/education?handout=$k" -o /tmp/qa-h.html
    grep -q 'dlx' /tmp/qa-h.html && ok 0 || ok 1 "handout $k: player markup missing"
    grep -q 'Fatal error\|Warning:\|Notice:\|Deprecated:\|Parse error' /tmp/qa-h.html && ok 1 "handout $k: PHP error text" || ok 0
  done
  for k in dey7 dey8 dey9; do
    R=$(code "$BASE/education?handout=$k&unit=u1"); [ "$R" = "200" ] && ok 0 || ok 1 "unit route $k -> $R"
  done

  for k in dey7 dey8 dey9; do
    R=$(code "$BASE/learn-file?handout=$k")
    case "$R" in 200|401|403) ok 0;; *) ok 1 "learn-file $k -> $R";; esac
  done

  R=$(code "$BASE/simulators/phet/kinematics-1d.php"); case "$R" in 200|401|403) ok 0;; *) ok 1 "phet -> $R";; esac

  for path in / /education /library; do
    curl -s -m 15 "$BASE$path" -o /tmp/qa-p.html
    grep -q 'Fatal error\|Warning:\|Notice:\|Deprecated:\|Parse error\|Undefined' /tmp/qa-p.html && ok 1 "$path leaks PHP errors" || ok 0
  done

  curl -s -m 15 "$BASE/library?type=handout" -o /tmp/qa-lib.html
  grep -q 'فیزیک هفتم' /tmp/qa-lib.html && ok 0 || ok 1 "library: dey7 missing"
  grep -q 'الکتریسیته' /tmp/qa-lib.html && ok 0 || ok 1 "library: dey8 missing"
  grep -q 'حرکت' /tmp/qa-lib.html && ok 0 || ok 1 "library: dey9 missing"

  # member flow (uses the admin account created by deploy/local_setup.php)
  rm -f "$J"
  QA_PASS_FILE=""
  for f in "${HOME:-}/.physics-society/admin-password.txt" "${LOCALAPPDATA:-}/PhysicsSociety/admin-password.txt"; do
    [ -n "$f" ] && [ -f "$f" ] && QA_PASS_FILE="$f" && break
  done
  if [ -n "$QA_PASS_FILE" ]; then
    QA_PASS=$(grep -E '^password:' "$QA_PASS_FILE" | head -1 | sed 's/^password:[[:space:]]*//' | tr -d '\r\n')
    curl -s -m 15 -c "$J" "$BASE/account/login" -o /tmp/qa-lf.html
    CSRF=$(grep -o 'name="csrf" value="[^"]*"' /tmp/qa-lf.html | head -1 | sed 's/.*value="//;s/"$//')
    R=$(code -b "$J" -c "$J" -X POST "$BASE/account/login" \
         --data-urlencode "csrf=$CSRF" --data-urlencode "username=admin" --data-urlencode "password=$QA_PASS")
    if [ "$R" = "303" ]; then
      ok 0
      for path in /account/profile /account/billing /account/teacher /account/manage /admin; do
        R=$(code -b "$J" "$BASE$path"); [ "$R" = "200" ] && ok 0 || ok 1 "member $path -> $R"
      done
      for k in dey7 dey8 dey9; do
        R=$(code -b "$J" "$BASE/learn-file?handout=$k&dl=1")
        [ "$R" = "200" ] && ok 0 || ok 1 "download $k -> $R"
        CT=$(curl -s -m 15 -o /dev/null -w "%{content_type}" -b "$J" "$BASE/learn-file?handout=$k&dl=1")
        echo "$CT" | grep -q 'application/pdf' && ok 0 || ok 1 "download $k not pdf: $CT"
      done
    else
      ok 1 "admin login -> $R"
    fi
  else
    echo "      (no admin password file — member-flow checks skipped; run deploy/local_setup.php first)"
  fi
}

echo "=================================================================="
echo " QA LOOP — $ROUNDS rounds (root: $ROOT)"
echo "=================================================================="
echo "== Static analysis =="
lint_all

for RD in $(seq 1 "$ROUNDS"); do
  echo ""
  echo "== ROUND $RD ========================"
  pkill -f "php.*-S.*:$PORT" 2>/dev/null
  sleep 0.5
  LOG="/tmp/qa-php-$RD.log"; : > "$LOG"
  cd "$ROOT" && nohup env -u DATABASE_URL -u UPLOAD_DIR -u SECRET_KEY -u APP_ENV \
    -u QCAT_HANDOUT_DISTRIBUTION_APPROVED -u QCAT_PHET_DISTRIBUTION_APPROVED \
    "$PHP" -d display_errors=0 -d error_reporting=E_ALL -d log_errors=1 \
    -d error_log="$LOG" -S "127.0.0.1:$PORT" router.php > "/tmp/qa-server-$RD.log" 2>&1 &
  SRV=$!
  sleep 1.5
  R=$(code "$BASE/")
  if [ "$R" != "200" ]; then ok 1 "server round $RD did not start ($R)"; kill $SRV 2>/dev/null; continue; fi
  ok 0

  route_round "$RD"

  [ -s "$LOG" ] && { ok 1 "php error log round $RD:"; tail -5 "$LOG"; } || ok 0
  kill $SRV 2>/dev/null
done

echo ""
echo "=================================================================="
echo " QA RESULT: PASS=$TOTAL_PASS FAIL=$TOTAL_FAIL"
[ "$TOTAL_FAIL" -gt 0 ] && printf '%s\n' "${FAILURES[@]}" | sort -u | head -40
[ "$TOTAL_FAIL" = "0" ] && echo "ALL CLEAN" || echo "FAILURES PRESENT"
echo "=================================================================="
exit $([ "$TOTAL_FAIL" = "0" ] && echo 0 || echo 1)
