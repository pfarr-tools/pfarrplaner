#!/usr/bin/env bash
set -euo pipefail

ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/../.." && pwd)"
DOCKERFILE="$ROOT/Dockerfile"

grep -q 'storage/framework/cache storage/framework/sessions storage/framework/views' "$DOCKERFILE"
! grep -q 'storage/framework/{cache,sessions,views}' "$DOCKERFILE"
grep -q "rm -f public/hot" "$DOCKERFILE"
grep -q '^src/public/hot$' "$ROOT/.dockerignore"

production_stage="$(sed -n '/^FROM base AS production$/,/^FROM /p' "$DOCKERFILE" | sed '$d')"
grep -q 'apt-get install .*nodejs' "$DOCKERFILE"
grep -q 'npm prune --omit=dev' <<<"$production_stage"
grep -q 'COPY --from=node-runtime /usr/local/bin/node /usr/local/bin/node' <<<"$production_stage"
grep -q 'apt-get purge -y nodejs' <<<"$production_stage"

echo 'Dockerfile runtime tests passed'
