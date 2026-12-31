#!/usr/bin/env bash
set -euo pipefail

ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/../.." && pwd)"

grep -q 'release)' "$ROOT/planer"
test -x "$ROOT/scripts/release.sh"
grep -q 'npm run release' "$ROOT/scripts/release.sh"
! grep -q 'build-production.sh.*--push' "$ROOT/scripts/release.sh"
grep -q 'cleanup-build-artifacts.sh' "$ROOT/scripts/build-production.sh"
grep -q 'release_publish' "$ROOT/scripts/release.sh"
grep -q -- '--direct' "$ROOT/scripts/release.sh"
grep -q 'check_direct_release_permission' "$ROOT/scripts/release.sh"
grep -Fq 'gh api "repos/$repository/collaborators/$login/permission"' "$ROOT/scripts/release.sh"
grep -Fq '[[ "$permission" == admin ]]' "$ROOT/scripts/release.sh"
grep -q 'git -C "$ROOT" push -u origin "$branch"' "$ROOT/scripts/release.sh"
grep -q 'gh pr create' "$ROOT/scripts/release.sh"
! grep -q 'push origin main' "$ROOT/scripts/release.sh"
grep -Fq 'git -C "$ROOT" push origin "$release_sha:refs/heads/main"' "$ROOT/scripts/release.sh"
grep -Fq 'Der vorbereitete Release-Commit ist $release_sha.' "$ROOT/scripts/release.sh"
grep -Fq 'git fetch origin main && git rebase origin/main' "$ROOT/scripts/release.sh"
grep -Fq 'git push origin HEAD:refs/heads/main' "$ROOT/scripts/release.sh"
grep -Fq 'git tag -a "$tag" -m "$release_message" HEAD && git push origin "$tag"' "$ROOT/scripts/release.sh"
grep -Fq 'Tag-Push fehlgeschlagen. Erneut veröffentlichen mit: git push origin \"$tag\"' "$ROOT/scripts/release.sh"
grep -Fq 'Der Release-Typ darf nur einmal angegeben werden.' "$ROOT/scripts/release.sh"
grep -Fq -- '--direct darf nur einmal angegeben werden.' "$ROOT/scripts/release.sh"
direct_permission_line=$(grep -n 'check_direct_release_permission$' "$ROOT/scripts/release.sh" | tail -n 1 | cut -d: -f1)
release_mutation_line=$(grep -n 'PFARRPLANER_MANUAL_ROOT=.*npm run release' "$ROOT/scripts/release.sh" | cut -d: -f1)
direct_local_tag_check_line=$(grep -Fn 'local_tag_commit=$(git -C "$ROOT" rev-parse --verify "$tag^{commit}"' "$ROOT/scripts/release.sh" | tail -n 1 | cut -d: -f1)
direct_remote_tag_check_line=$(grep -Fn 'remote_tag=$(git -C "$ROOT" ls-remote --tags origin "refs/tags/$tag"' "$ROOT/scripts/release.sh" | tail -n 1 | cut -d: -f1)
main_push_line=$(grep -n 'git -C "$ROOT" push origin "$release_sha:refs/heads/main"' "$ROOT/scripts/release.sh" | cut -d: -f1)
tag_create_line=$(grep -n 'git -C "$ROOT" tag -a "$tag"' "$ROOT/scripts/release.sh" | tail -n 1 | cut -d: -f1)
tag_push_line=$(grep -n 'git -C "$ROOT" push origin "$tag"' "$ROOT/scripts/release.sh" | tail -n 1 | cut -d: -f1)
test "$direct_permission_line" -lt "$release_mutation_line"
test "$direct_local_tag_check_line" -lt "$main_push_line"
test "$direct_remote_tag_check_line" -lt "$main_push_line"
test "$main_push_line" -lt "$tag_create_line"
test "$tag_create_line" -lt "$tag_push_line"
! grep -Fq 'git -C "$ROOT" push --force' "$ROOT/scripts/release.sh"
grep -q 'Docker-Qualitätsprüfung' "$ROOT/scripts/release.sh"
grep -q 'git -C "$ROOT" push origin "$tag"' "$ROOT/scripts/release.sh"
grep -q 'gh pr list --state merged --base main --head' "$ROOT/scripts/release.sh"
grep -q 'pr_release_sha=' "$ROOT/scripts/release.sh"
grep -q 'git -C "$ROOT" fetch --no-tags origin "refs/pull/$pr_number/head"' "$ROOT/scripts/release.sh"
grep -Fq "git -C \"\$ROOT\" log --format='%H%x09%s' \"\$pr_head_sha\"" "$ROOT/scripts/release.sh"
grep -Fq 'END {if (found) print commit}' "$ROOT/scripts/release.sh"
grep -q 'git -C "$ROOT" merge-base --is-ancestor "$pr_merge_sha" "$head_sha"' "$ROOT/scripts/release.sh"
grep -q 'origin/main' "$ROOT/scripts/release.sh"
test "$(grep -n 'check_conclusion=$(gh api' "$ROOT/scripts/release.sh" | cut -d: -f1)" -lt \
  "$(grep -n 'git -C "\$ROOT" tag -a' "$ROOT/scripts/release.sh" | head -n 1 | cut -d: -f1)"
