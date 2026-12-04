# Octane-Integrationstests und State-Audit (Issue #168, Phase 5)

- Datum: 2026-12-01
- Status: Umsetzung auf `tasks/code-quality`; zentrale Verifikation steht aus
- Größenordnung: Abschluss der Boxen 06, 07, 09, 10, 11, 13, 14 und 63 aus
  Issue #168 Abschnitt 6

## Ziel und Abgrenzung

Die bisherige Absicherung des Long-Running-Servers bestand aus simulierten
PHPUnit-Tests (`OctaneConfigurationUnitTest`, `OctaneStateIsolationFeatureTest`)
und dem k6-Lasttest `scripts/performance-test.sh`. Der Lasttest prüft nur den
öffentlichen Health-Endpunkt und protokolliert den Speicherverbrauch; er sendet
keine Requests mit unterschiedlichen Benutzerkontexten, bewertet keinen
Wachstumstrend und löst keinen Worker-Neustart aus.

Diese Umsetzung schließt die Lücken mit zwei Ebenen:

1. **PHPUnit-Ebene** — deterministische Gegenstücke für Statics, Singleton-Reset,
   Benutzer- und Mandantengrenze sowie aufeinanderfolgende Requests.
2. **Integrationsebene** — echte HTTP-Requests gegen einen laufenden
   Swoole-/Octane-Worker in einem eigenen Compose-Projekt mit isolierter
   MariaDB und ohne Host-Ports.

Nicht Bestandteil dieser Änderung sind Anwendungscode, `config/octane.php`,
Produktions-Compose-Dateien, `.env`-Dateien und bestehende Qualitätsgates.
Notwendige Verdrahtungszeilen werden am Ende vorgeschlagen, aber nicht
angewendet.

## Bestandsaufnahme und Audit-Ergebnis (BOX 06)

Der systematische Audit durchsucht den Tokenstrom aller PHP-Dateien unter
`src/app` nach Zur Laufzeit ausgeführten Zuweisungen an statische Properties.
Damit werden nicht nur Deklarationen, sondern tatsächliche Zustandsänderungen
erfasst. `src/tests/Unit/Configuration/OctaneStaticStateAuditTest.php` vergleicht
die gefundenen Schreibzugriffe mit einem dokumentierten Katalog; eine neue
Zuweisung lässt den Test fehlschlagen und erzwingt damit eine fachliche
Bewertung. Der Test prüft zusätzlich per Reflection, dass die betroffenen Werte
weder `Authenticatable`- noch `Request`-Objekte enthalten, und dass
`LiturgyService` keine Instanz-Eigenschaften besitzt.

| Statischer Zustand | Bewertung |
| --- | --- |
| `LiturgyService::$instance` | Stateless Singleton ohne Instanz-Eigenschaften; kein Request- und Benutzerbezug. |
| `LiturgyService::$calendars` | Cache öffentlicher Liturgiedaten, Schlüssel ausschließlich das liturgische Jahr. |
| `LiturgyService::$lectionaryYears` | Cache öffentlicher Lesejahre, Schlüssel ausschließlich das liturgische Jahr. |
| `QueryLogService::$logFile` | Gecachter Pfad im Storage-Verzeichnis, kein Benutzer- oder Mandantenbezug. |
| `EncryptedAttribute::$encrypter` | Geteilter Encrypter aus `APP_KEY`, unabhängig vom Request. |
| `ReferenceParser::$instance` | Singleton des Vendor-Parsers ohne anwenderseitige Instanz-Eigenschaften. |

Residualrisiko: Octanes Standard-Reset-Listener setzen diese anwendungseigenen
Statics nicht zurück. Da sie ausschließlich öffentliche, nach Jahr keyed Daten
beziehungsweise unveränderliche Hilfsobjekte halten, ist kein Fremdzustand
zwischen Benutzer:innen möglich. Der Katalog ist als Review-Gate ausgestaltet:
Jede künftige Ergänzung muss geprüft und begründet werden.

## PHPUnit-Gegenstücke

### BOX 07 — anwenderspezifische Singletons

