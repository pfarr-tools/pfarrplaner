#!/usr/bin/env bash
set -euo pipefail

ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"

die() { echo "Fehler: $*" >&2; exit 2; }

ensure_clean_worktree() {
  if ! git -C "$ROOT" diff --quiet || ! git -C "$ROOT" diff --cached --quiet; then
    die 'Der Arbeitsbaum oder Index ist nicht sauber. Release erst nach Committen der Änderungen starten.'
  fi

  untracked=$(git -C "$ROOT" ls-files --others --exclude-standard)
  [[ -z "$untracked" ]] || die "Nicht versionierte Dateien vorhanden:\n$untracked"
}

check_origin_main() {
  [[ "$(git -C "$ROOT" branch --show-current)" == main ]] || die 'Dieser Schritt muss auf dem Branch main ausgeführt werden.'
  git -C "$ROOT" fetch origin main
  [[ "$(git -C "$ROOT" rev-parse HEAD)" == "$(git -C "$ROOT" rev-parse origin/main)" ]] \
    || die 'Der lokale main stimmt nicht mit origin/main überein. Bitte main aktualisieren und erneut versuchen.'
}

check_direct_release_permission() {
  repository=$(gh repo view --json nameWithOwner --jq .nameWithOwner)
  login=$(gh api user --jq .login)
  permission=$(gh api "repos/$repository/collaborators/$login/permission" --jq .permission)
  [[ "$permission" == admin ]] || die 'Der direkte Release erfordert Admin-Rechte für dieses GitHub-Repository.'
}

release_publish() {
  [[ $# -eq 1 ]] || die 'Verwendung: ./planer release publish'
  ensure_clean_worktree
  check_origin_main

  version=$(node -p "require('$ROOT/src/package.json').version")
  tag="v$version"
  release_message="chore(release): $version"
  head_sha=$(git -C "$ROOT" rev-parse HEAD)

  repository=$(gh repo view --json nameWithOwner --jq .nameWithOwner)
  branch="release/$version"
  pr_count=$(gh pr list --state merged --base main --head "$branch" --json number --jq 'length')
  [[ "$pr_count" == 1 ]] || die "Für $version wurde kein eindeutiger gemergter Release-PR gefunden."

  pr_number=$(gh pr list --state merged --base main --head "$branch" --json number --jq '.[0].number')
  pr_head_sha=$(gh pr view "$pr_number" --json headRefOid --jq .headRefOid)
  pr_merge_sha=$(gh pr view "$pr_number" --json mergeCommit --jq .mergeCommit.oid)
  git -C "$ROOT" fetch --no-tags origin "refs/pull/$pr_number/head"
  fetched_pr_head=$(git -C "$ROOT" rev-parse FETCH_HEAD)
  [[ "$fetched_pr_head" == "$pr_head_sha" ]] \
    || die "Der Head von Release-PR #$pr_number konnte nicht eindeutig geladen werden."
  pr_release_sha=$(git -C "$ROOT" log --format='%H%x09%s' "$pr_head_sha" |
    awk -F '\t' -v message="$release_message" '($2 == message || index($2, message " (") == 1) && !found {commit = $1; found = 1} END {if (found) print commit}')
  [[ -n "$pr_release_sha" ]] \
    || die "Der Release-PR #$pr_number enthält keinen Release-Commit für $version."
  git -C "$ROOT" merge-base --is-ancestor "$pr_merge_sha" "$head_sha" \
    || die 'Der gemergte Release-PR ist nicht in origin/main enthalten.'

  check_conclusion=$(gh api "repos/$repository/commits/$pr_head_sha/check-runs" \
    --jq '[.check_runs[] | select(.name == "Docker-Qualitätsprüfung")] | sort_by(.completed_at // .started_at) | last | .conclusion // "missing"')
  [[ "$check_conclusion" == success ]] \
    || die "Docker-Qualitätsprüfung für Release-PR #$pr_number ist nicht erfolgreich ($check_conclusion)."

  local_tag_commit=$(git -C "$ROOT" rev-parse --verify "$tag^{commit}" 2>/dev/null || true)
  if [[ -n "$local_tag_commit" && "$local_tag_commit" != "$head_sha" ]]; then
    die "Der lokale Tag $tag zeigt auf einen anderen Commit."
  fi

  remote_tag_commit=$(git -C "$ROOT" ls-remote --tags origin "refs/tags/$tag^{}" | cut -f1)
  if [[ -n "$remote_tag_commit" ]]; then
    [[ "$remote_tag_commit" == "$head_sha" ]] || die "Der Tag $tag zeigt auf origin auf einen anderen Commit."
    echo "Release-Tag $tag ist bereits auf dem geprüften main veröffentlicht."
    return 0
  fi

  [[ -n "$local_tag_commit" ]] || git -C "$ROOT" tag -a "$tag" -m "$release_message" "$head_sha"
  git -C "$ROOT" push origin "$tag"

  echo "Release-Tag $tag auf geprüftem main veröffentlicht."
  echo "Nächste Schritte:"
  echo "  ./planer prod backup create"
  echo "  ./planer prod update --ref $tag --backup-confirmed"
}

[[ -f "$ROOT/.env.example" ]] || die '.env.example fehlt.'
command -v git >/dev/null || die 'git wird für den Release benötigt.'
command -v gh >/dev/null || die 'gh ist für die geschützte Release-Veröffentlichung erforderlich.'

if [[ "${1:-}" == publish ]]; then
  release_publish "$@"
  exit 0
fi

direct_release=false
dry_run=false
for argument in "$@"; do
  case "$argument" in
    major|minor|patch|--release-as)
      die 'Manuelle Release-Typ-Overrides sind ab Pfarrplaner 3 entfernt. Der Release-Typ wird ausschließlich aus den Commits bestimmt.'
      ;;
    --direct)
      [[ "$direct_release" == false ]] || die '--direct darf nur einmal angegeben werden.'
      direct_release=true
      ;;
    --dry-run)
      [[ "$dry_run" == false ]] || die '--dry-run darf nur einmal angegeben werden.'
      dry_run=true
      ;;
    *) die 'Verwendung: ./planer release [--dry-run] [--direct|publish]' ;;
  esac
