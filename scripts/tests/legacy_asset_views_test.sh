#!/usr/bin/env bash
set -euo pipefail

ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/../.." && pwd)"
VIEWS=(
  "$ROOT/src/resources/views/layouts/app.blade.php"
  "$ROOT/src/resources/views/layouts/public.blade.php"
  "$ROOT/src/resources/views/whatis.blade.php"
  "$ROOT/src/resources/views/errors/503.blade.php"
  "$ROOT/src/resources/views/public/absences.blade.php"
)

for view in "${VIEWS[@]}"; do
  ! grep -q 'mix(' "$view"
  ! grep -Fq "asset('css/app.css')" "$view"
  ! grep -Fq "asset('css/pfarrplaner.css')" "$view"
  grep -Fq "@vite('resources/css/prebuild.css')" "$view"
done

LEGACY_PUBLIC_VIEWS=(
  "$ROOT/src/resources/views/layouts/public.blade.php"
  "$ROOT/src/resources/views/public/absences.blade.php"
)

for view in "${LEGACY_PUBLIC_VIEWS[@]}"; do
  ! grep -Fq "asset('js/app.js')" "$view"
done

if grep -R -n -E "mix\(|asset\('(css/app\.css|css/pfarrplaner\.css|js/app\.js)'\)" "$ROOT/src/resources/views"; then
  echo 'Views referenzieren weiterhin nicht mehr gebaute Legacy-Assets.' >&2
  exit 1
fi

grep -Fq "'resources/css/prebuild.css'" "$ROOT/src/vite.config.js"
echo 'Legacy asset views use the Vite CSS entry.'
