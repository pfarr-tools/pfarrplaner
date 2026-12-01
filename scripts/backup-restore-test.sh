#!/usr/bin/env bash
set -euo pipefail

ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
TEST_ROOT="$(mktemp -d "${TMPDIR:-/tmp}/pfarrplaner-backup-restore.XXXXXX")"
PROJECT="pfarrplaner-restore-test-${RANDOM}-${BASHPID}"
COMPOSE_FILE="$ROOT/docker/backup/test/compose.yaml"
COMPOSE_ENV="$TEST_ROOT/compose.env"
COMPOSE=(docker compose --env-file "$COMPOSE_ENV" --project-name "$PROJECT" --file "$COMPOSE_FILE")
cleanup() {
  local status=$?
  trap - EXIT INT TERM
  if [[ -d "$TEST_ROOT/backups" && -f "$TEST_ROOT/config/backup.yaml" ]]; then
    "${COMPOSE[@]}" run --rm --no-deps --entrypoint /bin/sh backup -lc \
      'chown -R "$(stat -c "%u:%g" /run/test)" /run/test' >/dev/null 2>&1 || status=1
  fi
  "${COMPOSE[@]}" down --volumes --remove-orphans >/dev/null 2>&1 || status=1
  python3 - "$TEST_ROOT" <<'PY' || status=1
from pathlib import Path
import shutil
import sys
import tempfile

path = Path(sys.argv[1]).resolve()
if path.parent != Path(tempfile.gettempdir()).resolve() or not path.name.startswith("pfarrplaner-backup-restore."):
    raise SystemExit("Refusing to remove an unexpected backup test directory.")
shutil.rmtree(path)
PY
  exit "$status"
}
trap cleanup EXIT
trap 'exit 130' INT
trap 'exit 143' TERM

mkdir -p "$TEST_ROOT/config" "$TEST_ROOT/staging" "$TEST_ROOT/backups" \
  "$TEST_ROOT/configuration-original" "$TEST_ROOT/staging/configuration"
chmod 700 "$TEST_ROOT" "$TEST_ROOT/config" "$TEST_ROOT/staging" "$TEST_ROOT/backups" \
  "$TEST_ROOT/configuration-original" "$TEST_ROOT/staging/configuration"
cat > "$COMPOSE_ENV" <<EOF
BACKUP_TEST_DIR=$TEST_ROOT
COMPOSE_PROJECT_NAME=$PROJECT
EOF
cat > "$TEST_ROOT/config/backup.yaml" <<'EOF'
version: 1
policy:
  require_offsite: false
compose:
  project_directory: /workspace
  files: [/workspace/docker/backup/test/compose.yaml]
  database_service: mariadb
  minio_service: minio
capture:
  staging_directory: /workspace/test-staging
  database:
    host: mariadb
    port: 3306
    name: pfarrplaner_restore_test
    user: restore_test
    password: restore_test_password
    dump_flags: [--single-transaction, --quick, --routines, --events, --triggers]
  objects:
    endpoint: http://minio:9000
    bucket: pfarrplaner-restore-test
    access_key: restore_test
    secret_key: restore_test_object_password
  include_paths: [test-staging/configuration]
  exclude_paths: []
repositories:
  local:
    type: local
    enabled: true
    required: true
    path: /backups/repository
    password: restore_test_restic_password
retention:
  keep_daily: 1
  keep_weekly: 1
  keep_monthly: 1
verification:
  check_after_backup: true
  read_data_subset: 1/1
EOF
chmod 600 "$TEST_ROOT/config/backup.yaml"

# Synthetische Konfigurationsdateien als Referenz und als Sicherungsgut.
printf 'APP_ENV=testing\nAPP_URL=http://restore-test.invalid\n' > "$TEST_ROOT/configuration-original/backup-settings.env"
printf 'restore_test:\n  mode: isolated\n  note: Konfigurationsdatei für den Wiederherstellungstest\n' \
  > "$TEST_ROOT/configuration-original/app-settings.yaml"
cp "$TEST_ROOT/configuration-original/backup-settings.env" "$TEST_ROOT/staging/configuration/backup-settings.env"
cp "$TEST_ROOT/configuration-original/app-settings.yaml" "$TEST_ROOT/staging/configuration/app-settings.yaml"
chmod 600 "$TEST_ROOT/configuration-original/"* "$TEST_ROOT/staging/configuration/"*
printf 'before-restore-object\n' > "$TEST_ROOT/object-before.txt"

"${COMPOSE[@]}" build backup
"${COMPOSE[@]}" up --detach mariadb minio
"${COMPOSE[@]}" run --rm --no-deps --entrypoint /bin/sh backup -lc '
  for attempt in $(seq 1 60); do
    if mc alias set local http://minio:9000 restore_test restore_test_object_password >/dev/null 2>&1; then
      mc mb --ignore-existing local/pfarrplaner-restore-test
      exit 0
    fi
    sleep 2
  done
  echo "MinIO did not become ready." >&2
  exit 1
'
database_ready=0
for _ in $(seq 1 60); do
  if "${COMPOSE[@]}" exec --no-TTY mariadb mariadb -h127.0.0.1 -urestore_test -prestore_test_password \
    pfarrplaner_restore_test -e 'SELECT 1' >/dev/null 2>&1; then
    database_ready=1
    break
  fi
  sleep 1
done
((database_ready)) || { echo 'MariaDB did not become ready.' >&2; exit 1; }
"${COMPOSE[@]}" exec --no-TTY mariadb mariadb -urestore_test -prestore_test_password pfarrplaner_restore_test \
  -e "CREATE TABLE restore_probe (id INT PRIMARY KEY, value VARCHAR(100) NOT NULL); INSERT INTO restore_probe VALUES (1, 'before-restore');"
