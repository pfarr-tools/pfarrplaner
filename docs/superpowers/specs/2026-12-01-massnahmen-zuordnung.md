# Zuordnung der Maßnahmen zu Issues und Commits

Stand: 1. Dezember 2026. Grundlage: das Tracking-Issue #168, das Audit mit den
Boxen 49, 51 bis 57 und 69 sowie die verbindlichen Gates in `QUALITY.md`.

Diese Tabelle ist die Arbeitsgrundlage für die spätere zentrale Aktualisierung
von `QUALITY.md`, `AGENTS.md` und dem Administrationshandbuch. Commit-Spalten
enthalten Vorschläge für Conventional-Commit-Nachrichten; es sind noch keine
Commits erstellt worden.

## Neu umzusetzende Maßnahmen aus dem Audit

| Box | Maßnahme | Issue | Umsetzung in diesem Arbeitsstand | Commit-Vorschlag | Status |
| --- | --- | --- | --- | --- | --- |
| 49 | Antwortzeiten fachkritischer Anwendungsfälle erfassen | #168 | `docker/performance/test/critical-flows.js`, `seed-performance-users.php`, `compose.yaml`, `scripts/performance-test.sh` | `test(performance): Fachkritische Endpunkte messen` | Umgesetzt; Ausführung der Lastläufe erfolgt zentral |
| 51 | Performance-Regressionen automatisiert erkennen | #168 | `docker/performance/test/baseline.json`, `compare-baseline.py`, Aufruf in `scripts/performance-test.sh` | `test(performance): Baseline-Vergleich ergänzen` | Umgesetzt; Baseline nach erstem Messlauf bewusst aktualisieren |
| 52 | Queue-Worker-Verhalten prüfen | #168 | `src/tests/Feature/QueueWorkerIsolationFeatureTest.php` | `test(queue): Worker in isolierter Umgebung prüfen` | Umgesetzt; PHPUnit-Lauf erfolgt zentral |
| 53 | Fehlerbehandlung und Wiederholung relevanter Hintergrundjobs | #168 | `src/tests/Unit/Jobs/ProcessPasswordlessLoginLinkRequestUnitTest.php` | `test(jobs): Wiederholung des Anmeldelink-Jobs absichern` | Testdeclaration für `tries()`/`backoff()` offen; Job-Anpassung zentral nötig |
| 54 | Idempotenz relevanter Hintergrundjobs prüfen | #168 | `src/tests/Unit/Jobs/ProcessPasswordlessLoginLinkRequestUnitTest.php` | `test(jobs): Idempotenz des Anmeldelink-Jobs absichern` | Umgesetzt; Mailfehlerpfad und erneuter Lauf abgedeckt |
| 55 | Deployment-Smoke-Test | #168 | `scripts/deployment-smoke-test.sh` | `test(deployment): Smoke-Test mit konfigurierbarer URL ergänzen` | Umgesetzt; Einbindung in Deploy-Ablauf zentral nötig |
| 56 | Wiederherstellbarkeit inklusive Konfiguration | #168 | `scripts/backup-restore-test.sh` | `test(backup): Konfigurationsdateien im Restore prüfen` | Umgesetzt; dokumentierte Betreiberliste zentral nötig |
| 57 | Release-spezifische Prüfungen vor Deployment | #168 | `.github/workflows/release.yml`, `scripts/tests/release_process_test.sh` | `build(release): Qualitätsgate vor Deployment ergänzen` | Umgesetzt; Musterverifikation über `quality.yml` erfolgt zentral |
| 69 | Zuordnungstabelle aller Maßnahmen | #168 | Diese Datei und `docs/superpowers/specs/2026-12-01-performance-und-betrieb.md` | `docs(quality): Maßnahmenzuordnung dokumentieren` | Umgesetzt |

## Bereits im Repo verankerte Maßnahmen aus #168

