#!/usr/bin/env bash
set -euo pipefail

ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/../.." && pwd)"
TEST_ROOT="$(mktemp -d)"
trap 'rm -rf "$TEST_ROOT"' EXIT

mkdir -p "$TEST_ROOT/bin"
cat > "$TEST_ROOT/bin/docker" <<'EOF'
#!/usr/bin/env bash
printf '%s\n' "$*" >> "${PLANER_ROUTING_LOG:?}"
EOF
chmod +x "$TEST_ROOT/bin/docker"

run_and_assert() {
  local expected_file="$1"
  shift
  : > "$PLANER_ROUTING_LOG"
  PATH="$TEST_ROOT/bin:$PATH" "$ROOT/planer" "$@" >/dev/null
  diff -u "$expected_file" "$PLANER_ROUTING_LOG"
}

run_and_assert_rejected() {
  : > "$PLANER_ROUTING_LOG"
  local status=0
  if PATH="$TEST_ROOT/bin:$PATH" "$ROOT/planer" "$@" > /dev/null 2> "$TEST_ROOT/stderr"; then
    status=0
  else
    status=$?
  fi
  test "$status" -eq 2
  test ! -s "$PLANER_ROUTING_LOG"
  grep -q './planer dev test' "$TEST_ROOT/stderr"
}

printf 'compose -f %s/compose.production.yaml up -d\n' "$ROOT" > "$TEST_ROOT/production-up"
PLANER_ROUTING_LOG="$TEST_ROOT/log" run_and_assert "$TEST_ROOT/production-up" up -d

printf 'compose -f %s/compose.yaml up -d\n' "$ROOT" > "$TEST_ROOT/development-up"
PLANER_ROUTING_LOG="$TEST_ROOT/log" run_and_assert "$TEST_ROOT/development-up" dev up -d

printf 'compose -f %s/compose.production.yaml exec --user www-data -e XDG_CONFIG_HOME=/tmp/config app php artisan about\n' "$ROOT" > "$TEST_ROOT/production-artisan"
PLANER_ROUTING_LOG="$TEST_ROOT/log" run_and_assert "$TEST_ROOT/production-artisan" artisan about

printf 'compose -f %s/compose.yaml exec -T -u 0 app sh -c if [ -e storage/logs/query.log ]; then chmod 666 storage/logs/query.log; fi\n' "$ROOT" > "$TEST_ROOT/development-test"
printf 'compose -f %s/compose.yaml exec --user www-data -e APP_ENV=testing -e DB_CONNECTION=sqlite -e DB_DATABASE=:memory: -e APP_KEY=base64:MTIzNDU2Nzg5MDEyMzQ1Njc4OTAxMjM0NTY3ODkwMTI= -e DATABASE_KEY=base64:MTIzNDU2Nzg5MDEyMzQ1Njc4OTAxMjM0NTY3ODkwMTI= -e APP_NAME=Pfarrplaner -e PUSHER_APP_ID=1 -e PUSHER_APP_KEY=testing-key -e PUSHER_APP_SECRET=testing-secret app php artisan test\n' "$ROOT" >> "$TEST_ROOT/development-test"
printf 'compose -f %s/compose.yaml exec -T -u 0 app sh -c if [ -e storage/logs/query.log ]; then chmod 666 storage/logs/query.log; fi\n' "$ROOT" >> "$TEST_ROOT/development-test"
PLANER_ROUTING_LOG="$TEST_ROOT/log" run_and_assert "$TEST_ROOT/development-test" dev test
sed 's|app php artisan test$|app php artisan test tests/Architecture --no-browser --no-js|' \
  "$TEST_ROOT/development-test" > "$TEST_ROOT/development-architecture-check"
PLANER_ROUTING_LOG="$TEST_ROOT/log" run_and_assert "$TEST_ROOT/development-architecture-check" dev architecture:check

PLANER_ROUTING_LOG="$TEST_ROOT/log" run_and_assert_rejected dev exec app php artisan test

printf 'compose -f %s/compose.production.yaml ps\n' "$ROOT" > "$TEST_ROOT/production-alias"
PLANER_ROUTING_LOG="$TEST_ROOT/log" run_and_assert "$TEST_ROOT/production-alias" prod ps

"$ROOT/planer" install --help > "$TEST_ROOT/install-help"
"$ROOT/planer" bootstrap --help > "$TEST_ROOT/bootstrap-help"
grep -q './planer install' "$TEST_ROOT/install-help"
grep -q './planer install' "$TEST_ROOT/bootstrap-help"

grep -q 'legacy-migrate.sh.*"\$@" --prod' "$ROOT/planer"
grep -q 'PLANER_MANUAL_DEV=1' "$ROOT/planer"

echo 'planer routing tests passed'