"${COMPOSE[@]}" run --rm --no-deps --entrypoint /bin/sh backup -lc \
  'mc alias set local http://minio:9000 restore_test restore_test_object_password >/dev/null && mc cp /run/test/object-before.txt local/pfarrplaner-restore-test/object.txt'

"${COMPOSE[@]}" run --rm --no-TTY backup create
backup_id="$("${COMPOSE[@]}" run --rm --no-TTY backup list --target local | sed -nE 's/.*"backup_id": "([0-9]{8}T[0-9]{6}Z)".*/\1/p' | head -n 1)"
[[ "$backup_id" =~ ^[0-9]{8}T[0-9]{6}Z$ ]] || { echo 'Backup-ID konnte nicht ermittelt werden.' >&2; exit 1; }
"${COMPOSE[@]}" run --rm --no-TTY backup verify "$backup_id" --target local

# Das Staging-Verzeichnis wird von `backup create` nach dem Upload gelöscht.
# Das Manifest liegt daher im Restic-Snapshot und wird nach dem Restore geprüft.

# Geänderte Konfiguration nach dem Backup: der Restore muss den gesicherten Stand wiederherstellen.
printf 'tampered-after-backup\n' >> "$TEST_ROOT/staging/configuration/backup-settings.env"
printf 'tampered-after-backup\n' >> "$TEST_ROOT/staging/configuration/app-settings.yaml"

"${COMPOSE[@]}" exec --no-TTY mariadb mariadb -urestore_test -prestore_test_password pfarrplaner_restore_test \
  -e "UPDATE restore_probe SET value = 'after-restore' WHERE id = 1; INSERT INTO restore_probe VALUES (2, 'added-after-backup');"
printf 'after-restore-object\n' > "$TEST_ROOT/object-after.txt"
"${COMPOSE[@]}" run --rm --no-TTY --entrypoint /bin/sh backup -lc \
  'mc alias set local http://minio:9000 restore_test restore_test_object_password >/dev/null && mc cp /run/test/object-after.txt local/pfarrplaner-restore-test/added-after-backup.txt'

"${COMPOSE[@]}" run --rm --no-TTY backup restore "$backup_id" --target local --apply --yes

database_value="$("${COMPOSE[@]}" exec --no-TTY mariadb mariadb -N -B -urestore_test -prestore_test_password pfarrplaner_restore_test -e 'SELECT value FROM restore_probe WHERE id = 1;')"
database_rows="$("${COMPOSE[@]}" exec --no-TTY mariadb mariadb -N -B -urestore_test -prestore_test_password pfarrplaner_restore_test -e 'SELECT COUNT(*) FROM restore_probe;')"
[[ "$database_value" == before-restore && "$database_rows" == 1 ]] || {
  echo 'Datenbank entspricht nach dem Restore nicht dem gesicherten Stand.' >&2
  exit 1
}
"${COMPOSE[@]}" run --rm --no-TTY --entrypoint /bin/sh backup -lc \
  'mc alias set local http://minio:9000 restore_test restore_test_object_password >/dev/null && mc cp local/pfarrplaner-restore-test/object.txt /run/test/object-restored.txt && ! mc stat local/pfarrplaner-restore-test/added-after-backup.txt >/dev/null 2>&1'
cmp "$TEST_ROOT/object-before.txt" "$TEST_ROOT/object-restored.txt"
"${COMPOSE[@]}" run --rm --no-TTY --entrypoint /bin/sh backup -lc '
  safety_directory="$(find /backups/pre-restore -mindepth 1 -maxdepth 1 -type d -print -quit)"
  test -n "$safety_directory"
  test -s "$safety_directory/database.sql"
  test -f "$safety_directory/objects/added-after-backup.txt"
  grep -q after-restore "$safety_directory/database.sql"
  echo RESTORE_SAFETY_OK
' | grep -q RESTORE_SAFETY_OK || {
  echo 'Vor-Restore-Sicherung enthält nicht den Zustand vor der Wiederherstellung.' >&2
  exit 1
}

"${COMPOSE[@]}" run --rm --no-deps --entrypoint /bin/sh backup -lc '
  set -eu
  manifest="$(find /backups/restore -type f -path "*/manifest.json" -print -quit)"
  test -n "$manifest"
  grep -q "test-staging/configuration/backup-settings.env" "$manifest"
  grep -q "test-staging/configuration/app-settings.yaml" "$manifest"
  echo RESTORE_CONFIG_MANIFEST_OK
' | grep -q RESTORE_CONFIG_MANIFEST_OK || {
  echo 'Manifest führt die Konfigurationsdateien nicht als Sicherungsgut.' >&2
  exit 1
}

"${COMPOSE[@]}" run --rm --no-deps --entrypoint /bin/sh backup -lc '
  set -eu
  for name in backup-settings.env app-settings.yaml; do
    restored="$(find /backups/restore -type f -path "*/deployment/test-staging/configuration/$name" -print -quit)"
    test -n "$restored"
    cmp "$restored" "/run/test/configuration-original/$name"
    ! grep -q "tampered-after-backup" "$restored"
  done
  echo RESTORE_CONFIG_OK
' | grep -q RESTORE_CONFIG_OK || {
  echo 'Konfigurationsdateien wurden nach dem Restore nicht korrekt wiederhergestellt.' >&2
  exit 1
}

echo "Backup-Restore-Ende-zu-Ende-Test erfolgreich ($backup_id)."