| Maßnahme | Issue | Verankerung | Stand |
| --- | --- | --- | --- |
| PHPStan Level 10, leere Baseline, zusätzliche Strict-Rules | #174 | `QUALITY.md`, `src/phpstan.neon` | Umgesetzt |
| Vue-Typprüfung über `vue-tsc` und JSDoc | #176 | `QUALITY.md`, `tsconfig` der App | Umgesetzt |
| Zentral typisierte geteilte Inertia-Props | #187 | `src/resources/js/types/inertia.d.ts`, PHP-Vertragstest | Umgesetzt |
| Autorisierungsmatrix für sensible Endpunkte | #168 | `./planer dev test tests/Feature/Security*` | Umgesetzt, repräsentativ |
| Mutation Testing fachkritischer Module | #168 | `./planer dev mutation:check` | Umgesetzt, eigenständiges Gate |
| Dynamische Webprüfung gegen isolierte Instanz | #168 | `./planer dev security:zap` | Evaluativ |
| Container-Sicherheitsprüfung Produktionsimages | #221 | `./planer dev security:trivy`, `docs/security/production-container-scan-2026-12-01.md` | Offene Folgeissues |
| Vollständige CSP-Durchsetzung | #223 | `QUALITY.md` | Offen |
| OWASP-ASVS-Inventur und Prüfbelege | #225 | `docs/manual/technikhandbuch/asvs-5.0.0-l2-checkliste.csv` | Offen |
| Regelmäßige k6-Langzeittests und Speicherüberwachung | #168 | Workflow `Qualität`, `./planer dev performance:check` | Umgesetzt |
| PHP-Coverage-Ratchet | #168 | `./planer dev coverage:php`, `QUALITY.md` | Umgesetzt, noch kein PR-Gate |
| Backup-Wiederherstellung auf Pull Requests | #168 | `./planer dev backup:restore:test` | Umgesetzt |

## Noch fehlende zentrale Verdrahtung

| Maßnahme | Zuständiger Ort | Grund |
| --- | --- | --- |
| `tries()`/`backoff()` im Job `ProcessPasswordlessLoginLinkRequest` (3 Versuche, 1/5/15 Sekunden), `ShouldQueue` und zugehöriger File-Header | `src/app/Jobs/ProcessPasswordlessLoginLinkRequest.php` | Der erste Testfall aus Box 53 beschreibt den Sollzustand; die Job-Änderung liegt außerhalb des bearbeiteten Dateibereichs |
| Neue k6-Szenarien und Baseline-Vergleich als Gate dokumentieren und in CI/Planer verdrahten | `QUALITY.md`, `planer`, `.github/workflows/quality.yml` | Nur die zentrale Stelle darf neue verbindliche Gates erklären |
| Deployment-Smoke-Test nach dem Produktionsupdate aufrufen | `planer` beziehungsweise `.github/workflows/release.yml` | Das Skript ist vorbereitet, aber noch nicht in den Deploy-Ablauf eingebunden |
| Konfigurationsdateien der Backup-Richtlinie in der Betriebsdokumentation listen | `docs/admin/installation-und-migration.md`, `scripts/bootstrap-backup.sh` | Betreiber müssen wissen, welche Dateien gesichert und wiederhergestellt werden |
| Neue Prüfungen in den Handbüchern beschreiben | Benutzer-, Admin- und Technikhandbuch | Änderungen an Betrieb und Schnittstellen erfordern konsistente Handbücher |

## Hinweise zur Fortschreibung

- Keine Baseline, Ignore-Regel oder Toleranz darf zur Unterdrückung eines
  echten Befunds erweitert werden.
- Jede neu hinzugefügte Zeile in `QUALITY.md` benötigt einen frisch
  erfolgreichen Lauf des zugehörigen Befehls.
- Die Tabelle wird mit dem Abschluss-Commit aktualisiert; danach folgt die
  zentrale `QUALITY.md`-Aktualisierung in einem eigenen, reviewten Schritt.
