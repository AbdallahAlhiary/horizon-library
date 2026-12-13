#!/usr/bin/env bash
# End-to-end checks of the production image against a fresh PostgreSQL 18.
#
#   scripts/docker-smoke.sh [image]        default image: horizon-library:ci
#
# Covers: start-up checks, migrations as the owner role, the app running as a
# least-privilege role, demo seeding, assets and fonts, the security headers,
# signing in, sessions surviving a restart, data surviving restarts, graceful
# shutdown, recovery after a database outage, and refusing unsafe start-ups.
# Everything it creates is removed at the end.
set -euo pipefail

IMAGE="${1:-horizon-library:ci}"
RUN="hl-smoke-$$"
NET="$RUN-net"
DB="$RUN-db"
APP="$RUN-app"
PORT="${SMOKE_PORT:-18080}"
BASE="http://127.0.0.1:$PORT"
DEMO_PASSWORD="Smoke-test-password-2026"
JAR="$(mktemp -d)"
touch "$JAR/cookies"
passed=0

say() { printf '\n== %s\n' "$*"; }
ok() { passed=$((passed + 1)); printf '   ok  %s\n' "$*"; }
fail() {
    printf '   FAIL  %s\n' "$*"
    docker logs "$APP" 2>&1 | tail -40 || true
    exit 1
}
cleanup() {
    docker rm -f "$APP" "$APP-x" "$DB" >/dev/null 2>&1 || true
    docker network rm "$NET" >/dev/null 2>&1 || true
    rm -rf "$JAR"
}
[ -n "${SMOKE_KEEP:-}" ] || trap cleanup EXIT

psql_as() { # role password sql
    docker exec -e PGPASSWORD="$2" "$DB" psql -v ON_ERROR_STOP=1 -qtAX -h 127.0.0.1 -U "$1" -d horizon -c "$3"
}

# A bare base64 key, as Render generates it; the app adds Laravel's prefix.
APP_KEY="$(head -c 32 /dev/urandom | base64)"
app_env=(
    # Run as locked down as a strict host does: no capabilities at all and no
    # privilege gain on exec. (Render refused a binary with a file capability.)
    --cap-drop=ALL --security-opt=no-new-privileges
    -e APP_KEY="$APP_KEY"
    -e APP_URL="https://library.example"
    -e SESSION_SECURE_COOKIE=true
    -e TRUST_PROXY=true
    -e DB_HOST="$DB" -e DB_PORT=5432 -e DB_DATABASE=horizon -e DB_SSLMODE=disable
    -e DB_USERNAME=horizon_app -e DB_PASSWORD=app-secret
    -e DB_MIGRATION_USERNAME=horizon_owner -e DB_MIGRATION_PASSWORD=owner-secret
    -e DEMO_MODE=true -e DEMO_PASSWORD="$DEMO_PASSWORD" -e DEMO_SHOW_ACCOUNTS=true
)

start_app() {
    docker run -d --name "$APP" --network "$NET" -p "127.0.0.1:$PORT:8080" "${app_env[@]}" "$@" "$IMAGE" >/dev/null
}

wait_healthy() {
    for _ in $(seq 120); do
        if curl -fsS -o /dev/null "$BASE/up" 2>/dev/null; then return 0; fi
        if [ "$(docker inspect -f '{{.State.Running}}' "$APP")" != "true" ]; then
            fail "container exited during start-up"
        fi
        sleep 1
    done
    fail "not healthy after 120 s"
}

# Cookies are Secure (as in production), so curl will not send them over
# plain http by itself: keep them by hand.
cookie_header() { awk '$0 !~ /^#/ || $0 ~ /^#HttpOnly_/ {sub(/^#HttpOnly_/, ""); if (NF >= 7) printf "%s=%s; ", $6, $7}' "$JAR/cookies"; }
xsrf() { awk '$6 == "XSRF-TOKEN" {print $7}' "$JAR/cookies" | python3 -c 'import sys, urllib.parse; print(urllib.parse.unquote(sys.stdin.read().strip()))'; }
# curl rewrites its jar even when a response sets no cookies, which would drop
# the session: write to a scratch jar and merge only the cookies that arrived.
get() {
    : >"$JAR/new"
    curl -sS -c "$JAR/new" -H "Cookie: $(cookie_header)" -H 'X-Forwarded-Proto: https' "$@"
    local rc=$?
    if grep -q $'\t' "$JAR/new"; then
        awk -F'\t' 'FNR == NR { if (NF >= 7) { name[$6] = 1; line[++n] = $0 }; next }
            NF < 7 || !($6 in name) { print }
            END { for (i = 1; i <= n; i++) print line[i] }' "$JAR/new" "$JAR/cookies" >"$JAR/merged"
        mv "$JAR/merged" "$JAR/cookies"
    fi
    return $rc
}

