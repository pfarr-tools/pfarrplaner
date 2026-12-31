#!/usr/bin/env bash
set -euo pipefail

repository="${PFARRPLANER_IMAGE_REPOSITORY:-pfarrtools/pfarrplaner}"
keep_tag=''

die() { echo "Fehler: $*" >&2; exit 2; }

while [[ $# -gt 0 ]]; do
  case "$1" in
    --repository) [[ $# -ge 2 ]] || die '--repository benötigt einen Wert'; repository="$2"; shift ;;
    --tag) [[ $# -ge 2 ]] || die '--tag benötigt einen Wert'; keep_tag="$2"; shift ;;
    *) die "Unbekannte Option: $1" ;;
  esac
  shift
done

command -v docker >/dev/null || die 'Docker wird für die Bereinigung benötigt.'

echo 'Docker-Build-Cache bereinigen.'
docker builder prune --all --force
docker image prune --force

latest_release_tag() {
  local tags="$1"
  local semver_tags calver_tags
  calver_tags=$(printf '%s\n' "$tags" | grep -E '^v?[0-9]{4}\.[0-9]+\.[0-9]+$' || true)
  semver_tags=$(printf '%s\n' "$tags" | grep -E '^v?[0-9]+\.[0-9]+\.[0-9]+$' | grep -vE '^v?[0-9]{4}\.' || true)
  if [[ -n "$semver_tags" ]]; then
    printf '%s\n' "$semver_tags" | sort -V | tail -n 1
  elif [[ -n "$calver_tags" ]]; then
    printf '%s\n' "$calver_tags" | sort -V | tail -n 1
  fi
}

cleanup_repository() {
  local image_repository="$1"
  local selected_keep="$keep_tag"
  local image
  local -a release_images=()
  local -a images_to_remove=()

  mapfile -t release_images < <(
    docker image ls --format '{{.Repository}}:{{.Tag}}' "$image_repository" |
      sed -nE "s#^${image_repository//\//\\/}:((v?[0-9]{4}\.[0-9]+\.[0-9]+|v?[0-9]+\.[0-9]+\.[0-9]+))\$#\1#p" |
      sort -u
  )

  if [[ -n "$selected_keep" ]] && [[ " ${release_images[*]} " == *" $selected_keep "* ]]; then
    :
  elif ((${#release_images[@]} > 0)); then
    selected_keep=$(latest_release_tag "$(printf '%s\n' "${release_images[@]}")")
  else
    selected_keep=''
  fi

  for image in "${release_images[@]}"; do
    [[ "$image" == "$selected_keep" ]] || images_to_remove+=("$image_repository:$image")
  done

  if ((${#images_to_remove[@]} > 0)); then
    echo "Alte lokale Release-Images aus ${image_repository} entfernen: ${images_to_remove[*]}"
    docker image rm "${images_to_remove[@]}"
  fi
}

cleanup_repository 'pfarrplaner-app'
cleanup_repository "$repository"
