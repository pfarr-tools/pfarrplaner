# Performance- und Betriebsprüfungen vom 1. Dezember 2026

Issue: #168 (übergeordnet), Umsetzung auf dem Branch `tasks/code-quality`.

Dieses Dokument beschreibt die Ausgestaltung der Prüfungen aus den Boxen 49,
51, 52, 53, 54, 55, 56 und 57. Es ersetzt weder `QUALITY.md` noch das
Administrationshandbuch; die zentrale Verdrahtung dieser Dokumente erfolgt
gesondert (siehe [Zuordnungstabelle](2026-12-01-massnahmen-zuordnung.md)).

## Grundsätze

- Alle Last-, Worker- und Wiederherstellungstests laufen in einem eigenen
  Compose-Projekt mit frischem Volumen und ohne `.env`-Datei.
- Es werden ausschließlich synthetische Testdaten verwendet. Produktionsdaten,
  Produktionsdatenbanken und vorhandene Backups werden nie überschrieben.
- Ports stammen aus der Compose-Konfiguration der isolierten Instanz; die
  Deployment-Prüfung erhält ihre Basis-URL aus `DEPLOYMENT_SMOKE_BASE_URL`
  beziehungsweise `APP_URL`.
- Die Qualitätsgates werden nicht abgeschwächt. Die neue Baseline ergänzt die
  k6-Schwellenwerte als Ratchet, sie ersetzt sie nicht.

## BOX 49: Antwortzeiten fachkritischer Anwendungsfälle

`docker/performance/test/critical-flows.js` ergänzt den bestehenden
Health-Lasttest um einen zweiten k6-Lauf im selben isolierten Compose-Projekt:

1. `GET /login` liefert die Inertia-Anmeldeseite und das `XSRF-TOKEN`-Cookie.
2. `POST /login/demo` meldet das synthetische Konto
   `performance@example.test` an. Der Demologin ist in der Testinstanz über
   `DEMO_MODE=true` aktiv und je virtueller Benutzerin nur einmal nötig; damit
   bleibt der Throttle von sechs Anmeldungen pro Minute und IP unberührt.
3. `GET /kalender` ruft die geschützte Kernansicht mit derselben Session ab.

Das Konto wird von `docker/performance/test/seed-performance-users.php` nach
`php artisan migrate --force` und `php artisan db:seed --class=RoleSeeder`
ausschließlich in der frischen Testdatenbank angelegt. `scripts/performance-test.sh`
führt beide Szenarien nacheinander aus und schreibt getrennte
Zusammenfassungen (`k6-summary.json`, `k6-critical-summary.json`).

Schwellenwerte: p95 unter 1000 ms für den Gesamtlauf und die Anmeldeschritte,
p95 unter 1200 ms für die Kalenderansicht, Fehlerquote unter 1 %, Prüfquote
über 99 %. Der Health-Test behält seine bisherigen Grenzen (p95 unter 500 ms,
Fehlerquote unter 1 %).

## BOX 51: Performance-Regressionen automatisiert erkennen

`docker/performance/test/baseline.json` enthält:

- `schema_version`, `updated_at` und eine Pflichtbegründung `reason`,
- Toleranzen (`duration_relative`, `duration_absolute_ms`, `rate_absolute`),
- je Szenario die Werte `http_req_duration_p95_ms`, `http_req_failed_rate`
  und `checks_rate`.

`docker/performance/test/compare-baseline.py` liest die k6-Zusammenfassungen,
vergleicht die drei Kennzahlen mit den Toleranzen und bricht bei einer
Verschlechterung ab. Das Skript ist schreibgeschützt und wird von
`scripts/performance-test.sh` nach beiden Lastläufen aufgerufen. Fehlende
Metriken, unbekannte Szenarien und eine unvollständige Baseline sind Fehler.

Der erste Eintrag ist bewusst aus den dokumentierten Grenzwerten in
`QUALITY.md` abgeleitet und als solcher begründet. Er wird nach dem ersten
sauberen Lauf gegen die isolierte Instanz durch gemessene Werte ersetzt.

### Aktualisierungsprozess

1. Ursache der Verschlechterung klären und beheben oder die neue Leistung
   fachlich freigeben.
2. `baseline.json` manuell ändern: `updated_at` auf den Zeitpunkt der
   Freigabe setzen und `reason` um den konkreten Anlass ergänzen.
3. Die Änderung in einem eigenen Commit mit deutscher Beschreibung
   (beispielsweise `test(performance): Baseline nach Kalenderoptimierung anheben`)
   reviewen lassen.
