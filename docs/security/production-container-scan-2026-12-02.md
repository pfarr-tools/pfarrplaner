# Produktions-Container: Scan und Image-Aktualisierung 2026-12-02

Ausgangspunkt ist die Momentaufnahme vom
[1. Dezember 2026](production-container-scan-2026-12-01.md). Am 2. Dezember
2026 wurden die Images aus `compose.production.yaml` erneut aufgelöst,
aktualisiert, mit unveränderlichen Digests festgelegt und mit Trivy 0.76.2
(Digest `sha256:8f6bb947dbc528902e11f2f5be52f7b519f6a39d5d148f41166f2040499768fb`)
auf HIGH und CRITICAL geprüft. Die Zahlen zählen Trivy-Befunde einschließlich
mehrfach betroffener Pakete, nicht eindeutige CVEs.

## Ergebnis der Aktualisierung

- **FTP-Eingang:** Das CentOS-7-Image wurde durch ein eigenes, gehärtetes Image
  auf Basis von Alpine 3.22 (`docker/ftp/Dockerfile`) ersetzt. Scan:
  **0 HIGH, 0 CRITICAL**.
- **Soketi:** Ebenfalls ein eigenes Image mit gewarteter Basis und fest
  versionierten Paketen (`docker/soketi/Dockerfile`). Scan: **108 HIGH,
  1 CRITICAL**, davon **0 mit verfügbarem Fix**.
- **MariaDB, Redis, MinIO, Caddy, Mailpit:** auf unterstützte Versionen
  aktualisiert und per `@sha256` gepinnt.
- **App-Image:** Der frische Produktions-Build dieses Repositorys wird separat
  gescannt (siehe unten). Das in der Registry liegende
  `pfarrtools/pfarrplaner:latest` ist ein alter Build und nicht maßgeblich.

## Scan-Ergebnisse

| Image | Produktionsrolle | HIGH | CRITICAL | mit Fix verfügbar |
| --- | --- | ---: | ---: | ---: |
| `pfarrplaner-ftp:local` (Alpine 3.22, eigenes Image) | FTP-Eingang | 0 | 0 | 0 |
| `pfarrplaner-soketi:local` (eigenes Image) | WebSocket-Broadcast | 108 | 1 | 0 |
| frischer Produktions-Build (`Dockerfile`, Target `production`) | App, Horizon, Scheduler | 159 | 5 | 0 |
| `mariadb:11.8@sha256:f9c8e…` | Datenbank | 25 | 1 | 0 |
| `redis:7-alpine@sha256:7f7d3…` | Cache und Queue | 7 | 0 | 0 |
| `ghcr.io/coollabsio/minio:RELEASE.2025-10-15T17-29-55Z@sha256:69b55…` | Objektspeicher | 126 | 9 | 0 |
| `caddy:2-alpine@sha256:003a9…` | Web-Proxy | 9 | 0 | 0 |
| `axllent/mailpit:v1.34.1@sha256:1c0be…` | Diagnose-Maildienst (optional) | 7 | 0 | 0 |
| `pfarrtools/pfarrplaner:latest` (alter Registry-Build) | nicht aktuell | 401 | 29 | 0 |

Alle verbleibenden HIGH-/CRITICAL-Befunde haben **keine verfügbare
Fix-Version** (`FixVersion` leer); damit gibt es keinen behebbaren
produktionsrelevanten Befund, den dieses Repository eigenmächtig schließen
könnte. Beispiele sind `bsdutils`/`coreutils` im frischen Debian-12-Build und
`axios` im Node-Teil des Soketi-Images. Neue Upstream-Fixes werden beim
regelmäßigen Scan sichtbar und dann eingearbeitet.

## Entscheidung zur HIGH-Schwelle

`./planer dev quality` blockiert weiterhin **CRITICAL** im App-Image sowie
fehlerhafte Dockerfile-Konfigurationen; eine globale HIGH-Schwelle würde bei
aktuell 0 behebbaren, aber zahlreichen unbehebbaren Befunden dauerhaft rot
laufen und damit keine zusätzliche Sicherheit liefern. Die HIGH-Bestandsaufnahme
läuft stattdessen als regelmäßiger, nicht blockierender Scan mit
`--ignore-unfixed`; eine neue HIGH-Schwelle kann erst blockierend werden, wenn
Trivy für die betroffenen Pakete Fixes meldet. Die Zählungen dieser Datei
dienen als Ausgangswert für diesen Vergleich.

## Verifikation

`scripts/tests/production_runtime_smoke_test.sh` startet ein isoliertes
Compose-Projekt ohne `.env` und ohne Produktionsdaten. Ergebnis vom
2. Dezember 2026:

```text
FTP-Smoke-Test erfolgreich
Healthchecks: ftp=healthy, mailpit=healthy, mariadb=healthy, minio=healthy,
postfix=healthy, redis=healthy, soketi=healthy
```

Der FTP-Test läuft innerhalb des Compose-Netzwerks und prüft Anmeldung sowie
Upload/Download einer Testdatei.

## Reproduzierbarer Aktualisierungsweg

1. Aktuelle Tags und Digests auflösen (`docker compose -f compose.production.yaml config --images`).
2. Images ziehen/bauen und mit Trivy 0.76.2 auf HIGH/CRITICAL scannen.
3. Befunde nach Fix-Verfügbarkeit und Produktionsrelevanz einordnen; behebbare Befunde beheben.
4. `scripts/tests/production_runtime_smoke_test.sh` ausführen.
5. Neue Digests und diese Datei im selben Commit aktualisieren.

Diese Aufnahme ist eine Momentaufnahme, keine laufende Überwachung und keine
Zertifizierung.