! grep -q "\['dev', 'manual', 'all'\]" "$ROOT/src/scripts/release.js"
grep -q -- '--skip.tag' "$ROOT/src/scripts/release.js"
grep -q "'src/CHANGELOG.md'" "$ROOT/src/scripts/release.js"
grep -q "'src/package.json'" "$ROOT/src/scripts/release.js"
grep -q "'src/package-lock.json'" "$ROOT/src/scripts/release.js"
! grep -q 'git tag -a' "$ROOT/src/scripts/release.js"
test -f "$ROOT/src/scripts/release-version.js"
grep -Fq "require('./release-version')" "$ROOT/src/scripts/release.js"
grep -Fq 'resolveReleasePlan({' "$ROOT/src/scripts/release.js"
grep -Fq 'npx standard-version --release-as ${plan.version} --skip.commit --skip.tag' "$ROOT/src/scripts/release.js"
! grep -Fq 'currentYear !== versionMajor' "$ROOT/src/scripts/release.js"
grep -Fq 'Europe/Berlin' "$ROOT/src/scripts/release-version.js"
grep -Fq "requestedType === 'major'" "$ROOT/src/scripts/release-version.js"
grep -Fq 'Der Release-Typ major wird im Übergangsschema' "$ROOT/scripts/release.sh"
grep -Fq 'YYYY.MINOR.PATCH' "$ROOT/AGENTS.md"
grep -Fq 'YYYY.MINOR.PATCH' "$ROOT/src/AGENTS.md"
grep -Fq 'YYYY.MINOR.PATCH' "$ROOT/docs/admin/installation-und-migration.md"
grep -Fq 'YYYY.MINOR.PATCH' "$ROOT/docs/manual/technikhandbuch/deployment.md"
grep -Fq 'YYYY.MINOR.PATCH' "$ROOT/README.md"
WORKFLOW="$ROOT/.github/workflows/release.yml"
test -f "$WORKFLOW"
grep -q "tags:" "$WORKFLOW"
grep -q '^  workflow_dispatch:$' "$WORKFLOW"
test "$(grep -Fc "if: github.event_name == 'push'" "$WORKFLOW")" -eq 5
grep -q 'docker/build-push-action' "$WORKFLOW"
grep -Fq 'tags: ${{ env.IMAGE_REPOSITORY }}:${{ github.ref_name }}' "$WORKFLOW"
grep -q '^  quality-gate:' "$WORKFLOW"
test "$(grep -Fc 'needs: [quality-gate]' "$WORKFLOW")" -eq 2
grep -q './planer dev format:check' "$WORKFLOW"
grep -q './planer dev quality' "$WORKFLOW"
grep -q './planer dev test --no-browser --no-js' "$WORKFLOW"
grep -q './planer dev test:mariadb' "$WORKFLOW"
grep -q './planer dev migration:test' "$WORKFLOW"
grep -q './planer dev backup:restore:test' "$WORKFLOW"
grep -q 'docker/bake-action@59cb1203cd42bcefd40a1b6d73b589e48c86040e # v7' "$WORKFLOW"
grep -q 'actions/checkout@3d3c42e5aac5ba805825da76410c181273ba90b1 # v7.0.1' "$WORKFLOW"
grep -q 'manual all' "$WORKFLOW"
grep -q 'manual deploy' "$WORKFLOW"
grep -q 'DOCKERHUB_TOKEN' "$WORKFLOW"
grep -q 'MANUAL_DEPLOY_SSH_KEY' "$WORKFLOW"
grep -q '^  deploy-production:' "$WORKFLOW"
grep -q 'needs: \[production-image, manual\]' "$WORKFLOW"
grep -q '^    environment: production$' "$WORKFLOW"
grep -q 'fromJSON(vars.PRODUCTION_HOSTS)' "$WORKFLOW"
grep -q 'max-parallel: 1' "$WORKFLOW"
grep -q 'PRODUCTION_DEPLOY_SSH_KEY' "$WORKFLOW"
grep -q 'PRODUCTION_DEPLOY_KNOWN_HOSTS' "$WORKFLOW"
grep -q '&& git -c core.filemode=false pull --ff-only origin main && chmod' "$WORKFLOW"
grep -q '&& ./planer prod backup create && ./planer prod update' "$WORKFLOW"
grep -q './planer prod backup create' "$WORKFLOW"
grep -q './planer prod update --ref' "$WORKFLOW"
grep -q -- '--backup-confirmed' "$WORKFLOW"
grep -q 'pfarrtools/pfarrplaner:vVERSION' "$ROOT/docs/admin/installation-und-migration.md"
grep -q 'pfarrtools/pfarrplaner:vVERSION' "$ROOT/docs/manual/technikhandbuch/deployment.md"
grep -q 'release publish' "$ROOT/README.md"
grep -q 'release publish' "$ROOT/docs/admin/installation-und-migration.md"
grep -q 'release publish' "$ROOT/docs/manual/technikhandbuch/deployment.md"

