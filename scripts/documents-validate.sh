#!/usr/bin/env bash
# Optionaler lokaler Öffnungs-/Konvertierungstest für Office-Exporte.
# Kein CI-Gate: LibreOffice ist toleranter als Microsoft PowerPoint.
set -euo pipefail

if [[ $# -eq 0 ]]; then
  printf 'Verwendung: %s DATEI [DATEI ...]\n' "$0" >&2
  printf 'Unterstützt DOCX, XLSX, PPTX und PPTM. SOFFICE_BIN überschreibt die Binary.\n' >&2
  exit 2
fi

soffice_bin="${SOFFICE_BIN:-}"
if [[ -z "$soffice_bin" ]]; then
  for candidate in soffice libreoffice; do
    if command -v "$candidate" >/dev/null 2>&1; then
      soffice_bin="$(command -v "$candidate")"
      break
    fi
  done
fi
if [[ -z "$soffice_bin" ]]; then
  printf 'LibreOffice wurde nicht gefunden. SOFFICE_BIN setzen.\n' >&2
  exit 2
fi

work_dir="$(mktemp -d "${TMPDIR:-/tmp}/pfarrplaner-documents-validate.XXXXXX")"
trap 'rm -rf "$work_dir"' EXIT

profile_dir="$work_dir/profile"
mkdir -p "$profile_dir" "$work_dir/out"
failures=0
checked=0

for document in "$@"; do
  if [[ ! -f "$document" ]]; then
    printf 'Datei nicht gefunden: %s\n' "$document" >&2
    failures=$((failures + 1))
    continue
  fi

  extension="${document##*.}"
  case "${extension,,}" in
    docx|xlsx|pptx|pptm) ;;
    *)
      printf 'Nicht unterstützte Dateiendung: %s\n' "$document" >&2
      failures=$((failures + 1))
      continue
      ;;
  esac

  output_base="$work_dir/out/$(basename "$document" ".$extension").pdf"
  if ! "$soffice_bin" \
    --headless \
    --norestore \
    "-env:UserInstallation=file://$profile_dir" \
    --convert-to pdf \
    --outdir "$work_dir/out" \
    "$document" >/dev/null 2>&1; then
    printf 'LibreOffice-Konvertierung fehlgeschlagen: %s\n' "$document" >&2
    failures=$((failures + 1))
    continue
  fi

  if [[ ! -s "$output_base" ]]; then
    printf 'Kein nichtleeres PDF erzeugt: %s\n' "$document" >&2
    failures=$((failures + 1))
    continue
  fi

  if command -v qpdf >/dev/null 2>&1; then
    if ! qpdf --check "$output_base" >/dev/null 2>&1; then
      printf 'qpdf --check fehlgeschlagen: %s\n' "$output_base" >&2
      failures=$((failures + 1))
      continue
    fi
  fi

  printf 'Geprüft: %s\n' "$document"
  checked=$((checked + 1))
done

printf 'LibreOffice-Sichtprüfung: %d Datei(en) erfolgreich, %d mit Befund\n' "$checked" "$failures"
if [[ "$failures" -gt 0 ]]; then
  exit 1
fi
