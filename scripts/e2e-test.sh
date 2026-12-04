#!/usr/bin/env bash
set -euo pipefail

ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
cd "$ROOT"

TEST_ROOT="$(mktemp -d "${TMPDIR:-/tmp}/pfarrplaner-e2e-test.XXXXXX")"
PROJECT="pfarrplaner-e2e-test-${RANDOM}-${BASHPID}"
COMPOSE_FILE="$ROOT/docker/e2e/test/compose.yaml"
E2E_TEST_EMPTY_ENV="$TEST_ROOT/empty.env"
COMPOSE_ENV="$TEST_ROOT/compose.env"
FIXTURES_ENV="$TEST_ROOT/fixtures.env"
touch "$E2E_TEST_EMPTY_ENV"
# Der isolierte Container läuft als www-data und muss die eingehängte .env lesen.
chmod 644 "$E2E_TEST_EMPTY_ENV"
cat > "$COMPOSE_ENV" <<EOF
E2E_TEST_EMPTY_ENV=$E2E_TEST_EMPTY_ENV
EOF
chmod 600 "$COMPOSE_ENV"
COMPOSE=(docker compose --env-file "$COMPOSE_ENV" --project-name "$PROJECT" --file "$COMPOSE_FILE")

cleanup() {
  local status=$?
  trap - EXIT INT TERM
  "${COMPOSE[@]}" down --volumes --remove-orphans >/dev/null 2>&1 || status=1
  python3 - "$TEST_ROOT" <<'PY' || status=1
from pathlib import Path
import shutil
import sys
import tempfile

path = Path(sys.argv[1]).resolve()
if path.parent != Path(tempfile.gettempdir()).resolve() or not path.name.startswith("pfarrplaner-e2e-test."):
    raise SystemExit("Refusing to remove an unexpected E2E test directory.")
shutil.rmtree(path)
PY
  exit "$status"
}
trap cleanup EXIT
trap 'exit 130' INT
trap 'exit 143' TERM

echo "E2E-Testumgebung: Projekt $PROJECT, Datenbank pfarrplaner_e2e_test (isoliert)."
"${COMPOSE[@]}" build app playwright
"${COMPOSE[@]}" up --detach --wait mariadb soketi app web

# Nur die frische, isolierte Testdatenbank vorbereiten; keine .env und keine Produktionsdaten.
"${COMPOSE[@]}" exec -T app php artisan config:clear
"${COMPOSE[@]}" exec -T app php artisan migrate --force --no-interaction
"${COMPOSE[@]}" exec -T app php artisan db:seed --class=RoleSeeder --force --no-interaction

fixtures_json="$("${COMPOSE[@]}" exec -T app php /scripts/seed.php)"
python3 - "$fixtures_json" "$FIXTURES_ENV" <<'PY'
import json
import shlex
import sys

data = json.loads(sys.argv[1])
mapping = {
    "userId": "PLAYWRIGHT_E2E_USER_ID",
    "serviceSlug": "PLAYWRIGHT_E2E_SERVICE_SLUG",
    "serviceId": "PLAYWRIGHT_E2E_SERVICE_ID",
    "offeringsUrl": "PLAYWRIGHT_E2E_OFFERINGS_URL",
    "fixedSeat": "PLAYWRIGHT_E2E_FIXED_SEAT",
}
missing = [key for key in mapping if not data.get(key)]
if missing:
    raise SystemExit("E2E-Fixtures unvollständig: " + ", ".join(missing))
with open(sys.argv[2], "w", encoding="utf-8") as handle:
    for key, name in mapping.items():
        handle.write(f"{name}={shlex.quote(str(data[key]))}\n")
PY
# shellcheck disable=SC1090
source "$FIXTURES_ENV"

echo "E2E-Fixtures angelegt: Benutzer $PLAYWRIGHT_E2E_USER_ID, Gottesdienst $PLAYWRIGHT_E2E_SERVICE_SLUG."
PLAYWRIGHT_ARGS=(npm run test:e2e)
if (($#)); then
  PLAYWRIGHT_ARGS+=(-- "$@")
fi

"${COMPOSE[@]}" run --rm \
  -e "PLAYWRIGHT_E2E_USER_ID=$PLAYWRIGHT_E2E_USER_ID" \
  -e "PLAYWRIGHT_E2E_SERVICE_SLUG=$PLAYWRIGHT_E2E_SERVICE_SLUG" \
  -e "PLAYWRIGHT_E2E_SERVICE_ID=$PLAYWRIGHT_E2E_SERVICE_ID" \
  -e "PLAYWRIGHT_E2E_OFFERINGS_URL=$PLAYWRIGHT_E2E_OFFERINGS_URL" \
  -e "PLAYWRIGHT_E2E_FIXED_SEAT=$PLAYWRIGHT_E2E_FIXED_SEAT" \
  playwright "${PLAYWRIGHT_ARGS[@]}"

echo 'Playwright-E2E-Suite erfolgreich abgeschlossen; Bericht: src/build/playwright-report/'
