#!/usr/bin/env bash
set -euo pipefail

ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
cd "$ROOT"

TEST_ROOT="$(mktemp -d "${TMPDIR:-/tmp}/pfarrplaner-octane-integration.XXXXXX")"
PROJECT="pfarrplaner-octane-integration-${RANDOM}-${BASHPID}"
COMPOSE_FILE="$ROOT/docker/octane-integration/test/compose.yaml"
COMPOSE_ENV="$TEST_ROOT/compose.env"
EVALUATOR="$ROOT/docker/octane-integration/test/evaluate-memory.py"

OCTANE_APP_PORT="${OCTANE_APP_PORT:-8000}"
OCTANE_WORKERS="${OCTANE_WORKERS:-1}"
OCTANE_MAX_REQUESTS="${OCTANE_MAX_REQUESTS:-12}"
OCTANE_ISOLATION_ROUNDS="${OCTANE_ISOLATION_ROUNDS:-8}"
OCTANE_MEMORY_REQUESTS="${OCTANE_MEMORY_REQUESTS:-360}"
OCTANE_MEMORY_GROWTH_LIMIT_MB="${OCTANE_MEMORY_GROWTH_LIMIT_MB:-24}"
OCTANE_MIN_MEMORY_SAMPLES="${OCTANE_MIN_MEMORY_SAMPLES:-20}"
OCTANE_SAMPLE_INTERVAL="${OCTANE_SAMPLE_INTERVAL:-1}"
OCTANE_CITY_A_NAME="${OCTANE_CITY_A_NAME:-Octane-Gemeinde-A}"
OCTANE_CITY_B_NAME="${OCTANE_CITY_B_NAME:-Octane-Gemeinde-B}"
OCTANE_RESTART_REQUESTS="${OCTANE_RESTART_REQUESTS:-$((OCTANE_MAX_REQUESTS + 20))}"
RESULT_INPUT="${OCTANE_RESULTS_DIR:-}"

COMPOSE=()
APP_ID=''
MONITOR_PID=''
K6_PID=''
RESULTS_DIR=''
KEEP_RESULTS=0

is_positive_integer() {
  [[ "$1" =~ ^[1-9][0-9]*$ ]]
}

for value in "$OCTANE_APP_PORT" "$OCTANE_WORKERS" "$OCTANE_MAX_REQUESTS" \
  "$OCTANE_ISOLATION_ROUNDS" "$OCTANE_MEMORY_REQUESTS" "$OCTANE_MIN_MEMORY_SAMPLES" \
  "$OCTANE_SAMPLE_INTERVAL" "$OCTANE_RESTART_REQUESTS"; do
  if ! is_positive_integer "$value"; then
    echo "Octane-Integrationstest: Zahlenwerte müssen positive ganze Zahlen sein ('$value')." >&2
    exit 2
  fi
done
if ! [[ "$OCTANE_MEMORY_GROWTH_LIMIT_MB" =~ ^([1-9][0-9]*([.][0-9]+)?|0[.][0-9]*[1-9][0-9]*)$ ]]; then
  echo 'OCTANE_MEMORY_GROWTH_LIMIT_MB muss eine positive Zahl sein.' >&2
  exit 2
fi
for city_name in "$OCTANE_CITY_A_NAME" "$OCTANE_CITY_B_NAME"; do
  if [[ ! "$city_name" =~ ^[A-Za-z0-9-]+$ ]]; then
    echo 'Die Testgemeinden dürfen nur Buchstaben, Ziffern und Bindestriche enthalten.' >&2
    exit 2
  fi
done
if [[ "$OCTANE_CITY_A_NAME" == "$OCTANE_CITY_B_NAME" ]]; then
  echo 'Die beiden Testgemeinden müssen unterschiedlich heißen.' >&2
  exit 2
fi