say "PostgreSQL 18 with an owner role and an app role"
docker network create "$NET" >/dev/null
docker run -d --name "$DB" --network "$NET" -e POSTGRES_PASSWORD=postgres postgres:18 >/dev/null
for _ in $(seq 60); do docker exec "$DB" pg_isready -U postgres >/dev/null 2>&1 && break; sleep 1; done
sleep 2
docker exec -i "$DB" psql -v ON_ERROR_STOP=1 -q -U postgres <<'SQL'
CREATE ROLE horizon_owner LOGIN PASSWORD 'owner-secret';
CREATE ROLE horizon_app LOGIN PASSWORD 'app-secret';
CREATE DATABASE horizon OWNER horizon_owner;
REVOKE ALL ON DATABASE horizon FROM PUBLIC;
GRANT CONNECT ON DATABASE horizon TO horizon_app;
SQL
docker exec -i "$DB" psql -v ON_ERROR_STOP=1 -q -U postgres -d horizon <<'SQL'
ALTER SCHEMA public OWNER TO horizon_owner;
SQL
ok "database ready ($(psql_as horizon_owner owner-secret 'SHOW server_version'))"

say "Unsafe configurations stop the start"
timeout 120 docker run --rm --network "$NET" "${app_env[@]}" -e APP_DEBUG=true "$IMAGE" >"$JAR/out" 2>&1 && fail "started with APP_DEBUG=true"
grep -q "APP_DEBUG must be false" "$JAR/out" || fail "no clear message for APP_DEBUG"
ok "APP_DEBUG=true refused"
timeout 120 docker run --rm --network "$NET" "${app_env[@]}" -e APP_KEY= "$IMAGE" >"$JAR/out" 2>&1 && fail "started without APP_KEY"
ok "missing APP_KEY refused"
timeout 120 docker run --rm --network "$NET" "${app_env[@]}" -e DB_PASSWORD=wrong "$IMAGE" >"$JAR/out" 2>&1 && fail "started with a wrong database password"
grep -q "Cannot connect to the database" "$JAR/out" || fail "no clear message for the database"
ok "unreachable database refused"
[ "$(psql_as horizon_owner owner-secret "SELECT count(*) FROM pg_tables WHERE schemaname = 'public'")" = "0" ] \
    || fail "a refused start changed the database"
ok "refused starts left the database untouched"

say "First start: migrate, seed the demo, serve"
start_app
wait_healthy
ok "healthy"
docker inspect -f '{{.Config.User}}' "$IMAGE" | grep -q www-data || fail "image does not run as www-data"
ok "runs as www-data"
[ "$(psql_as horizon_owner owner-secret "SELECT tableowner FROM pg_tables WHERE tablename = 'loans'")" = "horizon_owner" ] \
    || fail "tables are not owned by the migration role"
ok "schema owned by horizon_owner"
users=$(psql_as horizon_owner owner-secret "SELECT count(*) FROM users")
[ "$users" -gt 10 ] || fail "demo not seeded"
ok "demo seeded ($users accounts)"
for sql in "TRUNCATE audit_events" "ALTER TABLE fines DISABLE TRIGGER fines_append_only" "DELETE FROM fines" "DROP TABLE loans"; do
    if psql_as horizon_app app-secret "$sql" >/dev/null 2>&1; then fail "app role was allowed: $sql"; fi
done
ok "app role cannot truncate, alter, delete history or drop"

