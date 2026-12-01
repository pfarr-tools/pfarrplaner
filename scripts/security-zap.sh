#!/usr/bin/env bash
set -euo pipefail

ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
PROJECT="pfarrplaner-zap-test-${RANDOM}-${BASHPID}"
COMPOSE_FILE="$ROOT/docker/security/zap/test/compose.yaml"
ZAP_RESULTS_DIR="${ZAP_RESULTS_DIR:-$ROOT/build/security/zap/$PROJECT}"
ZAP_SPIDER_MINUTES="${ZAP_SPIDER_MINUTES:-1}"

if [[ ! "$ZAP_SPIDER_MINUTES" =~ ^[1-9][0-9]*$ ]]; then
  echo 'ZAP_SPIDER_MINUTES muss eine positive ganze Zahl sein.' >&2
  exit 2
fi

mkdir -p "$ZAP_RESULTS_DIR"
ZAP_RESULTS_DIR="$(cd "$ZAP_RESULTS_DIR" && pwd)"
ZAP_UID="$(id -u)"
ZAP_GID="$(id -g)"
export ZAP_RESULTS_DIR ZAP_SPIDER_MINUTES ZAP_UID ZAP_GID
TEST_ROOT="$(mktemp -d "${TMPDIR:-/tmp}/pfarrplaner-zap-test.XXXXXX")"
COMPOSE_ENV="$TEST_ROOT/compose.env"
COMPOSE=()

cleanup() {
  local status=$?
  trap - EXIT INT TERM
  if ((status != 0)) && ((${#COMPOSE[@]})); then
    "${COMPOSE[@]}" logs --no-color --tail=80 app mariadb >&2 || true
  fi
  if ((${#COMPOSE[@]})); then
    "${COMPOSE[@]}" down --volumes --rmi local --remove-orphans >/dev/null 2>&1 || status=1
  fi
  python3 - "$TEST_ROOT" <<'PY' || status=1
from pathlib import Path
import shutil
import sys
import tempfile

path = Path(sys.argv[1]).resolve()
if path.parent != Path(tempfile.gettempdir()).resolve() or not path.name.startswith("pfarrplaner-zap-test."):
    raise SystemExit("Refusing to remove an unexpected ZAP test directory.")
shutil.rmtree(path)
PY
  exit "$status"
}
trap cleanup EXIT
trap 'exit 130' INT
trap 'exit 143' TERM

cat > "$COMPOSE_ENV" <<EOF
ZAP_RESULTS_DIR=$ZAP_RESULTS_DIR
ZAP_SPIDER_MINUTES=$ZAP_SPIDER_MINUTES
ZAP_UID=$ZAP_UID
ZAP_GID=$ZAP_GID
EOF
chmod 600 "$COMPOSE_ENV"
COMPOSE=(docker compose --env-file "$COMPOSE_ENV" --project-name "$PROJECT" --file "$COMPOSE_FILE")

"${COMPOSE[@]}" config --quiet
"${COMPOSE[@]}" build app
"${COMPOSE[@]}" up --detach --wait mariadb
"${COMPOSE[@]}" run --rm app php artisan migrate --force
"${COMPOSE[@]}" up --detach --wait app
"${COMPOSE[@]}" up --detach --wait web
"${COMPOSE[@]}" run --rm --no-deps zap

for report in zap-report.html zap-report.json; do
  if [[ ! -s "$ZAP_RESULTS_DIR/$report" ]]; then
    echo "ZAP-Bericht fehlt oder ist leer: $ZAP_RESULTS_DIR/$report" >&2
    exit 1
  fi
done

echo "ZAP-Berichte: $ZAP_RESULTS_DIR/zap-report.html und $ZAP_RESULTS_DIR/zap-report.json"
