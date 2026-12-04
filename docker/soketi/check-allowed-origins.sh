#!/bin/sh
# Statische Prüfung der Soketi-Origin-Allowlist und der TLS-Weiterleitung.
#
# Der Test liest nur Konfigurationsdateien und verändert nichts. Er kann lokal
# oder in der CI nach `docker compose config -q` ausgeführt werden.
set -eu

ROOT="$(CDPATH= cd -- "$(dirname -- "$0")/../.." && pwd)"
PRODUCTION="$ROOT/compose.production.yaml"
DEVELOPMENT="$ROOT/compose.yaml"
CADDYFILE="$ROOT/docker/caddy/Caddyfile.production"
ENTRYPOINT="$ROOT/docker/soketi/entrypoint.sh"
BROADCASTING="$ROOT/src/config/broadcasting.php"

fail() {
    echo "Soketi-Konfigurationsprüfung fehlgeschlagen: $1" >&2
    exit 1
}

require_match() {
    grep -Fq -- "$1" "$2" || fail "$3"
}

for file in "$PRODUCTION" "$DEVELOPMENT" "$CADDYFILE" "$ENTRYPOINT" "$BROADCASTING"; do
    [ -f "$file" ] || fail "Datei fehlt: $file"
done

require_match 'SOKETI_ALLOWED_ORIGINS: ${SOKETI_ALLOWED_ORIGINS:?SOKETI_ALLOWED_ORIGINS muss gesetzt sein}' \
    "$PRODUCTION" 'Produktion verlangt keine explizite Origin-Liste.'
require_match "SOKETI_ALLOWED_ORIGINS: '\${SOKETI_ALLOWED_ORIGINS:-http://localhost:8180}'" \
    "$DEVELOPMENT" 'Entwicklung hat keine konkrete Origin-Standardeinstellung.'

if grep -h 'SOKETI_ALLOWED_ORIGINS:' "$PRODUCTION" "$DEVELOPMENT" | grep -q '\*'; then
    fail 'Eine Soketi-Origin-Liste enthält eine Wildcard.'
fi

require_match 'origins.includes("*")' "$ENTRYPOINT" 'Das Entrypoint lehnt `*` nicht ab.'
require_match 'new URL(origin)' "$ENTRYPOINT" 'Das Entrypoint prüft die Origin-Syntax nicht.'
require_match 'allowedHeaders' "$ENTRYPOINT" \
    'Das Entrypoint schreibt die erlaubten CORS-Header nicht mit.'
require_match '"methods"' "$ENTRYPOINT" \
    'Das Entrypoint schreibt die erlaubten CORS-Methoden nicht mit.'
require_match "path('/app/*')" "$CADDYFILE" 'Caddy prüft den WebSocket-Pfad nicht.'
require_match '{header.Origin}' "$CADDYFILE" 'Caddy prüft den Handshake-Origin nicht.'
require_match 'reverse_proxy soketi:6001' "$CADDYFILE" 'Caddy leitet /app nicht an Soketi weiter.'
require_match 'soketi: { condition: service_healthy }' "$PRODUCTION" \
    'Caddy wartet nicht auf den Soketi-Gesundheitscheck.'
require_match "browserUsesTls ? 'https'" "$BROADCASTING" \
    'Die Browserkonfiguration erzwingt HTTPS nicht.'
require_match "env('PUSHER_CLIENT_PORT', 443)" "$BROADCASTING" \
    'Der Browserport hat keinen sicheren Standardwert.'

echo 'Soketi-Origin-Allowlist und WSS-Weiterleitung sind konfiguriert.'