`OctaneStateIsolationFeatureTest` prüft nun, dass die konfigurierten Listener
`FlushSessionState`, `FlushAuthenticationState` und `FlushQueuedCookies`
tatsächlich in der Octane-Konfiguration stehen. Ein Verhaltenstest setzt in
einem simulierten Worker-Zyklus Benutzer, Session-Marker und Cookie und
verifiziert nach dem nächsten `RequestReceived`-Zyklus, dass alle drei Werte
verworfen und der Request-Binding ausgetauscht wurde. Ein Reflection-Test
stellt sicher, dass die in `AppServiceProvider` registrierten
Anwendungs-Singletons keine Benutzer- oder Request-Objekte halten.

### BOX 09 und 11 — Benutzer- und Mandantengrenze

`OctaneUserIsolationFeatureTest` legt zwei Benutzer mit je einer eigenen
Gemeinde an und ruft die echte Route `/api/kirchengemeinden` im selben
Applikationsobjekt auf. Geprüft wird:

- Benutzer A sieht nur Gemeinde A, Benutzer B danach nur Gemeinde B.
- Nach dem Octane-Reset ist kein authentifizierter Benutzer mehr gesetzt.
- Sechs abwechselnde Requests behalten die Mandantengrenze, ohne dass ein
  fremder Gemeindedatensatz zurückbleibt.
- Eine Anfrage ohne Token nach zuvor authentifizierten Requests wird mit 401
  abgewiesen.

## Echter Integrationstest (BOX 10, 11 und 63)

`scripts/octane-integration-test.sh` startet auf Basis der Muster aus
`scripts/performance-test.sh` und `docker/performance/test/compose.yaml` ein
eigenständiges Compose-Projekt unter `docker/octane-integration/test/`.

Sicherheitseigenschaften:

- Eindeutiger Projektname aus Zufallswert und `BASHPID` plus `COMPOSE_DISABLE_ENV_FILE=1`.
- Keine Host-Ports; alle Dienste kommunizieren im internen Compose-Netz.
- Eigene Datenbank `pfarrplaner_octane_test` mit eigenem Benutzer und eigenem
  Volume; der Seed-Schritt prüft den Datenbanknamen und bricht bei Abweichung ab.
- Keine `.env`-Datei wird gelesen, geschrieben oder überschrieben; alle
  relevanten Werte stehen explizit in der Compose-Datei beziehungsweise im
  generierten, nur für den laufenden Benutzer lesbaren `compose.env`.
- Der `trap` beendet Hintergrundprozesse, entfernt nur dieses Compose-Projekt,
  sein Volume und das eigene temporäre Verzeichnis. Ein optionales
  Ergebnisverzeichnis muss leer sein und wird nicht gelöscht.
- Der Worker läuft mit `--workers=1`; der Test sendet Requests abwechselnd mit
  zwei Sanctum-Tokens und prüft nach jedem Schritt, dass nur die eigene Gemeinde
  sichtbar ist. Nach dem Neustart-Burst wird die Isolationsprüfung erneut
  ausgeführt.

Der Port ist über `OCTANE_APP_PORT` konfigurierbar und wird nicht nach außen
veröffentlicht. Weitere Schrauben: `OCTANE_WORKERS`, `OCTANE_MAX_REQUESTS`,
`OCTANE_ISOLATION_ROUNDS`, `OCTANE_MEMORY_REQUESTS`, `OCTANE_RESTART_REQUESTS`,
`OCTANE_MEMORY_GROWTH_LIMIT_MB`, `OCTANE_MIN_MEMORY_SAMPLES`,
`OCTANE_SAMPLE_INTERVAL`, `OCTANE_CITY_A_NAME`, `OCTANE_CITY_B_NAME` und
`OCTANE_RESULTS_DIR`.

## Memory-Leak-Bewertung (BOX 13)

Der Lasttest `memory.js` sendet wiederholte authentifizierte Requests; parallel
dazu protokolliert der Host alle `OCTANE_SAMPLE_INTERVAL` Sekunden den
Worker-Speicher per `docker stats`. `evaluate-memory.py` bewertet die Messreihe:

