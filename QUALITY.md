# Verbindliche Qualitätsstandards

Dieses Dokument ist die zentrale, verbindliche Referenz für Codequalität im
Pfarrplaner. Es gilt für manuelle Entwicklung und für KI-Coding-Agenten.
Die Regeln in [`AGENTS.md`](AGENTS.md) bleiben ergänzend gültig. Eine
Absenkung dieser Anforderungen bedarf einer ausdrücklichen Freigabe.

## Qualitätsgates

Alle Prüfungen laufen in der Docker-Umgebung. Folgende Befehle sind vor einem
Merge nach `main` frisch und erfolgreich auszuführen:

| Prüfung | Befehl | Zielwert |
| --- | --- | --- |
| Formatierung | `./planer dev format:check` | 0 Abweichungen |
| PHPStan/Larastan | `./planer dev analyse` | 0 Fehler, Level 10, Baseline leer |
| Psalm-Taint-Analyse | `./planer dev taint:check` | 0 Taint-Befunde |
| Architekturregeln | `./planer dev architecture:check` | 0 neue Verstöße gegen Modulgrenzen |
| PHPDoc/JSDoc | `./planer dev docs:check` | 0 fehlende Blöcke |
| Barrierefreiheit | `./planer dev a11y:check` | 0 Verstöße, Baseline leer |
| Browser-Barrierefreiheit | `./planer dev test:e2e` | 0 neue axe-core-Verstöße auf repräsentativen Seiten |
| E2E-Browsersuite | `./planer dev test:e2e` | 0 Fehler in den isolierten Playwright-Szenarien |
| Duplikatanalyse | `./planer dev duplication:check` | 0 blockierende Befunde (nicht-blockierende Hinweise erlaubt) |
| Deployment-Smoke-Test | `./planer dev deployment:smoke <URL>` | Health, Anmeldeseite und geschützte Ansicht erreichbar |
| TypeScript/Vue | `./planer dev typecheck` | 0 Typfehler |
| OpenAPI/TypeScript-Verträge | `./planer dev api:types:check` | 0 Abweichungen |
| ESLint | `./planer dev lint` | 0 Fehler, 0 Warnungen |
| Dead-Code-Erkennung | `./planer dev deadcode:check` | 0 Befunde |
| JavaScript-Abdeckung | `./planer dev coverage:check` | Mindestens 25 % Anweisungen, 23 % Zweige, 18 % Funktionen, 26 % Zeilen |
| Mutation Testing | `./planer dev mutation:check` | Mindestens 50 % Mutationsscore in fachkritischen Modulen (eigenständiges Gate) |
| Abhängigkeitsprüfung | `./planer dev security:audit` | 0 Advisories, blockierend |
| Semgrep-Codeanalyse | `./planer dev security:semgrep` | 0 Findings aus `p/php`, `p/javascript` und `p/github-actions`, blockierend |
| Container-Sicherheitsprüfung | `./planer dev security:trivy` | 0 kritische Dockerfile- oder App-Image-Befunde, blockierend |
| Dynamische Webprüfung | `./planer dev security:zap` | passiver ZAP-Baseline-Bericht gegen isolierte Testinstanz; derzeit evaluativ |
| Secret-Scan | `./planer dev secrets:check` | 0 eingecheckte Zugangsdaten, blockierend |
| GitHub-Actions-Workflows | `./planer dev workflows:check` | actionlint und zizmor ohne Findings |
| Autorisierungstests | `./planer dev test tests/Feature/Security*` | 0 Fehler |
| Kombinierte Prüfung | `./planer dev quality` | erfolgreich |
| PHP-Tests | `./planer dev test --no-browser --no-js` | 0 Fehler |
| MariaDB-Paritätstests | `./planer dev test:mariadb` | repräsentative Featuretests auf isolierter MariaDB |
| Migrationstests | `./planer dev migration:test` | 0 Fehler |
| Dokumentenvalidierung | `./planer dev documents:check` | 0 Fehler |
| Octane-Integration | `./planer dev octane:check` | 0 Fehler |
| Backup-Wiederherstellung | `./planer dev backup:restore:test` | Datenbank, Objekte und Vor-Restore-Sicherung korrekt wiederhergestellt |
| Octane-Performance | `./planer dev performance:check` | p95 unter 500 ms, Fehlerquote unter 1 %, keine Worker-Neustarts |
| JavaScript-Tests | `./planer dev npm run test:js:run` | 0 Fehler |