done

command -v npm >/dev/null || die 'npm wird für den Release benötigt.'

if [[ "$dry_run" == true ]]; then
  (
    cd "$ROOT/src"
    PFARRPLANER_MANUAL_ROOT="$ROOT/docs/manual" npm run release -- --dry-run
  )
  exit $?
fi

ensure_clean_worktree
check_origin_main

dry_output=$(cd "$ROOT/src" && PFARRPLANER_MANUAL_ROOT="$ROOT/docs/manual" npm run --silent release -- --dry-run)
if printf '%s' "$dry_output" | grep -q '"release": false'; then
  echo 'Kein Release erforderlich: keine release-relevanten Commits seit dem letzten Release.'
  exit 0
fi

if [[ "$direct_release" == true ]]; then
  check_direct_release_permission
fi

echo "Pfarrplaner-Release vorbereiten (Typ wird aus den Commits bestimmt)."
if [[ "$direct_release" == false ]]; then
  prepare_branch="release/prepare-$(date -u +%Y%m%d%H%M%S)"
  git -C "$ROOT" switch -c "$prepare_branch"
fi
(
  cd "$ROOT/src"
  PFARRPLANER_MANUAL_ROOT="$ROOT/docs/manual" npm run release --
)

version=$(node -p "require('$ROOT/src/package.json').version")
release_message="chore(release): $version"
[[ "$(git -C "$ROOT" show -s --format=%s HEAD)" == "$release_message" ]] \
  || die "Der Release-Commit $release_message wurde nicht erstellt."

if [[ "$direct_release" == true ]]; then
  tag="v$version"
  release_sha=$(git -C "$ROOT" rev-parse HEAD)

  local_tag_commit=$(git -C "$ROOT" rev-parse --verify "$tag^{commit}" 2>/dev/null || true)
  [[ -z "$local_tag_commit" ]] || die "Der lokale Tag $tag existiert bereits."
  remote_tag=$(git -C "$ROOT" ls-remote --tags origin "refs/tags/$tag" "refs/tags/$tag^{}")
  [[ -z "$remote_tag" ]] || die "Der Release-Tag $tag existiert bereits auf origin."

  if ! git -C "$ROOT" push origin "$release_sha:refs/heads/main"; then
    recovery_instructions=$(cat <<EOF
Der vorbereitete Release-Commit ist $release_sha. Der Tag wurde noch nicht erstellt.
Nach Prüfung des Remote-Updates kannst du den Release-Commit mit diesen Schritten
auf den aktuellen main setzen und veröffentlichen (Rebase-Konflikte vorher lösen):
  git fetch origin main && git rebase origin/main
  git push origin HEAD:refs/heads/main
  git tag -a "$tag" -m "$release_message" HEAD && git push origin "$tag"
EOF
)
    die "$recovery_instructions"
  fi

  git -C "$ROOT" tag -a "$tag" -m "$release_message" "$release_sha"
  if ! git -C "$ROOT" push origin "$tag"; then
    die "Tag-Push fehlgeschlagen. Erneut veröffentlichen mit: git push origin \"$tag\""
  fi

  echo "Release-Commit $release_sha nach origin/main gepusht."
  echo "Release-Tag $tag auf origin veröffentlicht; GitHub Actions startet den Release-Workflow."
  echo "Nächste Schritte: ./planer prod backup create && ./planer prod update --ref $tag --backup-confirmed"
  exit 0
fi

branch="release/$version"
git -C "$ROOT" branch -m "$branch"

if git -C "$ROOT" show-ref --verify --quiet "refs/tags/v$version"; then
  die "Der Release-Tag v$version existiert bereits lokal."
fi
remote_tag=$(git -C "$ROOT" ls-remote --tags origin "refs/tags/v$version" "refs/tags/v$version^{}")
[[ -z "$remote_tag" ]] || die "Der Release-Tag v$version existiert bereits auf origin."

git -C "$ROOT" push -u origin "$branch"

pr_body=$(mktemp)
trap 'rm -f "$pr_body"' EXIT
cat > "$pr_body" <<EOF
Release-Vorbereitung für Version $version.

Nach erfolgreichem Merge dieses PRs nach main den Release-Tag mit ./planer release publish erstellen. Der Tag wird erst nach erfolgreicher Docker-Qualitätsprüfung veröffentlicht.
EOF
gh pr create --base main --head "$branch" --title "$release_message" --body-file "$pr_body"

echo "Release-Commit für $version gepusht; PR erstellt."
echo "Nach erfolgreichem Merge auf main ausführen: ./planer release publish"