# Nicht veröffentlichender Release-Smoke-Test: Die Workflow-Struktur wird
# statisch geprüft, ohne GitHub-Zugriff, ohne echte Zugangsdaten und ohne
# Veröffentlichung. Secret-Zugriffe sind nur in Jobs mit Environment erlaubt.

workflow_job_block() {
  awk -v header="  ${1}:" '
    /^  [A-Za-z0-9_-]+:$/ { inside = ($0 == header) }
    inside { print }
  ' "$WORKFLOW"
}

assert_job_environment() {
  test "$(workflow_job_block "$1" | grep -Ec "^    environment: ${2}$")" -eq 1
}

assert_job_secret() {
  workflow_job_block "$1" | grep -Fq "secrets.${2}"
}

assert_job_push_guard() {
  workflow_job_block "$1" | grep -Fq "if: github.event_name == 'push'"
}

assert_job_environment 'production-image' 'dockerhub'
assert_job_environment 'manual' 'manual'
assert_job_environment 'deploy-production' 'production'

assert_job_secret 'production-image' 'DOCKERHUB_USERNAME'
assert_job_secret 'production-image' 'DOCKERHUB_TOKEN'
assert_job_secret 'manual' 'MANUAL_DEPLOY_SSH_KEY'
assert_job_secret 'manual' 'MANUAL_DEPLOY_KNOWN_HOSTS'
assert_job_secret 'deploy-production' 'PRODUCTION_DEPLOY_SSH_KEY'
assert_job_secret 'deploy-production' 'PRODUCTION_DEPLOY_KNOWN_HOSTS'

used_secrets=$(grep -oE 'secrets[.][A-Z][A-Z0-9_]*' "$WORKFLOW" | cut -d. -f2 | sort -u)
expected_secrets=$(
  printf '%s\n' \
    DOCKERHUB_TOKEN \
    DOCKERHUB_USERNAME \
    MANUAL_DEPLOY_KNOWN_HOSTS \
    MANUAL_DEPLOY_SSH_KEY \
    PRODUCTION_DEPLOY_KNOWN_HOSTS \
    PRODUCTION_DEPLOY_SSH_KEY | sort -u
)
test "$used_secrets" = "$expected_secrets"

secret_environment_errors=$(
  awk '
    /^  [A-Za-z0-9_-]+:$/ {
      if (job != "" && uses_secret && !has_environment) {
        print "Job " job " nutzt Secrets ohne Environment."
      }
      job = substr($0, 3, length($0) - 3)
      uses_secret = 0
      has_environment = 0
    }
    /secrets[.]/ { uses_secret = 1 }
    /^    environment:[[:space:]]/ { has_environment = 1 }
    END {
      if (job != "" && uses_secret && !has_environment) {
        print "Job " job " nutzt Secrets ohne Environment."
      }
    }
  ' "$WORKFLOW"
)
test -z "$secret_environment_errors"

assert_job_push_guard 'production-image'
assert_job_push_guard 'deploy-production'
test "$(workflow_job_block 'manual' | grep -Fc "if: github.event_name == 'push'")" -eq 3
test -z "$(workflow_job_block 'quality-gate' | grep -o 'secrets[.][A-Z_]*' || true)"

test ! -e "$ROOT/src/scripts/docker-build.js"
test ! -e "$ROOT/src/.woodpecker.yml"
test ! -e "$ROOT/src/Dockerfile"
test ! -e "$ROOT/src/compose.dev.yaml"
! grep -q 'docker:build' "$ROOT/src/package.json"
! grep -q 'docker-build.js' "$ROOT/src/scripts/release.js"
grep -q 'src/vendor' "$ROOT/.dockerignore"
grep -q 'backups' "$ROOT/.dockerignore"

echo 'Release process tests passed'
