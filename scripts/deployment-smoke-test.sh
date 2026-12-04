#!/usr/bin/env bash
set -euo pipefail

# Basis-URL ausschließlich aus der Umgebung; keine festen Ports und keine .env-Datei.
BASE_URL="${DEPLOYMENT_SMOKE_BASE_URL:-${APP_URL:-}}"
BASE_URL="${BASE_URL%/}"
TIMEOUT="${DEPLOYMENT_SMOKE_TIMEOUT:-10}"
TMP_DIR="$(mktemp -d "${TMPDIR:-/tmp}/pfarrplaner-smoke.XXXXXX")"
trap 'rm -rf "$TMP_DIR"' EXIT

fail() {
  printf 'Deployment-Smoke-Test fehlgeschlagen: %s\n' "$1" >&2
  exit 1
}

request() {
  local path="$1"
  local name="$2"
  local method="${3:-GET}"
  curl --silent --show-error --max-time "$TIMEOUT" \
    --request "$method" \
    --dump-header "$TMP_DIR/$name.headers" \
    --output "$TMP_DIR/$name.body" \
    --write-out '%{http_code}' \
    "${BASE_URL}${path}"
}

if [[ -z "$BASE_URL" ]]; then
  echo 'DEPLOYMENT_SMOKE_BASE_URL oder APP_URL muss gesetzt sein.' >&2
  exit 2
fi
if [[ ! "$BASE_URL" =~ ^https?:// ]]; then
  echo "Die Basis-URL muss mit http:// oder https:// beginnen: $BASE_URL" >&2
  exit 2
fi
command -v curl >/dev/null 2>&1 || { echo 'curl wird benötigt.' >&2; exit 2; }

health_status="$(request /api/health health)"
[[ "$health_status" == 200 ]] || fail "Health-Endpunkt liefert HTTP $health_status statt 200."
grep -q '"status":"ok"' "$TMP_DIR/health.body" || fail 'Health-Endpunkt meldet keinen ok-Status.'
grep -q '"db":"connected"' "$TMP_DIR/health.body" || fail 'Health-Endpunkt meldet keine Datenbankverbindung.'

login_status="$(request /login login)"
[[ "$login_status" == 200 ]] || fail "Anmeldeseite liefert HTTP $login_status statt 200."
grep -q 'data-page=' "$TMP_DIR/login.body" || fail 'Anmeldeseite liefert keine Inertia-Seite.'
grep -qi '^set-cookie:[[:space:]]*xsrf-token=' "$TMP_DIR/login.headers" || fail 'Anmeldeseite setzt kein XSRF-TOKEN-Cookie.'

csrf_status="$(request /csrf-cookie csrf-cookie)"
[[ "$csrf_status" == 204 ]] || fail "CSRF-Endpunkt liefert HTTP $csrf_status statt 204."

protected_status="$(curl --silent --show-error --max-time "$TIMEOUT" \
  --dump-header "$TMP_DIR/protected.headers" --output "$TMP_DIR/protected.body" \
  --write-out '%{http_code}' "${BASE_URL}/kalender")"
[[ "$protected_status" == 302 ]] || fail "Geschützte Kalenderansicht liefert HTTP $protected_status statt 302."
grep -qi '^location:.*login' "$TMP_DIR/protected.headers" || fail 'Geschützte Kalenderansicht leitet nicht zur Anmeldung um.'

echo "Deployment-Smoke-Test erfolgreich für $BASE_URL (Health, Anmeldeseite, CSRF, geschützte Ansicht)."
