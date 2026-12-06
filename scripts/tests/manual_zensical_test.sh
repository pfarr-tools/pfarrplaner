#!/usr/bin/env bash
set -euo pipefail

ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/../.." && pwd)"
BUILD_SCRIPT="$ROOT/src/scripts/build-manual-site.js"
REQUIREMENTS="$ROOT/src/requirements-manual.txt"
DOCKERFILE="$ROOT/docker/manual/Dockerfile"
TECHNICAL_MANUAL="$ROOT/docs/manual/technikhandbuch/laufzeit-und-build.md"

grep -Eq '^zensical>=' "$REQUIREMENTS"
grep -Eq '^mkdocs-exporter>=' "$REQUIREMENTS"
! grep -Eq '^mkdocs[[:space:]]*[><=]' "$REQUIREMENTS"
! grep -q 'mkdocs-to-pdf' "$REQUIREMENTS"

grep -q 'ZENSICAL_BIN' "$BUILD_SCRIPT"
grep -q 'MKDOCS_EXPORTER_BIN' "$BUILD_SCRIPT"
grep -q 'variant: classic' "$BUILD_SCRIPT"
grep -q 'zensical.extensions.emoji.twemoji' "$BUILD_SCRIPT"
! grep -q 'material.extensions.emoji' "$BUILD_SCRIPT"
grep -q "'build', '-f', CONFIG_FILE" "$BUILD_SCRIPT"
grep -q "'build', '-f', paths.configFile" "$BUILD_SCRIPT"
! grep -q "'mkdocs', 'build'" "$BUILD_SCRIPT"
grep -q 'formats:' "$BUILD_SCRIPT"
grep -q 'books:' "$BUILD_SCRIPT"

grep -q 'ZENSICAL_BIN' "$DOCKERFILE"
grep -q 'MKDOCS_EXPORTER_BIN' "$DOCKERFILE"
grep -q 'playwright install' "$DOCKERFILE"
grep -q 'node:22-trixie-slim' "$DOCKERFILE"

grep -q 'Zensical' "$TECHNICAL_MANUAL"
grep -q 'mkdocs-exporter' "$TECHNICAL_MANUAL"

echo 'Manual Zensical tests passed'