say "Pages, assets and headers"
headers=$(get -D - -o "$JAR/login.html" "$BASE/login")
echo "$headers" | head -1 | grep -q " 200" || fail "GET /login: $(echo "$headers" | head -1)"
echo "$headers" | grep -qi "^content-security-policy: .*default-src 'self'" || fail "no CSP"
if echo "$headers" | grep -i "^content-security-policy:" | grep -q "unsafe-inline"; then fail "CSP allows unsafe-inline"; fi
echo "$headers" | grep -qi "^strict-transport-security:" || fail "no HSTS behind https proxy"
echo "$headers" | grep -qi "^x-frame-options: DENY" || fail "no X-Frame-Options"
if echo "$headers" | grep -qi "^x-powered-by:"; then fail "X-Powered-By leaks"; fi
echo "$headers" | grep -i "^set-cookie: .*session" | grep -qi "secure" || fail "session cookie not Secure"
ok "login page, CSP without unsafe-inline, HSTS, frame denial, secure cookies"
grep -q 'data-page="app"' "$JAR/login.html" || fail "not an Inertia page"
grep -q "member@horizon.test" "$JAR/login.html" || fail "demo accounts not listed"
ok "Inertia page with the demo accounts listed"
script=$(grep -o '/build/assets/app-[^"]*\.js' "$JAR/login.html" | head -1)
[ -n "$script" ] || fail "no built script on the page"
curl -fsS -o /dev/null "$BASE$script" || fail "script $script not served"
css=$(grep -o '/build/assets/app-[^"]*\.css' "$JAR/login.html" | head -1)
curl -fsS -o "$JAR/app.css" "$BASE$css" || fail "stylesheet not served"
font=$(grep -o '/build/assets/[^)]*\.woff2' "$JAR/app.css" | head -1)
[ -n "$font" ] || fail "no font in the stylesheet"
ctype=$(curl -fsS -o /dev/null -w '%{content_type}' "$BASE$font") || fail "font $font not served"
echo "$ctype" | grep -q "font/woff2" || fail "font served as $ctype"
ok "script, stylesheet and fonts served ($ctype)"
code=$(curl -s -o /dev/null -w '%{http_code}' "$BASE/.env")
[ "$code" = "404" ] || fail "/.env answered $code"
code=$(curl -s -o /dev/null -w '%{http_code}' "$BASE/no-such-page")
[ "$code" = "404" ] || fail "unknown page answered $code"
ok "no .env, unknown pages 404"

say "Signing in, and the session"
code=$(get -o /dev/null -w '%{http_code} %{redirect_url}' -X POST "$BASE/login" \
    -H "X-XSRF-TOKEN: $(xsrf)" -H 'Accept: text/html' \
    --data-urlencode "email=librarian@horizon.test" --data-urlencode "password=$DEMO_PASSWORD")
