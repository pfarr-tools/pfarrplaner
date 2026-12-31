#!/usr/bin/env bash
set -euo pipefail

# Prüft PR-Titel und Commits auf Conventional-Commit-Konformität.

pattern='^[a-z]+(\([^)]*\))?!?: .+'
failures=0

if [[ -n "${PR_TITLE:-}" ]] && [[ ! "$PR_TITLE" =~ $pattern ]]; then
  echo "PR-Titel entspricht nicht Conventional Commits: $PR_TITLE" >&2
  failures=1
fi

base_ref="${BASE_REF:-main}"
range="origin/${base_ref}..HEAD"
if ! git rev-parse --verify --quiet "origin/${base_ref}" >/dev/null; then
  range='HEAD'
fi

while IFS= read -r subject; do
  [[ -n "$subject" ]] || continue
  case "$subject" in
    Merge\ *|Revert\ *|Revert\ \"*) continue ;;
  esac
  if [[ ! "$subject" =~ $pattern ]]; then
    echo "Commit entspricht nicht Conventional Commits: $subject" >&2
    failures=1
  fi
done < <(git log "$range" --format=%s)

if ((failures)); then
  echo 'Bitte Conventional Commits mit deutscher Beschreibung verwenden.' >&2
  exit 1
fi

echo 'Conventional-Commit-Prüfung bestanden.'
