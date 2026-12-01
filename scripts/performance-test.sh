#!/usr/bin/env bash
set -euo pipefail

ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
cd "$ROOT"
TEST_ROOT="$(mktemp -d "${TMPDIR:-/tmp}/pfarrplaner-performance.XXXXXX")"
PROJECT="pfarrplaner-performance-${RANDOM}-${BASHPID}"
COMPOSE_FILE="$ROOT/docker/performance/test/compose.yaml"
COMPOSE_ENV="$TEST_ROOT/compose.env"
PERFORMANCE_RESULTS_INPUT="${PERFORMANCE_RESULTS_DIR:-}"
COMPOSE=()
K6_PID=''
MONITOR_PID=''
KEEP_RESULTS=0

if [[ -n "$PERFORMANCE_RESULTS_INPUT" ]]; then
  mkdir -p "$PERFORMANCE_RESULTS_INPUT"
  RESULTS_DIR="$(cd "$PERFORMANCE_RESULTS_INPUT" && pwd)"
  if [[ -n "$(find "$RESULTS_DIR" -mindepth 1 -maxdepth 1 -print -quit)" ]]; then
    echo "Performance-Ergebnisverzeichnis ist nicht leer: $RESULTS_DIR" >&2
    python3 - "$TEST_ROOT" <<'PY'
from pathlib import Path
import shutil
import sys
import tempfile

path = Path(sys.argv[1]).resolve()
if path.parent != Path(tempfile.gettempdir()).resolve() or not path.name.startswith("pfarrplaner-performance."):
    raise SystemExit("Refusing to remove an unexpected performance-test directory.")
shutil.rmtree(path, ignore_errors=True)
PY
    exit 2
  fi
  KEEP_RESULTS=1
else
  RESULTS_DIR="$TEST_ROOT/results"
  mkdir -p "$RESULTS_DIR"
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
  if [[ -f "$COMPOSE_ENV" ]]; then
    "${COMPOSE[@]}" down --volumes --remove-orphans >/dev/null 2>&1 || status=1
  fi
  python3 - "$TEST_ROOT" <<'PY' || status=1
from pathlib import Path
import shutil
import sys
import tempfile

path = Path(sys.argv[1]).resolve()
if path.parent != Path(tempfile.gettempdir()).resolve() or not path.name.startswith("pfarrplaner-performance."):
    raise SystemExit("Refusing to remove an unexpected performance-test directory.")
shutil.rmtree(path, ignore_errors=True)
PY
  if ((!KEEP_RESULTS)); then
    python3 - "$RESULTS_DIR" <<'PY' || status=1
from pathlib import Path
import shutil
import sys

path = Path(sys.argv[1]).resolve()
if path.name != "results" or not path.parent.name.startswith("pfarrplaner-performance."):
    raise SystemExit("Refusing to remove an unexpected performance-results directory.")
shutil.rmtree(path, ignore_errors=True)
PY
  fi
  exit "$status"
}
trap cleanup EXIT
trap 'exit 130' INT
trap 'exit 143' TERM

cat > "$COMPOSE_ENV" <<EOF
COMPOSE_PROJECT_NAME=$PROJECT
PERFORMANCE_RESULTS_DIR=$RESULTS_DIR
PERFORMANCE_UID=$(id -u)
PERFORMANCE_GID=$(id -g)
PERFORMANCE_VUS=${PERFORMANCE_VUS:-5}
PERFORMANCE_DURATION=${PERFORMANCE_DURATION:-2m}
PERFORMANCE_TEST_EMAIL=${PERFORMANCE_TEST_EMAIL:-performance@example.test}
EOF
COMPOSE=(docker compose --env-file "$COMPOSE_ENV" --project-name "$PROJECT" --file "$COMPOSE_FILE")
export COMPOSE_DISABLE_ENV_FILE=1

"${COMPOSE[@]}" up --build --detach app
app_id="$("${COMPOSE[@]}" ps --quiet app)"
[[ -n "$app_id" ]] || { echo 'Octane-Testcontainer wurde nicht erstellt.' >&2; exit 1; }
app_ready=0
for _ in $(seq 1 240); do
  app_state="$(docker inspect --format '{{.State.Status}}' "$app_id" 2>/dev/null || true)"
  app_health="$(docker inspect --format '{{if .State.Health}}{{.State.Health.Status}}{{end}}' "$app_id" 2>/dev/null || true)"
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

# Nur die frische, isolierte Testdatenbank vorbereiten; keine .env und keine Produktionsdaten.
"${COMPOSE[@]}" exec -T app php artisan migrate --force --no-interaction
"${COMPOSE[@]}" exec -T app php artisan db:seed --class=RoleSeeder --force --no-interaction
"${COMPOSE[@]}" exec -T app php artisan tinker --execute="require '/scripts/seed-performance-users.php';"