`./planer dev quality` bündelt die Prüfungen einschließlich der
Architekturregeln schreibgeschützt; Formatierung
wird zusätzlich manuell mit `./planer dev format` korrigiert. Automatisch
korrigierbare ESLint-Befunde werden ausdrücklich mit
`./planer dev lint:fix` behoben; auch dieser Befehl ist kein Teil von
`quality`. Die reguläre PHPUnit-Suite verwendet Docker und eine isolierte
SQLite-Testumgebung. `./planer dev test:mariadb` ergänzt auf Pull Requests
repräsentative Featuretests mit einer eigens gestarteten MariaDB, einem
separaten Compose-Projekt und einem temporären Volume. Generierte und vendored JavaScript-Dateien
(`build/**`, `public/js/app.js`, `public/js/vue-app.js`,
`public/landing/assets/vendor/**`) sind von ESLint ausgenommen, weil sie nicht
aus Anwendungsquellen stammen. Formatierungsregeln sind in ESLint über
`eslint-config-prettier` abgeschaltet; Prettier ist die alleinige Instanz für
Formatierung, ESLint prüft fachliche und semantische Regeln. Mutation Testing
läuft über Stryker mit dem Vitest-Runner und ist auf fachkritische Module
begrenzt. Wegen der Laufzeit ist es ein eigenständiges, vor dem Merge
auszuführendes Gate und nicht Teil von `./planer dev quality`.

Die Autorisierungstests kombinieren positive und negative Policy-Prüfungen mit
HTTP-Regressionstests für sensible Endpunkte. Für Gottesdienste und
Benutzerverwaltung sind Gemeindegrenzen, Les-/Schreibstufen und die
Super-Admin-Ausnahme zusätzlich in
`docs/manual/technikhandbuch/sicherheitsaudit.md` zusammengefasst. Diese
repräsentative Matrix ersetzt noch keine vollständige Prüfung aller Rollen,
Ressourcen und Authentifizierungswege.

`./planer dev documents:check` validiert generierte Dokumente in Docker: DOCX
und XLSX werden als ZIP-Archive mit ihren Pflichtbestandteilen und wieder
eingelesenen Zellwerten geprüft; ein PDF-Report wird mit Chromium erzeugt und
mit `qpdf --check` strukturell validiert. Bei DOCX wird zusätzlich auf
unverfälschte UTF-8-Zeichen geprüft.

`./planer dev a11y:check` prüft Blade- und Vue-Templates statisch auf `<img>`
ohne `alt` und `<html>` ohne `lang`. Die früheren 57 `alt`-Altlasten wurden an
der Ursache behoben; `src/quality/a11y-baseline.txt` ist leer, neue Verstöße
brechen den Lauf ab. Die `lang`-Attribute wurden an allen 14 betroffenen
Stellen nachgezogen. Kontrast, Fokusreihenfolge und dynamisch gerendertes DOM
prüft die Playwright-Suite mit `@axe-core/playwright` in `./planer dev
test:e2e`; die manuelle Prüfliste liegt unter
`docs/manual/technikhandbuch/barrierefreiheit-pruefliste.md`.

`./planer dev octane:check` prüft den Vertrag des Long-Running-Servers:
Swoole als Standardtreiber, String-basierte Trust-Proxies, aktive
State-Reset-Listener, statische Anwendungsobjekte, Benutzer-/Mandantenisolation
und der Austausch des Request-Bindings zwischen aufeinanderfolgenden Requests.
`./planer dev octane:integration:check` ergänzt einen echten Swoole-Worker in
einem isolierten Compose-Projekt: wechselnde Requests zweier Benutzer,
Memory-Trend mit Schwellenwert und ein nachweisbarer Worker-Neustart über
`--max-requests`. Die bestehenden Shell-Regressionstests für den Betrieb
bleiben davon unberührt.