- Die ersten 20 % der Stichproben gelten als Aufwärmphase und werden verworfen.
- Für die restlichen Proben werden Median des ersten und des letzten Drittels
  sowie die Steigung einer linearen Regression berechnet.
- Als **Leak** gilt ein anhaltender Anstieg: Der späte Median liegt über dem
  frühen Median, die Steigung ist positiv und das Wachstum überschreitet
  `OCTANE_MEMORY_GROWTH_LIMIT_MB` (Standard 24 MiB).
- Kurzfristige Spitzen und Sägezahn-Muster durch Garbage Collection gelten
  ausdrücklich nicht als Leak; deshalb werden Medianfenster statt Maxima
  verglichen.

Ein Leak bricht den Lauf mit einer deutschen Fehlermeldung ab, die frühen und
späten Median, Growth, Trend und Schwellenwert nennt. Das JSON-Artefakt
`worker-memory-summary.json` enthält alle Messwerte auch bei einem Fehlschlag.

## Worker-Neustart-Verhalten (BOX 14)

Der Container wird nicht neu gestartet (`RestartCount` muss 0 sein). Stattdessen
wird über `--max-requests` ein interner Worker-Recycle ausgelöst: Vor und nach
einem Burst aus `OCTANE_MAX_REQUESTS + 20` Health-Requests wird die PID-Menge
aller Prozesse mit `octane:start` im Container erfasst. Der Test besteht nur,
wenn neue PIDs erscheinen und alte PIDs verschwinden. Danach prüft die erneute
Isolationsprüfung Health, Datenbank und Mandantengrenze. Damit wird nicht bloß
ein Docker-Restart-Zähler, sondern das tatsächliche Worker-Verhalten geprüft.

## Vorgeschlagene Verdrahtung (nicht angewendet)

Die folgenden Zeilen müssen zentral in die bestehende Infrastruktur
eingetragen werden:

- `planer` Hilfetext nach `./planer dev octane:check`:
  `./planer dev octane:integration:check`
- `planer` `case`-Block:
  `octane:integration:check) "$ROOT/scripts/octane-integration-test.sh" ;;`
- `planer` Liste gültiger Befehle: `octane:integration:check` ergänzen.
- `QUALITY.md` Tabelle der Qualitätsgates: Zeile
  `Octane-Integration | ./planer dev octane:integration:check | 0 Fehler; keine Mandantenvermischung, kein Memory-Leak, Worker-Neustart nachweisbar`.
- `QUALITY.md` Abschnitt zu `octane:check`: ergänzen, dass `octane:check`
  weiterhin simuliert und `octane:integration:check` den echten Swoole-Worker
  startet.
- CI-Workflow `Qualität`: eigenen Schritt nach dem bestehenden Octane-Check,
  der `./planer dev octane:integration:check` ausführt und das
  `OCTANE_RESULTS_DIR` als Artefakt speichert.
- `scripts/tests/octane_runtime_test.sh`: statische Prüfung ergänzen, die das
  Vorhandensein von `scripts/octane-integration-test.sh` und
  `docker/octane-integration/test/compose.yaml` absichert.

## Verifikation

Im Rahmen dieser Umsetzung wurden ausschließlich erlaubte, lokale Prüfungen
ausgeführt: `php -l` für alle PHP-Dateien, `bash -n` für das Shell-Skript und
`git diff --check`. Die PHPUnit-Suite, `./planer dev quality` und der neue
Integrationstest laufen zentral und wurden hier nicht ausgeführt.

## Bekannte Grenzen

- Der Token-Test authentifiziert über Sanctum-Bearer-Tokens; Session-Cookie-
  basierte Requests werden nur in den PHPUnit-Gegenstücken geprüft.
- Die Worker-PID-Erkennung setzt voraus, dass Swoole Worker als Prozesse und
  nicht als Threads startet. Bei einem Wechsel des Octane-Treibers muss der
  Nachweis angepasst werden.
- Der Speicher-Schwellenwert ist ein Diagnosewert, kein Hartcode-Limit der
  Anwendung. Er muss bei absichtlichem Wachstum (zum Beispiel größeren Caches)
  bewusst und dokumentiert angepasst werden.