echo "$code" | grep -q "^302 .*/dashboard\|^302 .*/desk\|^302 .*/$" || fail "sign-in answered $code"
desk=$(get -o "$JAR/desk.html" -w '%{http_code}' "$BASE/desk")
[ "$desk" = "200" ] && grep -q '"component":"desk\\/index"' "$JAR/desk.html" || fail "desk after sign-in: $desk"
ok "librarian signed in and opened the desk"
inertia=$(get -o /dev/null -w '%{http_code}' -H 'X-Inertia: true' -H "X-Inertia-Version: $(grep -o '"version":"[^"]*"' "$JAR/desk.html" | cut -d'"' -f4)" "$BASE/hold-shelf")
[ "$inertia" = "200" ] || fail "Inertia navigation answered $inertia"
ok "Inertia navigation"
code=$(get -o /dev/null -w '%{http_code}' -X POST "$BASE/desk/checkin" -H 'Accept: application/json' --data 'barcode=HL-00001')
[ "$code" = "419" ] || fail "POST without CSRF token answered $code"
ok "CSRF enforced"

say "Restart: data and sessions survive"
loans_before=$(psql_as horizon_owner owner-secret "SELECT count(*) FROM loans")
docker restart -t 20 "$APP" >/dev/null
wait_healthy
[ "$(psql_as horizon_owner owner-secret "SELECT count(*) FROM loans")" = "$loans_before" ] || fail "loans changed across a restart"
ok "data unchanged after restart ($loans_before loans)"
[ "$(get -o /dev/null -w '%{http_code}' "$BASE/desk")" = "200" ] || fail "session lost on restart"
ok "still signed in after restart"

say "Database outage and recovery"
docker stop "$DB" >/dev/null
code=$(get -D "$JAR/outage-headers" -o "$JAR/outage.html" -w '%{http_code}' "$BASE/desk" || true)
[ "$code" = "503" ] || fail "with the database down /desk answered $code"
grep -qi "^retry-after: 30" "$JAR/outage-headers" || fail "no Retry-After while the database is down"
grep -q '"component":"error"' "$JAR/outage.html" || fail "no error page while the database is down"
ok "database down: 503 page with Retry-After, no crash"
docker start "$DB" >/dev/null
for _ in $(seq 60); do docker exec "$DB" pg_isready -U postgres >/dev/null 2>&1 && break; sleep 1; done
sleep 2
for _ in $(seq 20); do [ "$(get -o /dev/null -w '%{http_code}' "$BASE/desk")" = "200" ] && break; sleep 1; done
code=$(get -o "$JAR/after.html" -w '%{http_code}' "$BASE/desk")
[ "$code" = "200" ] && grep -q '"component":"desk\\/index"' "$JAR/after.html" || fail "did not recover after the database came back ($code)"
[ "$(docker inspect -f '{{.RestartCount}}' "$APP")" = "0" ] || fail "container restarted"
ok "recovered without a restart, still signed in"

say "Graceful shutdown"
start=$(date +%s)
docker stop -t 20 "$APP" >/dev/null
took=$(( $(date +%s) - start ))
exit_code=$(docker inspect -f '{{.State.ExitCode}}' "$APP")
[ "$took" -lt 15 ] || fail "shutdown took ${took}s"
ok "stopped on SIGTERM in ${took}s (exit $exit_code)"
docker rm "$APP" >/dev/null

say "Start-up never resets data it should not"
start_app
wait_healthy
[ "$(psql_as horizon_owner owner-secret "SELECT count(*) FROM loans")" = "$loans_before" ] || fail "a new container changed the data"
ok "a new container on a fresh demo leaves it alone"
docker rm -f "$APP" >/dev/null

# The reset switch, in production mode where migrate:fresh is normally blocked.
psql_as horizon_owner owner-secret "UPDATE titles SET title = 'Smoke marker' WHERE id = 1" >/dev/null
start_app -e DEMO_RESET_TOKEN=smoke-1
wait_healthy
# Not a pipe into grep -q: with pipefail, docker logs can fail on the closed pipe.
docker logs "$APP" >"$JAR/reset-log" 2>&1
grep -q "DEMO_RESET_TOKEN changed" "$JAR/reset-log" || fail "no reset message for a new DEMO_RESET_TOKEN"
[ "$(psql_as horizon_owner owner-secret "SELECT count(*) FROM titles WHERE title = 'Smoke marker'")" = "0" ] || fail "a new DEMO_RESET_TOKEN did not rebuild the demo"
ok "a new DEMO_RESET_TOKEN rebuilds the demo"
psql_as horizon_owner owner-secret "UPDATE titles SET title = 'Smoke marker' WHERE id = 1" >/dev/null
docker restart -t 20 "$APP" >/dev/null
wait_healthy
[ "$(psql_as horizon_owner owner-secret "SELECT count(*) FROM titles WHERE title = 'Smoke marker'")" = "1" ] || fail "the same DEMO_RESET_TOKEN reset the demo again"
ok "the same DEMO_RESET_TOKEN does not reset it again"
docker rm -f "$APP" >/dev/null
loans_before=$(psql_as horizon_owner owner-secret "SELECT count(*) FROM loans")
psql_as horizon_owner owner-secret "DELETE FROM maintenance_runs WHERE task = 'demo.seeded'" >/dev/null
timeout 120 docker run --name "$APP-x" --network "$NET" "${app_env[@]}" "$IMAGE" >"$JAR/out" 2>&1 && fail "started on a database the demo seeder did not mark"
grep -q "Refusing to touch it" "$JAR/out" || fail "no clear refusal"
[ "$(psql_as horizon_owner owner-secret "SELECT count(*) FROM loans")" = "$loans_before" ] || fail "an unmarked database was changed"
ok "DEMO_MODE on an unmarked database: refused, nothing changed"
docker rm -f "$APP-x" >/dev/null
docker run --rm --name "$APP-x" --network "$NET" "${app_env[@]}" -e DEMO_MODE=false -e DEMO_SHOW_ACCOUNTS=false \
    --entrypoint php "$IMAGE" artisan demo:prepare >"$JAR/out" 2>&1 || fail "demo:prepare with demo mode off failed"
[ "$(psql_as horizon_owner owner-secret "SELECT count(*) FROM loans")" = "$loans_before" ] || fail "demo mode off changed data"
ok "demo mode off: demo:prepare does nothing"

printf '\nAll %d checks passed for %s.\n' "$passed" "$IMAGE"