`./planer dev backup:restore:test` erstellt ein synthetisches Backup in einem
eigenständigen Compose-Projekt und stellt es auf temporärer MariaDB und MinIO
wieder her. Der Test prüft die gesicherten Daten und die Vor-Restore-Sicherung;
sein `trap` entfernt nur dieses Compose-Projekt, dessen Volumes und sein
temporäres Verzeichnis. Er läuft zusätzlich zu den Qualitätsgates auf jedem
Pull Request.

`./planer dev test:mariadb` startet eine zweite, vollständig getrennte
Compose-Umgebung mit MariaDB und führt repräsentative Sicherheits-, HTTP-,
Schema-, Legacy-Pivot- und Morph-Featuretests aus. Die Tests erzwingen
`APP_ENV=testing`, den Host `mariadb`, den Datenbanknamen
`pfarrplaner_mariadb_test` und einen eigenständigen Benutzer. Die Umgebung
liest keine `.env`-Datei und löscht ihr eigenes Volume nach jedem Lauf.

`./planer dev migration:test` prüft Migrationskonventionen und vollständige
Neuinstallationen sowie den Upgrade-Pfad aus dem letzten Release `v2026.22.4`.
Für den Upgrade-Test wird dessen archivierte Migrationskette anhand eines
SHA-256-Manifests verifiziert, auf einer getrennten SQLite-Datenbank
angewendet und anschließend mit den aktuellen Migrationen fortgesetzt. Dabei
werden Bestandsdaten, die deterministische Legacy-Pivot-Bereinigung, die
Morph-Alias-Migration, die neuen Unique-Indizes und zentrale neue Tabellen
geprüft. Der Pull-Request-Workflow führt den Befehl als eigenes Gate aus.

`./planer dev security:semgrep` scannt PHP, JavaScript/TypeScript und
GitHub-Actions-Workflows mit den expliziten Semgrep-Community-Regelsätzen
`p/php`, `p/javascript` und `p/github-actions`. Der
Container ist auf Semgrep `1.187.0` per Image-Digest gepinnt, läuft ohne
Zusatzrechte als nicht privilegierter Benutzer und hat nur lesenden Zugriff auf
das Repository. Ein separates Docker-Netz erlaubt den Abruf der Regelpakete,
ohne Zugriff auf das Anwendungsnetz; Metrikübertragung ist abgeschaltet. Der
Laravel-Entwicklungsrouter `src/server.php` ist explizit ausgeschlossen, weil
eine Semgrep-Regel dort den lokalen Dateipfad-Check des eingebauten
PHP-Entwicklungsservers als unsicheren Dateizugriff einstuft. Findings brechen
den Scan ab. Die Regeln selbst werden bei
jedem Lauf aus der Semgrep Registry bezogen und können sich unabhängig vom
gepinnten Scanner aktualisieren.

`./planer dev security:trivy` prüft Dockerfiles und das lokal gebaute App-Image
mit Trivy `0.76.2` per Image-Digest. Der Scanner erhält das Repository nur
schreibgeschützt und liest das App-Image aus einem temporären `docker save`-
Archiv; der Docker-Socket wird nicht in den Scanner-Container gereicht. Die
Prüfung blockiert kritische Fehlkonfigurationen und behebbare kritische CVEs im
Entwicklungsimage. Zusätzlich baut sie das Produktionsziel frisch und
blockiert dort behebbare HIGH- und CRITICAL-CVEs. Die Image-Scans berücksichtigen
mit `--ignore-unfixed` ausschließlich CVEs mit verfügbarem Fix. Der behhebbare
CVE `CVE-2026-137199` in der Projektabhängigkeit
`cross-spawn` wurde durch ein Lockfile-Update auf Version `7.1.2` behoben. Die
gleiche Meldung aus dem npm-Paket des Node-Buildwerkzeugs ist in `.trivyignore`
aufgrund des Windows-only-Ausnutzungspfads begründet ausgenommen. Die
Vulnerability-Datenbank wird über ein dediziertes Docker-Netz geladen und im
Compose-Volume zwischengespeichert. Trivy unterstützt Compose-Dateien nicht
als eigenen Konfigurationstyp; die Compose-Datei wird weiterhin mit
`docker compose config -q` validiert.