4. Anschließend den Lasttest erneut ausführen; der Vergleich muss grün sein.

Eine automatische Aktualisierung, pauschale Toleranzerhöhung oder das
Entfernen eines Szenarios zur Umgehung eines Fehlschlags ist unzulässig.

## BOX 52: Verhalten von Queue-Workern

`src/tests/Feature/QueueWorkerIsolationFeatureTest.php` erzeugt in der
abgesicherten SQLite-`:memory:`-Testumgebung eine eigene `jobs`-Tabelle und
eine Belegtabelle. Ein fachneutraler Testjob schreibt eine Markierung in
diese Datenbank. Geprüft werden:

- `queue:work --once` verarbeitet genau einen Job und endet mit Rückgabecode 0,
- `queue:work --stop-when-empty` verarbeitet die restlichen Jobs und endet
  ebenfalls mit 0,
- ein weiterer Leerlauf endet ohne Verarbeitung und ohne Restjobs.

`Tests\TestCase` verhindert vorher, dass die Dev- oder Produktionsdatenbank
angesprochen wird.

## BOX 53 und 54: Fehlerbehandlung, Wiederholung und Idempotenz

`src/tests/Unit/Jobs/ProcessPasswordlessLoginLinkRequestUnitTest.php` deckt ab:

- Deklaration einer begrenzten Wiederholung (`tries`) mit gestaffeltem
  `backoff` (1, 5 und 15 Sekunden),
- Mailfehler löschen den gerade erzeugten Link,
- ein erneuter Lauf nach Mailfehler erzeugt genau einen brauchbaren Link,
- ein zweiter Erfolgslauf macht den vorherigen ungenutzten Link ungültig,
  sodass nie zwei gültige Links gleichzeitig bestehen.

Zentrale Verdrahtung: Der Job `src/app/Jobs/ProcessPasswordlessLoginLinkRequest`
muss dafür `ShouldQueue` beziehungsweise die Queueable-Fluent-Methoden
`tries()` und `backoff()` erhalten. Diese Änderung liegt außerhalb des hier
bearbeiteten Dateibereichs und ist im Report als offen vermerkt. Bis sie
erfolgt, ist der erste Testfall bewusst rot; er beschreibt den Sollzustand.

## BOX 55: Deployment-Smoke-Test

`scripts/deployment-smoke-test.sh` verlangt `DEPLOYMENT_SMOKE_BASE_URL` oder
`APP_URL` mit `http://` beziehungsweise `https://` und prüft ohne festen Port:

- `GET /api/health` mit HTTP 200, `status: ok` und `db: connected`,
- `GET /login` mit HTTP 200, Inertia-Seite und `XSRF-TOKEN`-Cookie,
- `GET /csrf-cookie` mit HTTP 204,
- `GET /kalender` ohne Anmeldung mit HTTP 302 und Weiterleitung zur Anmeldung.

`DEPLOYMENT_SMOKE_TIMEOUT` begrenzt die Wartezeit je Anfrage. Das Skript
verwendet `set -euo pipefail` und meldet jeden fehlgeschlagenen Schritt auf
Deutsch.

## BOX 56: Wiederherstellung mitsamt Konfiguration

`scripts/backup-restore-test.sh` ergänzt das bestehende, isolierte
Backup-Restore-Szenario um zwei synthetische Konfigurationsdateien unter
`test-staging/configuration`. Sie werden über `include_paths` gesichert. Der
Test prüft nach dem Backup das Manifest und verändert danach die kopierten
Dateien. Nach dem Restore vergleicht er die wiederhergestellten Dateien mit
der unveränderten Referenz und stellt sicher, dass die nach dem Backup
eingefügte Markierung fehlt. Die bisherigen Datenbank-, MinIO- und
Vor-Restore-Sicherungsprüfungen bleiben unverändert aktiv.

## BOX 57: Release-spezifische Prüfungen

`.github/workflows/release.yml` enthält den Job `quality-gate` vor
`production-image` und `manual`. Er führt auf dem Release-Tag frisch
`./planer dev format:check`, `./planer dev quality`,
`./planer dev test --no-browser --no-js`, `./planer dev test:mariadb`,
`./planer dev migration:test` und `./planer dev backup:restore:test` aus.
Alle Action-Referenzen bleiben auf vollständige Commit-SHAs gepinnt und mit
Versions-Tag kommentiert. `scripts/tests/release_process_test.sh` prüft das
Gate und seine Verdrahtung.
