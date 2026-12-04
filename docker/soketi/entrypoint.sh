#!/bin/sh
# Erzeugt die Soketi-Konfiguration aus der erlaubten Origin-Liste.
#
# Soketi 1.6.1 kennt keine Umgebungsvariable für `cors.origin`; die Liste wird
# deshalb zur Laufzeit in eine JSON-Konfiguration geschrieben. Eine leere Liste
# oder ein `*` wird abgelehnt, damit kein stilles Fallback auf eine Wildcard
# entsteht. Der WebSocket-Handshake wird zusätzlich vom produktiven Caddy auf
# die Origin der eigenen App geprüft.
set -eu

if [ -z "${SOKETI_ALLOWED_ORIGINS:-}" ]; then
    echo 'SOKETI_ALLOWED_ORIGINS muss eine kommaseparierte Liste exakter Origins enthalten.' >&2
    exit 1
fi

ORIGINS_JSON="$(SOKETI_ALLOWED_ORIGINS="$SOKETI_ALLOWED_ORIGINS" node -e '
const raw = process.env.SOKETI_ALLOWED_ORIGINS ?? ""
const origins = raw.split(",").map((value) => value.trim()).filter((value) => value !== "")
if (origins.length === 0 || origins.includes("*")) {
    process.exit(1)
}
for (const origin of origins) {
    let parsed
    try {
        parsed = new URL(origin)
    } catch (error) {
        process.exit(1)
    }
    if (!["http:", "https:"].includes(parsed.protocol)) {
        process.exit(1)
    }
    if (parsed.hostname === "" || parsed.hostname.includes("*")) {
        process.exit(1)
    }
    if (parsed.pathname !== "/" || parsed.search !== "" || parsed.hash !== "") {
        process.exit(1)
    }
    if (parsed.username !== "" || parsed.password !== "") {
        process.exit(1)
    }
}
process.stdout.write(JSON.stringify(origins))
')" || {
    echo 'SOKETI_ALLOWED_ORIGINS enthält eine ungültige Origin.' >&2
    exit 1
}

# Soketi ersetzt die vollständige `cors`-Konfiguration, statt sie mit den
# Standardwerten zusammenzuführen. Deshalb müssen Methoden und erlaubte Header
# neben der geprüften Origin-Liste mitgeschrieben werden; sonst bricht
# corsMiddleware beim ersten HTTP-Request mit undefined ab.
printf '{"cors":{"credentials":true,"origin":%s,"methods":["GET","POST","PUT","DELETE","OPTIONS"],"allowedHeaders":["Origin","Content-Type","X-Auth-Token","X-Requested-With","Accept","Authorization","X-CSRF-TOKEN","XSRF-TOKEN","X-Socket-Id"]}}\n' "$ORIGINS_JSON" > /tmp/pfarrplaner-soketi.json

exec node /app/node_modules/@soketi/soketi/bin/server.js start --config=/tmp/pfarrplaner-soketi.json "$@"