Die Produktions-Compose-Images wurden am 1. Dezember 2026 zusätzlich mit
Trivy auf HIGH- und CRITICAL-CVEs untersucht. Das frisch gebaute
Produktions-App-Image enthält nach Entfernung der Node-Buildwerkzeuge und
Aktualisierung der Debian-Sicherheitspakete keine solchen Befunde. Die übrigen
Runtime-Images weisen weiterhin HIGH-/CRITICAL-Befunde auf; die Zählung,
Image-Rollen und Grenzen dieses Momentaufnahmen-Scans stehen in
[`docs/security/production-container-scan-2026-12-01.md`](docs/security/production-container-scan-2026-12-01.md).
Ein globales HIGH-Gate für alle Runtime-Images ist daher noch nicht
zuverlässig. Die Nachverfolgung vom 2. Dezember 2026 hat die Images auf
unterstützte Versionen und feste Digests gehärtet; die verbleibenden HIGH-/CRITICAL-
Befunde haben keine verfügbaren Fixes und werden als nicht blockierende
Bestandsaufnahme in
[`docs/security/production-container-scan-2026-12-02.md`](docs/security/production-container-scan-2026-12-02.md)
geführt. Die Ergebnisse werden in #221 und den dort verlinkten Folgeissues
abgearbeitet.

`./planer dev security:zap` baut eine eigene Test-App, startet dafür eine
frische MariaDB in einem separaten Compose-Projekt und führt den passiven
OWASP-ZAP-Baseline-Scan gegen diese Instanz aus. Das ZAP-Image ist auf
Version 2.17.1 und einen unveränderlichen Digest gepinnt. Das interne Compose-
Netz hat keinen externen Zugang; es gibt keine Host-Ports, und die vorhandene
Entwicklungs- oder Produktionsdatenbank wird nicht verwendet. HTML- und
JSON-Berichte bleiben unter `build/security/zap/<Compose-Projekt>`; der
Test-Stack und sein MariaDB-Volume werden auch bei Fehlern entfernt. Der Baseline-Scan crawlt
öffentlich erreichbare Seiten und wertet Antworten passiv aus; geschützte
Bereiche und authentifizierte Abläufe werden dadurch nicht abgedeckt. Der Scan
bleibt wegen dieser begrenzten Abdeckung und des großen Scanner-Images
evaluativ und ist weder Teil des schnellen Qualitätslaufs noch der CI. Aktive
Scans sind ausdrücklich nicht Bestandteil dieses Befehls.

