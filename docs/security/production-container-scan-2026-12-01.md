# Produktions-Container: Trivy-Momentaufnahme

Am 1. Dezember 2026 wurden die Images aus `compose.production.yaml` mit
Trivy 0.76.2 auf HIGH- und CRITICAL-Schwachstellen untersucht. Die Zahlen
geben Trivy-Funde einschließlich mehrfach betroffener Pakete wieder; sie sind
keine Zahl eindeutiger CVEs. Der Scan verwendete die an diesem Tag aufgelösten
Tags und Digests und ist keine fortlaufende Überwachung.

| Image | Produktionsrolle | HIGH | CRITICAL | Einordnung |
| --- | --- | ---: | ---: | --- |
| `pfarrtools/pfarrplaner:latest` (vorhandenes Registry-Image) | App, Horizon, Scheduler, öffentliche Assets | 388 | 27 | Image-Erstellungsdatum 8. Juni 2026; nicht der aktuelle Build |
| `caddy:2-alpine` | Web-Proxy | 2 | 0 | beide Funde behebbar |
| `mariadb:11` | Datenbank | 25 | 1 | alle Funde laut Trivy behebbar |
| `redis:7-alpine` | Cache und Queue | 2 | 0 | zwei Paketbefunde, gleicher CVE |
| `ghcr.io/coollabsio/minio:latest` | Objektspeicher | 126 | 9 | veraltete Image-Basis; überwiegend behebbar |
| `quay.io/soketi/soketi:latest` | WebSocket-Dienst | 283 | 19 | alte Debian-/Node-Abhängigkeiten; letzte Upstream-Version 1.6.1 |
| `axllent/mailpit:latest` | Entwicklungs-/Diagnose-Maildienst | 0 | 0 | keine HIGH-/CRITICAL-Funde |
| `fauria/vsftpd:latest` | FTP-Eingang | 103 | 1 | Image basiert auf CentOS 7; 60 HIGH-Funde behebbar |
| `boky/postfix:v5.1.0` (Digest gepinnt, optionales Profil) | Mail-Relay | 529 | 38 | 450 HIGH-Funde behebbar |

Zusätzlich wurden die beiden offiziellen Postfix-Varianten v5.2.1 untersucht:
das Debian-Image hatte 253 HIGH und 8 CRITICAL, das Alpine-Image 99 HIGH und
2 CRITICAL. Die Alpine-Variante ist wegen Änderungen am Datenbank-Backend
(Berkeley DB zu LMDB) kein ungeprüfter Drop-in-Wechsel.

Der aktuelle `production`-Build dieses Repositorys wurde am selben Tag frisch
gebaut. Er entfernt nach dem Vite-Build Node.js und `node_modules`, aktualisiert
Debian-Sicherheitspakete im finalen Image und enthält danach 0 HIGH- und
0 CRITICAL-Funde. PHP-FPM-Konfiguration, Swoole-Modul und Chromium wurden im
Image geprüft. Chromium bleibt erforderlich, weil die Anwendung damit PDFs
erzeugt.

## Grenzen und Folgeschritte

- Floating Tags können sich zwischen den Läufen ändern; vor einem Update muss
  das tatsächlich aufgelöste Image erneut gescannt und getestet werden.
- Ein HIGH-Gate für alle Images würde derzeit wegen der übrigen Runtime-Images
  fehlschlagen. Das lokale Trivy-Qualitätsgate prüft deshalb weiterhin
  kritische Dockerfile-Konfigurationen und behebbare kritische CVEs des
  Entwicklungs-App-Images.
- Image-Pinning, regelmäßige Aktualisierung und Laufzeit-Scans für die übrigen
  Produktionsimages sind in #221 und den dort angelegten Folgeissues zu planen.
- Diese CVE-Inventur bewertet keine Erreichbarkeit, Exploit-Voraussetzungen,
  kompensierenden Maßnahmen oder tatsächliche Ausnutzbarkeit in der Anwendung.
