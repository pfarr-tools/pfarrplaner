#!/usr/bin/env bash
set -euo pipefail

ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/../.." && pwd)"
SCRIPT="$ROOT/scripts/update-production.sh"

grep -q 'git -C "\$ROOT" pull --ff-only' "$SCRIPT"
migration_line="$(grep -n 'php artisan migrate --force' "$SCRIPT" | cut -d: -f1)"
role_sync_line="$(grep -nF 'php artisan roles:sync' "$SCRIPT" | cut -d: -f1 || true)"
assets_start_line="$(grep -nF 'up -d --no-deps public-assets' "$SCRIPT" | cut -d: -f1 || true)"

test -n "$migration_line"
test "$(sed -n "${migration_line}p" "$SCRIPT" | grep -c -- '--no-deps')" -eq 0
test -n "$role_sync_line"
test -n "$assets_start_line"
test "$migration_line" -lt "$role_sync_line"
test "$role_sync_line" -lt "$assets_start_line"
grep -Fq 'PFARRPLANER_IMAGE="$image_ref" "${COMPOSE[@]}" run --rm --no-deps app php artisan roles:sync' "$SCRIPT"

PROD_COMPOSE="$ROOT/compose.production.yaml"
soketi_start_line="$(grep -nF 'up -d --wait soketi' "$SCRIPT" | cut -d: -f1 || true)"
workers_start_line="$(grep -nF 'up -d --no-deps app horizon scheduler' "$SCRIPT" | cut -d: -f1 || true)"
test -n "$soketi_start_line"
test -n "$workers_start_line"
test "$soketi_start_line" -lt "$workers_start_line"
grep -Eq 'soketi: \{ condition: service_healthy \}' "$PROD_COMPOSE"

echo 'Production update dependency tests passed'