Der Baseline-Lauf vom 1. Dezember 2026 erreichte 34 URLs mit 0 FAIL-Alerts.
Der aktuelle Lauf erkennt die CSP-Report-Only-Antworten und bestätigt die
Clickjacking- und `nosniff`-Header. Er meldet weiter das erwartete
JavaScript-lesbare `XSRF-TOKEN`-Cookie (nicht das Session-Cookie), erkannte
GPL-Lizenzkommentare, die unvollständige erzwingende `frame-ancestors`-Policy
und den Report-Only-Modus. Die vier ZAP-CSP-Hinweise beziehen sich auf die
weiterhin aktive, fokussierte Caddy-Policy; ZAP wertet den Report-Only-Header
separat als nicht erzwingend. Die vollständige CSP-Ausarbeitung ist in
[Issue #223](https://github.com/pfarr-tools/pfarrplaner/issues/223)
nachverfolgt. HTML-Antworten senden jetzt zusätzlich eine CSP im
Report-Only-Modus; sie blockiert noch keine Ressourcen. Der authentifizierte
Bereich bleibt durch den öffentlichen ZAP-Crawl ungetestet, und die
Report-Only-Policy muss nach dem Browser-Feedback erst noch durchgesetzt
werden.

OWASP ASVS 5.0.0 Level 2 ist die interne Sicherheitsreview-Baseline. Das
technische Handbuch enthält eine versionierte Inventur der 253 Anforderungen
aus Level 1 und 2 in
[`asvs-5.0.0-l2-checkliste.csv`](docs/manual/technikhandbuch/asvs-5.0.0-l2-checkliste.csv).
Alle Einträge sind mit Anwendbarkeit, Status und Beleg bewertet; bestätigte
Lücken haben eigene Folge-Issues und werden in
[Issue #225](https://github.com/pfarr-tools/pfarrplaner/issues/225)
nachgehalten. Die Matrix ist kein Konformitätsnachweis und behauptet keine
Zertifizierung.

## Regelmäßige CI-Metriken

Der Workflow `Qualität` läuft zusätzlich zu Pull Requests wöchentlich montags
um 04:17 UTC auf `main` und kann manuell gestartet werden. Diese Läufe führen
nach dem vollständigen Qualitätsgate Mutation Testing und einen zehnminütigen
k6-Langzeittest aus. Der Test baut das Produktionsimage in einem isolierten
Compose-Projekt, prüft `/api/health` mit fünf virtuellen Benutzer:innen und
erfasst währenddessen alle zwei Sekunden den Octane-Worker-Speicher. Er
verwendet ein frisches MariaDB-Volume und keine `.env`-Datei. Das
JavaScript-Coverage-HTML, die k6-Zusammenfassung und die Speichermesswerte
werden für 30 Tage als Workflow-Artefakt aufbewahrt und können im Abschnitt
„Artifacts“ des Actions-Laufs heruntergeladen werden. Die PHP-Line-Coverage
wird ebenfalls bei den regelmäßigen Läufen gemessen; Text-, Clover- und
HTML-Berichte werden zusammen mit den anderen Qualitätsmetriken archiviert.
Der Ratchet wurde nach zusätzlichen SSRF-Validierungstests schrittweise auf
32,86 % (9.051/27.546 ausführbare Zeilen) angehoben. Er ist noch kein blockierendes
Pull-Request-Gate und liegt deutlich unter den langfristigen Zielen von 80 %
globaler beziehungsweise 95 % kritischer Zeilenabdeckung. Die Messung erfasst
`src/app`, nutzt PCOV nur im Entwicklungsimage und läuft mit PHPUnit unter
SQLite `:memory:`; Berichte liegen unter `src/storage/app/php-coverage/`.

Lokal läuft `./planer dev performance:check` standardmäßig zwei Minuten. Die
Dauer und Parallelität lassen sich über `PERFORMANCE_DURATION` und
`PERFORMANCE_VUS` ändern. Über `PERFORMANCE_RESULTS_DIR` kann ein leeres
Verzeichnis für die Berichte angegeben werden; ohne diese Angabe werden
Ergebnisse und Testressourcen nach dem Lauf entfernt.

Knip erkennt ungenutzte Dateien, Exports und Abhängigkeiten. In `src/knip.json`
sind nur bewusste Ausnahmen hinterlegt: `@vue/compiler-sfc`, `autoprefixer`,
`elkw-colors` und `standard-version` werden außerhalb von JavaScript-Imports
verwendet, Legacy-Bibliotheken wie `admin-lte`, `popper.js` oder `moment`
werden als globale Skripte geladen, und `composer`/`php` sind externe
Befehle. Generierte Bundles unter `public/js/*.js` werden nicht analysiert.

## Aktueller Stand (Bestandsaufnahme)

| Kennzahl | Stand |
| --- | ---: |
| PHPStan-Level | 10 (inkl. `tests/`) |
| PHPStan-Erweiterungen | Larastan, strict-rules, deprecation-rules, phpunit, Shipmonk-Rules, Dead-Code-Detector |
| PHPStan-Baseline-Einträge | 0 |
| PHPDoc-Baseline-Einträge | 0 |
| Psalm-Taint-Befunde | 0 (inkl. Laravel-Quellen und -Senken) |
| Composer-Advisories | 0 |
| npm-Schwachstellen | 0 |
| PHP-Line-Coverage | 35,05 % (9.981/28.474; schrittweise angehobener Ratchet) |
| Formatierungsverstöße | 0 |
| TypeScript-Typfehler | 0 (strict + zusätzliche Optionen) |
| Geteilte Inertia-Props | Zentral typisiert (`inertia.d.ts`) |
| ESLint-Fehler | 0 |
| ESLint-Warnungen | 0 |
| Knip-Befunde | 0 |
| PHP-Dead-Code-Befunde | 0 (nur framework-dynamische Ausnahmen) |
| SSRF-Schutz | Validierte Remote-Datei-Fetcher |
| Barrierefreiheits-Altlasten (dokumentiert) | 0 |
| JavaScript-Zeilenabdeckung | 26,56 % (Ratchet) |
| `PropType<any>` | 0 |
| PHP-Tests | 1957 bestanden, 8 übersprungen, 1 deprecated |
| JavaScript-Tests | 594 bestanden |

Diese Werte sind bei jeder Änderung neu zu verifizieren. Eine Verschlechterung
ist vor dem Merge nach `main` zu beheben.

## Zusätzliche PHPStan-Regeln

`strictArrayFilter` verlangt bei `array_filter()` ein ausdrückliches
Prädikat. Damit bleiben Textwerte wie `'0'` erhalten, wenn nur leere
Texte entfernt werden sollen. Filter für IDs können ihren gültigen
Wertebereich ausdrücklich festlegen. Die pauschale Aktivierung und die
abweichenden PHPStan-Standardwerte des Pakets sind in `src/phpstan.neon`
deaktiviert beziehungsweise auf die bisherigen Werte gesetzt.

| Geprüfter Kandidat | Befunde | Entscheidung |
| --- | ---: | --- |
| `strictArrayFilter` | 10 | Aktiviert. Die Namensverarbeitung und die Kalenderanzeige behalten den Text `'0'`. |
| `strictFunctionCalls` | 35 | **Aktiviert.** Explizite dritte Parameter bei `in_array`/`array_search` und strenges `base64_decode`; gemischte ID-Typen wurden normiert. |
| `switchConditionsMatchingType` | 1 | Aktiviert. Die mehrdeutige `switch`-Prüfung des booleschen Feldes `include_vacations` wurde durch die bereits vorhandene Wahrheitsprüfung ersetzt und mit `CalendarConnectionVacationSyncFeatureTest` abgesichert. |
| `numericOperandsInArithmeticOperators` | 7 | **Aktiviert.** Fehlende Werte erhalten explizite Defaults (`?? 0`), sodass das Verhalten bei Nullwerten dokumentiert ist. |
| `booleansInConditions` | 962 | **Aktiviert.** Alle impliziten Wahrheitsprüfungen wurden durch explizite, zum Typ passende Vergleiche ersetzt; `mixed`-Werte behalten über `(bool)`-Casts ihre exakte PHP-Semantik. |
| `phpstan-deprecation-rules` | 295 | **Aktiviert.** Alle Befunde an der Ursache behoben: 241 `Request::get()` → `input()`, `utf8_decode()`/`utf8_encode()` → `mb_convert_encoding`, `strftime()` → Carbon/`date()`, veraltete Laravel-Middleware-Basisklassen und `ValidationRule` ersetzt. 26 Meldungen betreffen die als Ganzes deprecierte PhpSpreadsheet-2.x–4.x-Linie; Release 5 ist von 12 Security-Advisories betroffen und blockiert das Audit-Gate. Dafür existiert ausschließlich eine eng auf `app/Reports/*` und genau diesen Upstream-Hinweis begrenzte, dokumentierte Ausnahme in `phpstan.neon`. |
| `phpstan-phpunit` | 1278 | **Aktiviert.** Die Testsuite ist jetzt Teil der PHPStan-Analyse (Level 10) und meldet 0 Befunde. |

Die PHPStan-Baseline ist leer. `@phpstan-ignore`, `@psalm-suppress` und
`ignoreErrors` sind in `app`, `routes` und `database` nicht vorhanden; es gibt
also keine unbegründeten Ausnahmen abzubauen.

## Typisierung zwischen Backend und Frontend

Die Anwendung bleibt bewusst bei JavaScript in den Vue-Komponenten; die
Typprüfung erfolgt über `vue-tsc` mit `allowJs`/`checkJs` und JSDoc. Eine
flächige Migration auf `<script lang="ts">` ist nicht vorgesehen, weil die
bestehenden Komponenten vollständig über JSDoc-Verträge geprüft werden und eine
Migration ohne fachlichen Gewinn das Review erschweren würde. Die dokumentierten
API-Verträge werden aus den OpenAPI-Attributen über `public/openapi.json` in
`resources/js/types/openapi.generated.d.ts` generiert und mit
`./planer dev api:types:check` gegen die Spezifikation geprüft. Handgepflegte
Vertragsdateien exportieren die generierten Typen; die API-Clients validieren
Antworten und nutzen die gemeinsamen Fehler- und Datumskonventionen. Der
Vertrag für die geteilten Inertia-Props liegt zentral in
`resources/js/types/inertia.d.ts` und wird durch einen PHP-Test gegen
`HandleInertiaRequests::share()` abgesichert. Ziggy v1 kann keine Typen
generieren; `route()` bleibt vorerst allgemein typisiert.

## Regeln für Entwicklung und KI-Agenten

- Qualitätsanforderungen dürfen nicht eigenmächtig abgesenkt werden.
- Baselines dürfen nicht erweitert werden, um neue Fehler zu unterdrücken.
- Analysefehler sind an ihrer Ursache zu beheben.
- Ignore-Anweisungen bedürfen einer nachvollziehbaren technischen Begründung.
- Unzutreffende PHPDoc-Annotationen, unnötige Casts und vergleichbare
  Konstruktionen zur Umgehung der Typprüfung sind unzulässig.
- Tests dürfen nicht abgeschwächt oder entfernt werden, um fehlerhafte
  Implementierungen zu legitimieren.
- Fehlerbehebungen werden nach Möglichkeit durch Regressionstests abgesichert.
- Definierte Architekturgrenzen sind einzuhalten.
- Berechtigungsprüfungen und Eingabevalidierungen dürfen nicht zur Behebung
  funktionaler Probleme umgangen werden.
- Neue Abhängigkeiten müssen einen nachvollziehbaren Mehrwert bieten.
- Änderungen an verbindlichen Qualitätsstandards bedürfen einer ausdrücklichen
  Freigabe.

## Merge-Regeln

Commits und Merges nach `main` sind nur erlaubt, wenn Formatierung,
Qualitätsprüfung und Tests grün sind. Auf Feature-Branches darf der Prüfumfang
während der Arbeit reduziert sein; vor dem Merge nach `main` müssen alle
Gates vollständig grün sein. Abschließende, Issue- und Branch-schließende
Merges nach `main` werden nach Möglichkeit als Squash-Commit ausgeführt.

## Weiterentwicklung

Issue #168 ist das übergeordnete Tracking-Issue für weitere Maßnahmen wie
zusätzliche PHPStan-Regeln, Architekturtests, Mutation Testing,
Sicherheitsprüfungen, Dokumentenvalidierung und Performance-Tests. Diese Maßnahmen werden in eigenständigen Issues umgesetzt
und hier nach Fertigstellung ergänzt.
