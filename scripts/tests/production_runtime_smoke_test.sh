#!/usr/bin/env bash
# Isolierter Smoke-Test der geänderten Produktions-Runtime-Images.
# Es wird keine .env-Datei gelesen und keine Produktionsdaten verwendet.
set -euo pipefail

ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/../.." && pwd)"
PRODUCTION_COMPOSE="$ROOT/compose.production.yaml"
SMOKE_COMPOSE="$ROOT/docker/production-smoke/compose.yaml"

command -v docker >/dev/null || { echo 'Docker wird für den Smoke-Test benötigt.' >&2; exit 2; }
command -v python3 >/dev/null || { echo 'Python 3 wird für den Smoke-Test benötigt.' >&2; exit 2; }
[[ -f "$PRODUCTION_COMPOSE" && -f "$SMOKE_COMPOSE" ]] || exit 2

python3 - "$PRODUCTION_COMPOSE" "$SMOKE_COMPOSE" <<'PY'
"""Prüft, dass alle Runtime-Images gepinnt und im Smoke-Test nachgebildet sind."""
import re
import sys

production = open(sys.argv[1], encoding="utf-8").read()
smoke = open(sys.argv[2], encoding="utf-8").read()
pattern = r"(?:image:\s*|PFARRPLANER_[A-Z]+_IMAGE:\s*)([^\s\"']+@sha256:[0-9a-f]{64})"
references = sorted(set(re.findall(pattern, production)))
assert len(references) >= 6, f"Zu wenige gepinnte Images: {references}"
for reference in references:
    assert reference in smoke, f"Smoke-Compose fehlt {reference}"

for match in re.finditer(r"^    image: (\S+)$", production, re.MULTILINE):
    reference = match.group(1)
    if reference.endswith(":local") and "pfarrplaner" in reference:
        continue
    if reference.startswith("${PFARRPLANER_IMAGE:"):
        continue
    assert "@sha256:" in reference, f"Produktionsimage ist nicht gepinnt: {reference}"
PY

tmp_dir="$(mktemp -d "${TMPDIR:-/tmp}/pfarrplaner-prod-smoke.XXXXXX")"
mkdir -p "$tmp_dir/secrets/dkim"
printf 'smoke-relay-password\n' >"$tmp_dir/secrets/mail-relay-password"
export SMOKE_SECRETS_DIR="$tmp_dir/secrets"
export SMOKE_FTP_PORT="${SMOKE_FTP_PORT:-23221}"

compose() { docker compose -f "$SMOKE_COMPOSE" "$@"; }
cleanup() {
  compose --profile mail down -v --remove-orphans >/dev/null 2>&1 || true
  rm -rf "$tmp_dir"
}
trap cleanup EXIT

compose config -q
compose build ftp soketi create-buckets
compose --profile mail up -d

# Compose --wait bricht bei der einmalig erfolgreich beendeten
# create-buckets-Init mit einem Fehler ab. Die Bereitschaft wird daher
# ausdrücklich anhand der Healthchecks und des Exit-Codes geprüft.
ready() {
  compose ps -a --format json | python3 -c '
import json
import sys

rows = [json.loads(line) for line in sys.stdin if line.strip()]
by_service = {row.get("Service"): row for row in rows}
expected = {"mariadb", "redis", "minio", "create-buckets", "soketi", "ftp", "postfix"}
if not expected.issubset(by_service):
    sys.exit(1)
for name in expected - {"create-buckets"}:
    if by_service[name].get("Health") != "healthy":
        sys.exit(1)
init = by_service["create-buckets"]
if init.get("State") != "exited" or init.get("ExitCode") != 0:
    sys.exit(1)
' 2>/dev/null
}

deadline=$((SECONDS + 180))
until ready; do
  ((SECONDS < deadline)) || {
    echo 'Zeitüberschreitung beim Warten auf die Healthchecks.' >&2
    compose ps -a >&2 || true
    compose logs --tail 30 >&2 || true
    exit 1
  }
  sleep 2
done

compose exec -T mariadb sh -lc \
  'mariadb-admin ping -h 127.0.0.1 --silent' >/dev/null
compose exec -T redis sh -lc \
  'redis-cli -a "$REDIS_PASSWORD" ping | grep -q PONG' >/dev/null
# Nachweis, dass das Least-Privilege-Dienstkonto des Anwendungsobjektspeichers
# funktioniert; das Root-Konto wird hierfür nicht benötigt.
compose exec -T minio sh -lc \
  'mc alias set check http://127.0.0.1:9000 smoke_access_key smoke_secret_key >/dev/null \
  && mc mb --ignore-existing check/smoke-bucket >/dev/null \
  && mc stat check/smoke-bucket >/dev/null' >/dev/null
compose exec -T soketi node -e \
  "const s = require('node:net').connect(6001, '127.0.0.1'); s.on('connect', () => s.end()); s.on('error', () => process.exit(1));"

# Der Test läuft innerhalb des isolierten Compose-Netzwerks: So hängt der
# Nachweis nicht davon ab, ob der Host die öffentlichen Ports published.
docker run --rm --network pfarrplaner-production-smoke_backend python:3.14-alpine \
  python -c 'import io
from ftplib import FTP
with FTP() as ftp:
    ftp.connect("ftp", 21, timeout=10)
    assert ftp.login("smokeuser", "smoke_ftp_password").startswith("230")
    ftp.storbinary("STOR smoke.txt", io.BytesIO(b"smoke\n"))
    assert "smoke.txt" in ftp.nlst()
    payload = io.BytesIO()
    ftp.retrbinary("RETR smoke.txt", payload.write)
    assert payload.getvalue() == b"smoke\n"
print("FTP-Smoke-Test erfolgreich")'
compose exec -T ftp sh -lc 'test -f /home/vsftpd/smokeuser/smoke.txt'

compose ps --format json | python3 -c '
import json
import sys

states = [json.loads(line) for line in sys.stdin if line.strip()]
health = [(row.get("Service"), row.get("Health")) for row in states if row.get("Health")]
assert health, "Keine Healthchecks gefunden"
unhealthy = [name for name, state in health if state != "healthy"]
assert not unhealthy, f"Ungesunde Dienste: {unhealthy}"
print("Healthchecks:", ", ".join(f"{name}={state}" for name, state in health))
'

compose --profile config run --rm caddy-validate

echo 'Production runtime smoke tests passed'
