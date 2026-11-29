#!/usr/bin/env bash
set -euo pipefail

ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/../.." && pwd)"
cd "$ROOT"

test -f scripts/security-audit.sh
test -x scripts/security-audit.sh
grep -q 'security:audit)' planer
grep -q 'security:audit' docs/manual/technikhandbuch/codequalitaet-und-workflow.md
grep -q 'Sicherheitsprüfungen' QUALITY.md
grep -q 'run_dev security:audit' planer
grep -q 'composer audit' scripts/security-audit.sh
grep -q 'npm audit' scripts/security-audit.sh

echo 'Security audit tests passed'