cleanup() {
  local status=$?
  trap - EXIT INT TERM
  if [[ -n "$K6_PID" ]] && kill -0 "$K6_PID" 2>/dev/null; then
    kill -TERM "$K6_PID" 2>/dev/null || true
    wait "$K6_PID" 2>/dev/null || true
  fi
  if [[ -n "$MONITOR_PID" ]] && kill -0 "$MONITOR_PID" 2>/dev/null; then
    kill -TERM "$MONITOR_PID" 2>/dev/null || true
    wait "$MONITOR_PID" 2>/dev/null || true
  fi
  if ((${#COMPOSE[@]})); then
    if ((status != 0)); then
      "${COMPOSE[@]}" logs --no-color --tail=80 mariadb seed app >&2 || true
    fi
    "${COMPOSE[@]}" down --volumes --remove-orphans >/dev/null 2>&1 || status=1
  fi
  python3 - "$TEST_ROOT" <<'PY' || status=1
from pathlib import Path
import shutil
import sys
import tempfile

path = Path(sys.argv[1]).resolve()
if path.parent != Path(tempfile.gettempdir()).resolve() or not path.name.startswith("pfarrplaner-octane-integration."):
    raise SystemExit("Refusing to remove an unexpected Octane integration directory.")
shutil.rmtree(path, ignore_errors=True)
PY
  if ((!KEEP_RESULTS)) && [[ -n "$RESULTS_DIR" ]]; then
    python3 - "$RESULTS_DIR" <<'PY' || status=1
from pathlib import Path
import shutil
import sys

path = Path(sys.argv[1]).resolve()
if path.name != "results" or not path.parent.name.startswith("pfarrplaner-octane-integration."):
    raise SystemExit("Refusing to remove an unexpected Octane results directory.")
shutil.rmtree(path, ignore_errors=True)
PY
  fi
  exit "$status"
}
trap cleanup EXIT
trap 'exit 130' INT
trap 'exit 143' TERM

if [[ -n "$RESULT_INPUT" ]]; then
  mkdir -p "$RESULT_INPUT"
  RESULTS_DIR="$(cd "$RESULT_INPUT" && pwd)"
  if [[ -n "$(find "$RESULTS_DIR" -mindepth 1 -maxdepth 1 -print -quit)" ]]; then
    echo "Octane-Ergebnisverzeichnis ist nicht leer: $RESULTS_DIR" >&2
    exit 2
  fi
  KEEP_RESULTS=1
else
  RESULTS_DIR="$TEST_ROOT/results"
  mkdir -p "$RESULTS_DIR"
fi

cat > "$COMPOSE_ENV" <<EOF
COMPOSE_PROJECT_NAME=$PROJECT
OCTANE_UID=$(id -u)
OCTANE_GID=$(id -g)
OCTANE_HOST_RESULTS_DIR=$RESULTS_DIR
OCTANE_APP_PORT=$OCTANE_APP_PORT
OCTANE_WORKERS=$OCTANE_WORKERS
OCTANE_MAX_REQUESTS=$OCTANE_MAX_REQUESTS
OCTANE_ISOLATION_ROUNDS=$OCTANE_ISOLATION_ROUNDS
OCTANE_MEMORY_REQUESTS=$OCTANE_MEMORY_REQUESTS
OCTANE_RESTART_REQUESTS=$OCTANE_RESTART_REQUESTS
OCTANE_CITY_A_NAME=$OCTANE_CITY_A_NAME
OCTANE_CITY_B_NAME=$OCTANE_CITY_B_NAME
EOF
chmod 600 "$COMPOSE_ENV"
COMPOSE=(docker compose --env-file "$COMPOSE_ENV" --project-name "$PROJECT" --file "$COMPOSE_FILE")
export COMPOSE_DISABLE_ENV_FILE=1

"${COMPOSE[@]}" config --quiet
"${COMPOSE[@]}" build app
"${COMPOSE[@]}" up --detach --wait mariadb

# MariaDB führt beim ersten Start eine interne Neustart-Phase aus; das
# Compose-Healthcheck kann dabei bereits "healthy" melden. Der Seed
# wird daher wiederholt, bis die Datenbank tatsächlich Verbindungen annimmt.
seed_ready=0
for _ in $(seq 1 60); do
  if "${COMPOSE[@]}" run --rm seed; then
    seed_ready=1
    break
  fi
  sleep 2
done
((seed_ready)) || {
  "${COMPOSE[@]}" logs mariadb >&2
  echo 'Der Seed-Schritt war innerhalb von zwei Minuten nicht erfolgreich.' >&2
  exit 1
}

if [[ ! -s "$RESULTS_DIR/octane-seed.json" ]]; then
  echo 'Der Seed-Schritt hat keine Testdaten geschrieben.' >&2
  exit 1
fi

python3 - "$RESULTS_DIR/octane-seed.json" "$COMPOSE_ENV" <<'PY'
import json
import sys
from pathlib import Path

seed = json.loads(Path(sys.argv[1]).read_text(encoding="utf-8"))
token_a = seed.get("token_a")
token_b = seed.get("token_b")
database = seed.get("database")
required_caldav_keys = (
    "email_a",
    "email_b",
    "calendar_path_a",
    "calendar_path_b",
    "calendar_item_path_a",
    "calendar_item_path_b",
    "calendar_item_uri_a",
    "calendar_item_uri_b",
)
if not isinstance(token_a, str) or not token_a:
    raise SystemExit("Seed enthält keinen Token für Benutzer A.")
if not isinstance(token_b, str) or not token_b:
    raise SystemExit("Seed enthält keinen Token für Benutzer B.")
if token_a == token_b:
    raise SystemExit("Die beiden Test-Tokens sind identisch.")
for key in required_caldav_keys:
    value = seed.get(key)
    if not isinstance(value, str) or not value:
        raise SystemExit(f"Seed enthält keinen gültigen CalDAV-Wert für {key}.")
if seed["calendar_path_a"] == seed["calendar_path_b"]:
    raise SystemExit("Die beiden Testkalender verwenden denselben Pfad.")
if seed["calendar_item_path_a"] == seed["calendar_item_path_b"]:
    raise SystemExit("Die beiden Testkalender verwenden dasselbe Objekt.")
if not seed["calendar_path_a"].startswith("/dav/") or not seed["calendar_path_b"].startswith("/dav/"):
    raise SystemExit("Die Testkalender liegen nicht unter /dav/.")
if database != "pfarrplaner_octane_test":
    raise SystemExit(f"Der Seed schrieb in eine unerwartete Datenbank: {database!r}")
with open(sys.argv[2], "a", encoding="utf-8") as handle:
    handle.write(f"OCTANE_TOKEN_A={token_a}\n")
    handle.write(f"OCTANE_TOKEN_B={token_b}\n")
    for key in required_caldav_keys:
        handle.write(f"OCTANE_{key.upper()}={seed[key]}\n")
PY
chmod 600 "$COMPOSE_ENV"

"${COMPOSE[@]}" up --detach --wait app
APP_ID="$("${COMPOSE[@]}" ps --quiet app)"
[[ -n "$APP_ID" ]] || { echo 'Octane-Testcontainer wurde nicht erstellt.' >&2; exit 1; }

app_ready=0
for _ in $(seq 1 240); do
  app_state="$(docker inspect --format '{{.State.Status}}' "$APP_ID" 2>/dev/null || true)"
  app_health="$(docker inspect --format '{{if .State.Health}}{{.State.Health.Status}}{{end}}' "$APP_ID" 2>/dev/null || true)"
  if [[ "$app_health" == healthy ]]; then
    app_ready=1
    break
  fi
  if [[ "$app_state" == exited || "$app_state" == dead ]]; then
    "${COMPOSE[@]}" logs app >&2
    echo 'Octane-Testcontainer wurde vor dem Health-Check beendet.' >&2
    exit 1
  fi
  sleep 2
done
((app_ready)) || {
  "${COMPOSE[@]}" logs app >&2
  echo 'Octane wurde innerhalb von acht Minuten nicht gesund.' >&2
  exit 1
}

worker_pids() {
  local pids
  pids="$(docker top "$APP_ID" -eo pid,args 2>/dev/null | grep -E 'octane|swoole' | grep -v 'grep -E' | awk '{print $1}' | sort -n | tr '\n' ',' || true)"
  printf '%s' "${pids%,}"
}

verify_k6_summary() {
  python3 - "$1" <<'PY'
import json
import sys
from pathlib import Path

path = Path(sys.argv[1])
if not path.is_file():
    raise SystemExit(f"k6 hat keine Zusammenfassung geschrieben: {path.name}")
summary = json.loads(path.read_text(encoding="utf-8"))
checks = summary.get("metrics", {}).get("checks", {})
values = checks.get("values", {}) if isinstance(checks, dict) else {}
if not checks or int(values.get("fails", 0)) != 0 or float(values.get("rate", 1)) < 1:
    raise SystemExit(f"k6-Prüfungen sind fehlgeschlagen: {path.name}")
PY
}

"${COMPOSE[@]}" run --rm --no-deps k6 run /scripts/isolation.js
verify_k6_summary "$RESULTS_DIR/isolation-summary.json"

WORKERS_BEFORE="$(worker_pids)"
[[ -n "$WORKERS_BEFORE" ]] || {
  echo 'Es wurden keine Octane-Worker-Prozesse gefunden.' >&2
  exit 1
}
echo "Worker-PIDs vor dem Neustart-Burst: $WORKERS_BEFORE"

"${COMPOSE[@]}" run --rm --no-deps k6 run /scripts/restart.js
verify_k6_summary "$RESULTS_DIR/restart-summary.json"

WORKERS_AFTER="$(worker_pids)"
CONTAINER_RESTARTS="$(docker inspect --format '{{.RestartCount}}' "$APP_ID")"
python3 - "$WORKERS_BEFORE" "$WORKERS_AFTER" "$CONTAINER_RESTARTS" "$RESULTS_DIR/worker-restart.json" <<'PY'
import json
import sys
from pathlib import Path

def to_set(value):
    return {int(item) for item in value.split(",") if item.strip()}

before = to_set(sys.argv[1])
after = to_set(sys.argv[2])
container_restarts = int(sys.argv[3])
destination = Path(sys.argv[4])

if container_restarts:
    raise SystemExit("Der Container wurde neu gestartet; der Worker-Neustart muss intern erfolgen.")
if not after - before:
    raise SystemExit("Kein interner Worker-Neustart erkannt: Neue Worker-PIDs fehlen.")
if not before - after:
    raise SystemExit("Kein interner Worker-Neustart erkannt: Alte Worker-PIDs sind noch aktiv.")

destination.write_text(json.dumps({
    "container_restart_count": container_restarts,
    "worker_pids_before": sorted(before),
    "worker_pids_after": sorted(after),
    "new_worker_pids": sorted(after - before),
    "recycled_worker_pids": sorted(before - after),
}, indent=2) + "\n", encoding="utf-8")
print(f"Worker-Neustart erkannt: {sorted(before)} -> {sorted(after)}.")
PY

"${COMPOSE[@]}" run --rm --no-deps -e OCTANE_SUMMARY_NAME=isolation-after-restart-summary.json \
  k6 run /scripts/isolation.js
verify_k6_summary "$RESULTS_DIR/isolation-after-restart-summary.json"

MEMORY_CSV="$RESULTS_DIR/worker-memory.csv"
printf 'timestamp_utc,memory_usage\n' > "$MEMORY_CSV"
"${COMPOSE[@]}" run --rm --no-deps k6 run /scripts/memory.js > "$TEST_ROOT/k6-memory.log" 2>&1 &
K6_PID=$!
monitor_memory() {
  while kill -0 "$K6_PID" 2>/dev/null; do
    local usage
    usage="$(docker stats --no-stream --format '{{.MemUsage}}' "$APP_ID" 2>/dev/null || true)"
    usage="${usage%% / *}"
    if [[ -n "$usage" ]]; then
      printf '%s,%s\n' "$(date -u +%Y-%m-%dT%H:%M:%SZ)" "$usage" >> "$MEMORY_CSV"
    fi
    sleep "$OCTANE_SAMPLE_INTERVAL"
  done
}
monitor_memory &
MONITOR_PID=$!
set +e
wait "$K6_PID"
k6_memory_status=$?
set -e
K6_PID=''
kill -TERM "$MONITOR_PID" 2>/dev/null || true
wait "$MONITOR_PID" 2>/dev/null || true
MONITOR_PID=''
cat "$TEST_ROOT/k6-memory.log"

python3 "$EVALUATOR" "$MEMORY_CSV" "$RESULTS_DIR/worker-memory-summary.json" \
  "$OCTANE_MEMORY_GROWTH_LIMIT_MB" "$OCTANE_MIN_MEMORY_SAMPLES"
verify_k6_summary "$RESULTS_DIR/memory-k6-summary.json"
[[ "$k6_memory_status" == 0 ]] || exit "$k6_memory_status"

echo "Octane-Integrationstest erfolgreich; Ergebnisse: $RESULTS_DIR"
