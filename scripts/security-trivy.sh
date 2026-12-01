#!/usr/bin/env bash
set -euo pipefail

ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
cd "$ROOT"

compose() { docker compose -f "$ROOT/compose.yaml" "$@"; }

compose config -q

scan_root="$ROOT/build/security/trivy/runs"
mkdir -p "$scan_root"
scan_directory="$(mktemp -d "$scan_root/run.XXXXXX")"
production_image="pfarrplaner-trivy-production:$$"
trap 'rm -rf "$scan_directory"; docker image rm "$production_image" >/dev/null 2>&1 || true' EXIT

compose run --rm --no-deps trivy config \
  --severity CRITICAL \
  --exit-code 1 \
  --skip-version-check \
  /repo

app_image="$(compose config --images | awk '/-app$/ { print; exit }')"
if [[ -z "$app_image" || "$app_image" == "null" ]]; then
  echo 'Fehler: Der Compose-Projektname für das App-Image konnte nicht ermittelt werden.' >&2
  exit 2
fi

if ! docker image inspect "$app_image" >/dev/null 2>&1; then
  echo "Fehler: Das App-Image '$app_image' ist nicht lokal vorhanden. Starte zuerst ./planer dev up." >&2
  exit 2
fi

docker image save "$app_image" --output "$scan_directory/app-image.tar"
chmod 0755 "$scan_directory"
chmod 0444 "$scan_directory/app-image.tar"

set +e
compose run --rm --no-deps \
  --volume "$scan_directory:/scan:ro" \
  trivy image \
  --input /scan/app-image.tar \
  --scanners vuln \
  --severity CRITICAL \
  --ignore-unfixed \
  --ignorefile /repo/.trivyignore \
  --format json \
  --quiet \
  --exit-code 0 \
  --skip-version-check \
  2>"$scan_directory/trivy.log" \
  | tee "$scan_directory/image-report.json" \
  | grep -c '"Severity": "CRITICAL"' >"$scan_directory/critical-count"
pipeline_status=("${PIPESTATUS[@]}")
set -e

if ((pipeline_status[0] != 0)); then
  cat "$scan_directory/trivy.log" >&2
  exit "${pipeline_status[0]}"
fi

if ! grep -q '"SchemaVersion"' "$scan_directory/image-report.json" \
  || ! grep -q '"Results"' "$scan_directory/image-report.json"; then
  echo 'Fehler: Trivy hat keinen gültigen JSON-Imagebericht erzeugt.' >&2
  exit 2
fi

critical_findings="$(cat "$scan_directory/critical-count")"
if [[ ! "$critical_findings" =~ ^[0-9]+$ ]]; then
  echo 'Fehler: Kritische Trivy-Befunde konnten nicht gezählt werden.' >&2
  exit 2
fi

printf 'Trivy-App-Image: %s behebbare kritische CVEs gefunden.\n' "$critical_findings"

if ((critical_findings > 0)); then
  grep -B 5 -A 8 '"Severity": "CRITICAL"' "$scan_directory/image-report.json" >&2
  exit 1
fi

docker build --quiet \
  --target production \
  --tag "$production_image" \
  --file "$ROOT/Dockerfile" \
  "$ROOT"
docker image save "$production_image" --output "$scan_directory/production-image.tar"
chmod 0444 "$scan_directory/production-image.tar"

compose run --rm --no-deps \
  --volume "$scan_directory:/scan:ro" \
  trivy image \
  --input /scan/production-image.tar \
  --scanners vuln \
  --severity HIGH,CRITICAL \
  --ignore-unfixed \
  --ignorefile /repo/.trivyignore \
  --format table \
  --exit-code 1 \
  --skip-version-check

echo 'Trivy-Produktions-App-Image: 0 behebbare HIGH-/CRITICAL-CVEs.'