memory_samples="$RESULTS_DIR/worker-memory.csv"
printf 'timestamp_utc,memory_usage\n' > "$memory_samples"
monitor_memory() {
  local pid="$1"
  while kill -0 "$pid" 2>/dev/null; do
    local usage
    usage="$(docker stats --no-stream --format '{{.MemUsage}}' "$app_id" 2>/dev/null || true)"
    usage="${usage%% / *}"
    if [[ -n "$usage" ]]; then
      printf '%s,%s\n' "$(date -u +%Y-%m-%dT%H:%M:%SZ)" "$usage" >> "$memory_samples"
    fi
    sleep 2
  done
}
run_k6_scenario() {
  local script="$1"
  local log_file="$2"
  local scenario_status
  "${COMPOSE[@]}" run --rm --no-deps k6 run "/scripts/$script" > "$log_file" 2>&1 &
  K6_PID=$!
  monitor_memory "$K6_PID" &
  MONITOR_PID=$!
  set +e
  wait "$K6_PID"
  scenario_status=$?
  set -e
  K6_PID=''
  kill -TERM "$MONITOR_PID" 2>/dev/null || true
  wait "$MONITOR_PID" 2>/dev/null || true
  MONITOR_PID=''
  cat "$log_file"
  return "$scenario_status"
}

k6_status=0
run_k6_scenario health.js "$TEST_ROOT/k6-health.log" || k6_status=$?
run_k6_scenario critical-flows.js "$TEST_ROOT/k6-critical.log" || k6_status=$?

python3 - "$RESULTS_DIR/k6-summary.json" "$RESULTS_DIR/k6-critical-summary.json" <<'PY'
import json
from pathlib import Path
import sys

for argument in sys.argv[1:]:
    summary_path = Path(argument)
    if not summary_path.is_file():
        raise SystemExit(f"k6 hat keine JSON-Zusammenfassung geschrieben: {summary_path.name}")
    summary = json.loads(summary_path.read_text(encoding="utf-8"))
    if not summary.get("metrics"):
        raise SystemExit(f"k6-Zusammenfassung {summary_path.name} enthält keine Metriken.")
PY

python3 "$ROOT/docker/performance/test/compare-baseline.py" \
  --baseline "$ROOT/docker/performance/test/baseline.json" \
  --summary "health:$RESULTS_DIR/k6-summary.json" \
  --summary "critical-flows:$RESULTS_DIR/k6-critical-summary.json"

restart_count="$(docker inspect --format '{{.RestartCount}}' "$app_id")"
python3 - "$memory_samples" "$RESULTS_DIR/worker-memory-summary.json" "$restart_count" <<'PY'
import json
from pathlib import Path
import re
import sys

source = Path(sys.argv[1])
destination = Path(sys.argv[2])
restart_count = int(sys.argv[3])
unit_scale = {"B": 1, "kB": 1000, "MB": 1000 ** 2, "GB": 1000 ** 3,
              "KiB": 1024, "MiB": 1024 ** 2, "GiB": 1024 ** 3, "TiB": 1024 ** 4}
samples = []
for line in source.read_text(encoding="utf-8").splitlines()[1:]:
    timestamp, usage = line.split(",", 1)
    match = re.fullmatch(r"([0-9]+(?:\.[0-9]+)?)([A-Za-z]+)", usage.strip())
    if match is None or match.group(2) not in unit_scale:
        continue
    samples.append({"timestamp_utc": timestamp,
                    "memory_bytes": round(float(match.group(1)) * unit_scale[match.group(2)])})
if not samples:
    raise SystemExit("Keine Octane-Worker-Speichermesswerte erfasst.")
summary = {
    "sample_count": len(samples),
    "peak_memory_bytes": max(sample["memory_bytes"] for sample in samples),
    "restart_count": restart_count,
    "started_at": samples[0]["timestamp_utc"],
    "finished_at": samples[-1]["timestamp_utc"],
    "samples": samples,
}
destination.write_text(json.dumps(summary, indent=2) + "\n", encoding="utf-8")
print(f"Octane-Speicher: Spitze {summary['peak_memory_bytes']} Byte, "
      f"{summary['sample_count']} Messpunkte, Neustarts {restart_count}.")
if restart_count:
    raise SystemExit("Octane-Worker wurden während des Lasttests neu gestartet.")
PY
[[ "$k6_status" == 0 ]] || exit "$k6_status"

echo "Octane-Performance-Test erfolgreich; Ergebnisse: $RESULTS_DIR"
