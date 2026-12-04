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
grep -q 'security:semgrep)' planer
grep -q 'run_dev security:semgrep' planer
grep -q 'composer audit' scripts/security-audit.sh
grep -q 'npm audit' scripts/security-audit.sh
grep -q 'semgrep/semgrep:1.187.0@sha256:' compose.yaml
grep -q 'p/php' compose.yaml
grep -q 'p/javascript' compose.yaml
grep -q 'p/github-actions' compose.yaml
grep -q 'security:trivy)' planer
grep -q 'run_dev security:trivy' planer
grep -q 'aquasec/trivy:0.76.2@sha256:' compose.yaml
grep -q 'docker image save' scripts/security-trivy.sh

echo 'Security audit tests passed'
