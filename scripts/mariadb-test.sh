#!/usr/bin/env bash
set -euo pipefail

ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
TEST_ROOT="$(mktemp -d "${TMPDIR:-/tmp}/pfarrplaner-mariadb-test.XXXXXX")"
PROJECT="pfarrplaner-mariadb-test-${RANDOM}-${BASHPID}"
COMPOSE_FILE="$ROOT/docker/database/test/compose.yaml"
export MARIADB_TEST_EMPTY_ENV="$TEST_ROOT/empty.env"
export PHPUNIT_RESULT_CACHE="$TEST_ROOT/phpunit.result.cache"
touch "$MARIADB_TEST_EMPTY_ENV"
touch "$PHPUNIT_RESULT_CACHE"
# Der isolierte Container läuft als www-data, damit er dieselben Verzeichnisse
# beschreiben kann wie der Anwendungsserver. Die eingehängten Dateien müssen dafür
# für www-data lesbar beziehungsweise beschreibbar sein.
chmod 644 "$MARIADB_TEST_EMPTY_ENV"
chmod 666 "$PHPUNIT_RESULT_CACHE"
COMPOSE_ENV="$TEST_ROOT/compose.env"
cat > "$COMPOSE_ENV" <<EOF
MARIADB_TEST_EMPTY_ENV=$MARIADB_TEST_EMPTY_ENV
PHPUNIT_RESULT_CACHE=$PHPUNIT_RESULT_CACHE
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
if path.parent != Path(tempfile.gettempdir()).resolve() or not path.name.startswith("pfarrplaner-mariadb-test."):
    raise SystemExit("Refusing to remove an unexpected MariaDB test directory.")
shutil.rmtree(path)
PY
  exit "$status"
}
trap cleanup EXIT
trap 'exit 130' INT
trap 'exit 143' TERM

if (($#)); then
  TEST_FILES=("$@")
else
  TEST_FILES=(
    tests/Feature/SecurityAttachmentDownloadFeatureTest.php
    tests/Feature/SecurityOfferingSettlementAccessFeatureTest.php
    tests/Feature/CityServiceConcurrentInsertFeatureTest.php
    tests/Feature/BookingConcurrencyFeatureTest.php
    tests/Feature/OfferingSettlementConcurrentFinalizationFeatureTest.php
    tests/Feature/PublicOfferingsFeatureTest.php
    tests/Feature/DatabaseSchemaContractTest.php
    tests/Feature/LegacySchemaIntegrityFeatureTest.php
    tests/Feature/MorphTypeCompatibilityFeatureTest.php
    tests/Feature/SoftDeleteFeatureTest.php
    tests/Feature/OccurrenceMaterializationConcurrencyFeatureTest.php
    tests/Feature/LegacyRecurrenceExceptionIntegrationFeatureTest.php
    tests/Feature/GraphqlAuthenticationFeatureTest.php
    tests/Feature/GraphqlCalendarQueryFeatureTest.php
    tests/Feature/GraphqlDocumentDownloadFeatureTest.php
    tests/Feature/GraphqlIntegrationsManagementFeatureTest.php
    tests/Feature/GraphqlLimitsSecurityFeatureTest.php
    tests/Feature/GraphqlSchemaContractFeatureTest.php
    tests/Feature/OAuthFlowFeatureTest.php
    tests/Feature/OAuthConcurrencyFeatureTest.php
  )
fi

for test_file in "${TEST_FILES[@]}"; do
  if [[ ! -f "$ROOT/src/$test_file" ]]; then
    echo "PHPUnit-Testdatei nicht gefunden: $test_file" >&2
    exit 2
  fi
done

MARIADB_ENVIRONMENT_TEST="tests/MariaDb/MariaDbTestEnvironmentTest.php"
if [[ ! -f "$ROOT/src/$MARIADB_ENVIRONMENT_TEST" ]]; then
  echo "PHPUnit-Umgebungsprüfung nicht gefunden: $MARIADB_ENVIRONMENT_TEST" >&2
  exit 2
fi

"${COMPOSE[@]}" build app
"${COMPOSE[@]}" up --detach --wait mariadb

echo "MariaDB-Umgebungsprüfung: $MARIADB_ENVIRONMENT_TEST"
"${COMPOSE[@]}" run --rm --no-deps app php artisan test "$MARIADB_ENVIRONMENT_TEST" --no-browser --no-js

for test_file in "${TEST_FILES[@]}"; do
  echo "MariaDB-Featuretest: $test_file"
  "${COMPOSE[@]}" run --rm --no-deps app php artisan test "$test_file" --no-browser --no-js
done

echo 'MariaDB-Featuretests erfolgreich abgeschlossen.'
