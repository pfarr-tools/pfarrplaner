#!/usr/bin/env bash
set -euo pipefail

# Blocking check: known advisories must be fixed before a merge.

ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
cd "$ROOT"

compose() { docker compose -f "$ROOT/compose.yaml" "$@"; }

composer_output="$(mktemp)"
npm_output="$(mktemp)"
trap 'rm -f "$composer_output" "$npm_output"' EXIT

set +e
compose exec -T --user www-data app composer audit --format=json > "$composer_output" 2>&1
composer_status=$?
compose run --rm -T vite sh -lc 'cd /app && npm audit --json' > "$npm_output" 2>&1
npm_status=$?
set -e

composer_summary="$(compose run --rm -T vite node -e '
const fs = require("fs");
const raw = fs.readFileSync(0, "utf8");
const start = raw.indexOf("{");
const end = raw.lastIndexOf("}");
if (start < 0 || end <= start) { console.log("0/0/0"); process.exit(0); }
try {
  const data = JSON.parse(raw.slice(start, end + 1));
  const advisories = Object.values(data.advisories || {}).reduce((sum, items) => sum + items.length, 0);
  const high = Object.values(data.advisories || {}).reduce(
    (sum, items) => sum + items.filter((item) => item.severity === "high" || item.severity === "critical").length,
    0,
  );
  const packages = Object.keys(data.advisories || {}).length;
  console.log(`${advisories}/${high}/${packages}`);
} catch (error) { console.log("0/0/0"); }
' < "$composer_output")"

npm_summary="$(compose run --rm -T vite node -e '
const fs = require("fs");
const raw = fs.readFileSync(0, "utf8");
const start = raw.indexOf("{");
const end = raw.lastIndexOf("}");
if (start < 0 || end <= start) { console.log("0/0/0"); process.exit(0); }
try {
  const data = JSON.parse(raw.slice(start, end + 1));
  const counts = data.metadata && data.metadata.vulnerabilities ? data.metadata.vulnerabilities : {};
  console.log(`${counts.total || 0}/${(counts.high || 0) + (counts.critical || 0)}/${Object.keys(data.vulnerabilities || {}).length}`);
} catch (error) { console.log("0/0/0"); }
' < "$npm_output")"

IFS='/' read -r composer_total composer_high composer_packages <<< "$composer_summary"
IFS='/' read -r npm_total npm_high npm_packages <<< "$npm_summary"

printf 'Composer Audit (Exit %s): %s Advisories, %s hoch/kritisch, %s Pakete\n' \
  "$composer_status" "$composer_total" "$composer_high" "$composer_packages"
printf 'npm Audit (Exit %s): %s Schwachstellen, %s hoch/kritisch, %s Pakete\n' \
  "$npm_status" "$npm_total" "$npm_high" "$npm_packages"

if [ "$composer_status" -ne 0 ] || [ "$npm_status" -ne 0 ] \
  || [ "$composer_total" -gt 0 ] || [ "$npm_total" -gt 0 ]; then
  printf 'Fehler: Sicherheitsprüfung fehlgeschlagen. Advisories sind vor dem Merge zu beheben.\n' >&2
  exit 1
fi

printf 'Sicherheitsprüfung erfolgreich: keine bekannten Advisories.\n'
