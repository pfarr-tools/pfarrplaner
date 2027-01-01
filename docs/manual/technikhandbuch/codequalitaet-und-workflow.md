[//]: # (TOC: 0. Codequalität und Entwicklungsworkflow)

# Codequalität und Entwicklungsworkflow

Issue #27 führt verbindliche, Docker-native Prüfungen für neuen und geänderten
Code ein. Die Qualitätsbefehle verwenden dieselbe PHP-, Node- und
Abhängigkeitsumgebung wie die Entwicklung; lokale Installationen sind nicht
erforderlich. Die verbindlichen Standards und aktuellen Zielwerte stehen in
[`QUALITY.md`](../../../QUALITY.md).

## Befehle

Im Repository-Stamm stehen folgende Befehle zur Verfügung:

- `./planer dev format` formatiert PHP mit Pint, JavaScript/Vue/Skripte sowie
  CSS, SCSS und Sass mit Prettier und Blade-Templates mit `blade-formatter`.
- `./planer dev format:check` prüft alle genannten Formate, ohne Dateien zu
  ändern. Im Quality-Lauf werden dabei nur geänderte Quellen geprüft.
- `./planer dev analyse` führt PHPStan/Larastan auf Level 10 aus und
  verlangt mit `strictArrayFilter` ausdrückliche Filterkriterien für
  `array_filter()`. Zusätzlich erzwingt `switchConditionsMatchingType`, dass
  `switch`-Bedingungen und `case`-Werte denselben Typ haben. Die Regelauswahl
  steht in [`QUALITY.md`](../../../QUALITY.md).
- Eloquent Strict Mode ist in `local` und `testing` aktiv. Fehlendes Eager
  Loading, nicht geladene Attribute und still verworfene Mass-Assignment-Felder
  werden dadurch als Fehler erkannt; die Produktionsumgebung bleibt davon
  unberührt.
- `./planer dev architecture:check` führt die Modulgrenz-Tests in der
  isolierten Testumgebung aus; veraltete dokumentierte Ausnahmen schlagen fehl.
- `./planer dev taint:check` führt Psalm mit Taint-Analyse aus; die Prüfung
  muss ohne Befunde bleiben.
- `./planer dev typecheck` prüft alle Vue-Komponenten mit vue-tsc. Aktiv sind
  `strict` sowie `noUncheckedIndexedAccess`, `exactOptionalPropertyTypes`,
  `noImplicitOverride`, `noPropertyAccessFromIndexSignature` und
  `noFallthroughCasesInSwitch`.
- `./planer dev api:types` erzeugt die TypeScript-Verträge aus
  `public/openapi.json`; `./planer dev api:types:check` prüft im Quality-Lauf,
  dass die generierten Typen aktuell sind.
- Die von Laravel geteilten Inertia-Props sind zentral in
  `resources/js/types/inertia.d.ts` beschrieben; ein PHP-Test prüft die
  Schlüsselmenge gegen `HandleInertiaRequests::share()`.
- Die API-Fehlerverträge liegen in `resources/js/types/apiErrors.d.ts` und
  `resources/js/helpers/apiError.js`; Datumsfelder folgen den dokumentierten
  UTC-/Europe-Berlin-Konventionen der API-Verträge.
- `./planer dev deadcode:check` findet mit Knip ungenutzte Dateien, Exports
  und Abhängigkeiten; der aktuelle Stand ist 0 Befunde.
- `./planer dev coverage:check` misst die JavaScript-Abdeckung und prüft die
  in `vitest.config.mjs` dokumentierten Mindestwerte als Ratchet.
- `./planer dev coverage:php` misst die PHP-Line-Coverage der Unit-, Feature-
  und Architekturtests mit PCOV. Der Befehl nutzt PHPUnit direkt in Docker mit
  SQLite `:memory:` und erzeugt Text-, Clover- und HTML-Berichte unter
  `storage/app/php-coverage/`. Ein Ratchet vergleicht den Messwert mit dem
  schrittweise angehobenen Mindestwert von 32,86 % (9.051/27.546 Zeilen) und schlägt bei einer
  Regression fehl. Die Kennzahl wird wöchentlich ermittelt, ist derzeit kein
  blockierendes Pull-Request-Gate und bleibt unter den langfristigen Zielen
  von 80 % globaler sowie 95 % kritischer Zeilenabdeckung.
- `./planer dev mutation:check` misst mit Stryker den Mutationsscore
  fachkritischer Module. Wegen der Laufzeit ist dies ein eigenständiges,
  vor dem Merge auszuführendes Gate. PCOV ist nur im Entwicklungsimage
  installiert; Infection ist daher noch nicht eingebunden.
- `./planer dev security:audit` prüft Composer- und npm-Advisories und bricht
  bei Befunden ab; der aktuelle Stand ist 0 Advisories.
- `./planer dev security:semgrep` scannt PHP, JavaScript/TypeScript und
  GitHub-Actions-Workflows mit den Regelsätzen `p/php`, `p/javascript` und
  `p/github-actions`. Semgrep `1.187.0` ist per Image-Digest
  gepinnt; der Container läuft ohne Zusatzrechte, mit schreibgeschütztem
  Repository und in einem isolierten Docker-Netz, das nur den Abruf der
  Regelpakete ermöglicht. Metrikübertragung ist abgeschaltet. Der
  Laravel-Entwicklungsrouter `src/server.php` ist ausgeschlossen, weil eine
  Semgrep-Regel dort den lokalen Dateipfad-Check des eingebauten PHP-
  Entwicklungsservers als unsicheren Dateizugriff einstuft. Neue Findings blockieren den Qualitätslauf; die
  Regelsätze werden bei jedem Lauf aus der Semgrep Registry bezogen.
- `./planer dev security:trivy` prüft Dockerfiles und das lokale App-Image auf
  kritische Fehlkonfigurationen und behebbare kritische CVEs. Zusätzlich baut
  der Befehl das Produktionsziel frisch und blockiert behebbare HIGH- und
  CRITICAL-CVEs darin. Trivy `0.76.2` ist per Image-Digest
  gepinnt; das App-Image wird als temporäres Archiv bereitgestellt, ohne den
  Docker-Socket in den Scanner-Container einzuhängen. Compose-Dateien werden
  separat mit `docker compose config -q` validiert, weil Trivy Compose nicht
  direkt als Konfigurationstyp scannt. Die Vulnerability-Datenbank wird
  zwischengespeichert und bei Bedarf über ein isoliertes Docker-Netz
  aktualisiert. Der Windows-only-Fund `CVE-2026-137199` in der Projektversion
  von `cross-spawn` wurde per Lockfile-Update auf `7.1.2` behoben. Die
  entsprechende Meldung aus dem gebündelten npm-Buildwerkzeug ist wegen des
  Linux-unbetroffenen Windows-Ausnutzungspfads eng in `.trivyignore`
  ausgenommen. Der Image-Scan berücksichtigt mit `--ignore-unfixed` nur CVEs
  mit verfügbarem Fix; weitere HIGH-Befunde und Runtime-Images sind in #221
  nachverfolgt. Die Produktionsimage-Momentaufnahme vom 1. Dezember 2026 mit
  getrennten Befundzahlen je Compose-Image steht in
  [`docs/security/production-container-scan-2026-12-01.md`](../../security/production-container-scan-2026-12-01.md).
- `./planer dev security:zap` führt den passiven ZAP-Baseline-Scan gegen eine
  eigene Octane-Test-App hinter einem Caddy-Proxy mit Produktionsrouting und
  eine frische MariaDB in einem separaten, intern isolierten Compose-Projekt aus.
  ZAP 2.17.1 ist per Image-Digest gepinnt. Die Berichte bleiben unter
  `build/security/zap/<Compose-Projekt>/`; App, Datenbank und deren Volume
  werden nach dem Scan entfernt. Es gibt keine Host-Ports
  und keine Verbindung zur Dev- oder Produktionsdatenbank. Der Scan ist
  evaluativ, deckt nur öffentlich erreichbare Seiten ab und sendet keine
  aktiven Angriffspayloads; er ist daher noch kein CI-Gate.
- `./planer dev documents:check` prüft DOCX-/XLSX-Strukturen und rendert einen
  PDF-Bericht mit Chromium, den `qpdf --check` validiert. `qpdf` ist nur im
  Docker-Entwicklungsimage enthalten; die Anwendung verwendet das
  Composer-Paket Browsershot mit der npm-Laufzeitabhängigkeit Puppeteer.
- Dependabot prüft Composer- und npm-Abhängigkeiten im App-Subtree sowie
  GitHub-Actions wöchentlich. Minor- und Patch-Updates werden gebündelt;
  Updates werden nicht automatisch zusammengeführt und durchlaufen weiterhin
  die regulären CI-Prüfungen.
- `./planer dev secrets:check` scannt die Git-Historie mit Gitleaks. Der
  gepinnte Container hat nur lesenden Zugriff auf das Repository, keinen
  Netzwerkzugriff und gibt Treffer ausschließlich redigiert aus. Der Scan
  läuft als Teil von `./planer dev quality` und im Qualitätsworkflow der CI.
  `.gitleaksignore` enthält ausschließlich exakt per Fingerprint begrenzte,
  einzeln begründete Ausnahmen aus der Historie (vier dauerhafte Fehlalarme
  beziehungsweise historische Funde sowie 24 T3-Checkpoint-Commits mit
  synthetischen Testmarkern); neue oder andere Funde bleiben blockierend. Drei davon sind geprüfte Fehlalarme (Fließtext
  in einem Fortschrittsprotokoll, IDE-Vervollständigungsmetadaten und der
  feste JWKS-Cache-Schlüssel der DGM-Anmeldung). Die vierte betrifft einen
  historischen Slack-Webhook aus einem Legacy-Commit; der Wert ist im
  aktuellen Baum nicht mehr enthalten, eine noch aktive URL muss jedoch im
  Slack-Workspace widerrufen werden.
- `./planer dev workflows:check` prüft alle GitHub-Actions-Workflows mit
  actionlint und zizmor. Beide Werkzeuge laufen in versions- und digest-
  gepinnten Docker-Containern mit schreibgeschütztem Repository-Mount, ohne
  Netzwerkzugriff und ohne Zusatzrechte. zizmor prüft offline im regulären
  CI-Profil; alle Action-Referenzen sind auf vollständige Commit-SHAs gepinnt.
  Die strengere Auditor-Persona meldet zusätzlich Secret-Zugriffe außerhalb
  von GitHub-Environments, die in #197 nachverfolgt werden.
- Sicherheitstests unter `tests/Feature/Security*` prüfen signierte Links,
  Dokumenten-Downloads und administrative Endpunkte auf unberechtigte Zugriffe.
- `./planer dev lint` führt ESLint mit Vue-Regeln aus. Formatierungsregeln
  sind zugunsten von Prettier abgeschaltet, damit sich beide Werkzeuge nicht
  widersprechen; ESLint prüft semantische und fachliche Regeln und bricht auch
  bei Warnungen ab. Rich-Text-Inhalte werden nicht mehr mit `v-html`, sondern
  über die bereinigende `RichText`-Komponente (DOMPurify) dargestellt.
- `./planer dev lint:fix` korrigiert automatisch behebbare ESLint-Befunde;
  es ist der ausdrücklich dafür vorgesehene Korrekturbefehl und kein Teil
  von `quality`. Generierte und vendored JavaScript-Dateien sind von der
  Prüfung ausgenommen.
- `./planer dev docs:check` prüft PHPDoc für den Bestand und JSDoc für
  geänderte JavaScript-/Vue-Dateien.
- `./planer dev complexity:check` gibt nicht blockierende Lesbarkeitshinweise.
  Gemessen werden Zeilen je Funktion und Klasse, Parameter, Verschachtelungstiefe,
  zyklomatische und NPath-Komplexität sowie öffentliche Methoden und
  Klassenimports je Klasse; die Richtwerte stehen in `AGENTS.md`.
- `./planer dev duplication:check` meldet dateiübergreifend duplizierte
  Tokensequenzen ab acht normalisierten Token als nicht-blockierende Hinweise;
  er läuft als Teil von `./planer dev complexity:check` innerhalb von
  `./planer dev quality`.
- `./planer dev quality` führt alle Prüfungen, isolierte PHPUnit-/Vitest-Tests
  und den Vite-Produktionsbuild schreibgeschützt aus.

## Psalm-Taint-Analyse

Psalm prüft mit `taintAnalysis` und `errorLevel="1"` die Verzeichnisse `app`,
`routes` und `database` auf unsichere Datenflüsse. Taint-Befunde (etwa
`TaintedSSRF`) sind immer blockierend; eine Baseline oder Ignore-Kommentare
sind nicht vorgesehen. Über `quality/taint-stubs.php` gelten außerdem
Laravel-spezifische Quellen (`Request::input`, `query`, `post`) und Senken
(`Storage::put`, `File::put`, `DB::raw`) als bekannt. Zwei damit gefundene
SSRF-Stellen beim Laden von Bildern und Anhängen wurden durch den validierenden
`SafeRemoteFileFetcher` behoben (nur http/https, öffentliche IPs, keine
Redirects, Größenlimit). Nutzereingaben müssen vor der Verwendung in
Netzwerkaufrufen, Dateisystempfaden oder shell-Kommandos validiert oder
kodiert werden. Der aktuelle Stand ist 0 Fehler.

## PHPStan-Baseline als Ratchet

Verbindlicher Prüfmaßstab ist Level 10. Die beim Umstieg verbleibenden Altlasten
stehen in `src/phpstan-baseline.neon`. Die Baseline ist kein Freibrief: PHPStan
meldet zusätzliche oder weggefallene Vorkommen eines baselined Musters als
`ignore.count` beziehungsweise `ignore.unmatched`. Neue Befunde müssen daher im
Code behoben werden; veraltete Muster werden entfernt, aber nie neue
hinzugefügt.

Der aktuelle Stand lässt sich an der Anzahl der Baseline-Muster und ihrer
Zähler ablesen. Für eine frische Messung ohne Baseline wird die Datei lokal
vorübergehend geleert, `./planer dev analyse -- --level=8 --error-format=json
--no-progress` ausgeführt und die Baseline danach wiederhergestellt. Eine solche
Messung verändert den Prüfstand nicht dauerhaft.

## Dokumentationspflicht

Neue oder geänderte PHP-Klassen, Interfaces, Traits, Enums, Funktionen und
Methoden benötigen aussagekräftige PHPDoc-Blöcke. Bei JavaScript und Vue gilt
das für Funktionen, Methoden, Composables, Event-Handler und vergleichbare
Deklarationen. Der Block beschreibt den Zweck und bei Bedarf Parameter,
Rückgabe, Nebenwirkungen und Ausnahmen; native Typen allein ersetzen keine
Beschreibung.

## Statische Typen und Laravel-Verträge

Gemeinsame CRUD-Controller tragen den konkreten Model-Typ als PHPDoc-Template
weiter. Fachliche Controller geben ihn mit `@extends` an. Eloquent-Beziehungen
benennen sowohl das Zielmodell als auch `$this` als Herkunftsmodell. Collections
benötigen Schlüssel- und Elementtypen; ein allgemeiner Model-Typ ersetzt keinen
konkreten Typ in veränderbaren Collections.

Zusatzdaten einer Zwischentabelle gehören zum Ergebnis der jeweiligen Beziehung.
Ein `pivot`-Attribut wird deshalb nicht pauschal für alle Instanzen des Zielmodells
versprochen. Legacy-Accessors, deren Namen mit öffentlichen Methoden kollidieren,
können eine ausdrückliche `@property-read`-Dokumentation benötigen.

Bei verschlüsselten Feldern ist die tatsächliche Datenform maßgeblich:
`EncryptedAttribute` kann neben Klartext auch wiederhergestellte Legacy-Werte
liefern. Sein Rückgabetyp ist deshalb `mixed`, nicht pauschal `array`. Fachliche
Aufrufer müssen die benötigte Datenform gesondert absichern; der allgemeinere
Cast-Typ ersetzt diese Prüfung nicht.

Nach Änderungen an Cast-Typen oder anderen indirekt ausgewerteten Verträgen kann
ein frischer Analyselauf ohne alten Ergebniscache erforderlich sein. Obsolete
Baseline-Einträge werden erst nach der Prüfung entfernt; neue Befunde dürfen
nicht durch eine vergrößerte Baseline verschwinden. Der PHPDoc-Checker erkennt
Dokumentationsblöcke auch vor PHP-Attributen an Klassen und Methoden.

## Formatierungsstandard

Prettier ist verbindlich für JavaScript-, Vue-, Skript-, CSS-, SCSS-, Sass-,
JSON- und YAML-Dateien. Die Dateiauswahl umfasst neben `resources/` auch die
gepflegten Styles unter `public/css` und `public/landing/assets` sowie die
Anwendungskonfiguration und `public/openapi.json`; generierte Builds,
`package-lock.json`, Abhängigkeiten und Dokumentationsmedien bleiben
ausgeschlossen. Die Root-Compose-Dateien werden separat über die Compose-
Konfigurationsprüfung validiert.

Blade-Dateien unter `src/resources/views/**/*.blade.php` werden mit der
gelockten npm-Abhängigkeit `blade-formatter` formatiert. Die projektspezifischen
Regeln stehen in `src/.bladeformatterrc.json`, Vendor-Templates in
`src/resources/views/vendor` in `src/.bladeignore`. Die Formatierung darf
Blade-Direktiven, eingebettetes PHP, Mail- oder Druckausgaben nicht fachlich
verändern. Unterstützt der Formatter eine einzelne Kommentar- oder
Fremdcode-Stelle nicht stabil, wird sie mit einer lokalen
`{{-- blade-formatter-disable-next-line --}}`-Direktive begrenzt und im Review
geprüft.

## Baselines und Ausnahmen

Bestehende PHPDoc- und PHPStan-Verstöße sind in `src/quality/` nachvollziehbar
baselined. Die Baseline ist eine abzubauende technische Altlast, keine
Erlaubnis für neue Verstöße. Qualitätsprüfungen auf Pull Requests prüfen die
geänderten Dateien zusätzlich ohne Baseline-Ausnahme. Fremd- und generierter
Code bleibt über die Konfiguration ausgeschlossen.

Weiche Richtwerte für die Review sind 50 Zeilen je Funktion, 400 Zeilen je
Klasse oder Vue-Komponente, höchstens fünf Parameter, drei
Verschachtelungsebenen und zyklomatische Komplexität 10. Eine längere, gut
verständliche Funktion muss nicht künstlich zerlegt werden.

## Komplexitäts- und Duplikatmetriken

`composer complexity:check` ergänzt die genannten Richtwerte um die
NPath-Komplexität (200), die Anzahl öffentlicher Methoden je Klasse (20) und
die Anzahl Klassenimports je Datei (15). NPath zählt mögliche Ausführungspfade:
Sequenzen multiplizieren, Alternativen addieren, und Schleifen erhalten einen
zusätzlichen Pfad ohne Iteration. Die Zählung ist bei einer Million Pfaden
gesättigt. `composer duplication:check` meldet dateiübergreifende
Tokenwiederholungen ab acht normalisierten Token; Leerzeichen, Kommentare,
Variablennamen, Zeichenketten und Zahlen werden dabei vereinheitlicht. Alle
Meldungen sind nicht-blockierende Review-Hinweise und keine neuen Gates. Die
Evaluationsentscheidungen zu PHPMD, jscpd und Rector stehen in der
[Komplexitätswerkzeuge-Evaluation](../../superpowers/specs/2026-12-01-komplexitaetswerkzeuge-evaluation.md).

## CI und Datenbanksicherheit

Der Pull-Request-Workflow `.github/workflows/quality.yml` startet die Prüfung
in Docker. Die reguläre PHPUnit-Suite verwendet die vom `./planer dev test`
gesetzte SQLite-In-Memory-Datenbank und den isolierten Array-Cache.
`TestCommand::clearEnv()` liest die Schlüsselnamen der Projekt-`.env` und ruft
`Env::getRepository()->clear()` namensbasiert für jeden Namen auf. Laravel
verwendet ein immutables Repository: `clear()` entfernt nur zuvor aus `.env`
geladene Werte und liefert für extern gesetzte Variablen `false`, sodass
deren Werte erhalten bleiben. Die wirksame Isolierung entsteht deshalb durch
die explizite Kindumgebung von `TestCommand` und die `force="true"`-Werte in
`phpunit.xml`: Im regulären `./planer dev test` übergibt `TestCommand` immer
`APP_ENV=testing`, `DB_CONNECTION=sqlite` und `DB_DATABASE=:memory:` als
Kindumgebung. Die übrigen Isolationswerte (unter anderem
`CACHE_STORE=array`) erzwingt `phpunit.xml` mit `force="true"`;
`DB_CONNECTION` und `DB_DATABASE` stehen dort nur als nicht erzwungene
Standardwerte, damit die isolierte MariaDB-Testumgebung ihre Werte
durchsetzen kann. Nur wenn die aktuelle Umgebung exakt der streng geprüften
MariaDB-Testumgebung entspricht (`APP_ENV=testing`, `DB_CONNECTION=mysql`,
Host `mariadb`, Port `3306`, Datenbank `pfarrplaner_mariadb_test`, Benutzer
`pfarrplaner_test`), reicht `TestCommand` diese Datenbankwerte an PHPUnit
durch. So schreibt ein Testlauf keine Berechtigungs- oder Rollendaten in den
gemeinsamen Redis-Cache der Entwicklungsumgebung und kann die
Permission-IDs der lokalen Datenbank nicht mit Testdaten überschreiben.
Zusätzlich führt
`./planer dev test:mariadb` ausgewählte HTTP- und Berechtigungsfälle gegen
eine temporäre MariaDB in einem eigenen Compose-Projekt aus. Der Guard erlaubt
diese Verbindung nur mit `APP_ENV=testing`, Host `mariadb` und dem festen
Testdatenbanknamen `pfarrplaner_mariadb_test`; die Umgebung liest keine
`.env`-Datei und entfernt ihr eigenes Volume nach dem Lauf. Der Lauf startet
zuerst `tests/MariaDb/MariaDbTestEnvironmentTest.php` und bricht ab, wenn der
Treiber nicht `mysql` oder die Datenbank nicht `pfarrplaner_mariadb_test`
ist; ein stilles Ausweichen auf SQLite ist damit ausgeschlossen.
Entwicklungs- und Produktionsdatenbanken sind nicht Teil des Testnetzwerks.
Der kombinierte Befehl verändert keine Dateien. Formatierung ist bewusst ein
separater, manueller Schritt; der Quality-Lauf prüft sie jedoch
schreibgeschützt.

## Merge-Regeln

Commits und Merges nach `main` sind nur erlaubt, wenn Formatierung,
Qualitätsprüfung und Tests grün sind. Vor jedem Merge nach `main` müssen
`./planer dev format:check`, `./planer dev quality` und
`./planer dev test --no-browser --no-js` frisch und erfolgreich ausgeführt
worden sein. Auf Feature-Branches darf der Prüfumfang während der Arbeit
reduziert sein; vor dem Merge nach `main` müssen dieselben Prüfungen
vollständig grün sein. Abschließende, Issue- und Branch-schließende Merges
nach `main` werden nach Möglichkeit als Squash-Commit ausgeführt.

## Empfohlener Ablauf

1. Verwandten Code und die geltenden AGENTS-Regeln lesen.
2. Änderung mit Test und PHPDoc/JSDoc umsetzen.
3. `./planer dev format` gezielt ausführen und den Diff auf semantische
   Änderungen in Templates und Styles prüfen.
4. `./planer dev quality` ausführen.
5. Baselines nur für bereits vorhandene, dokumentierte Verstöße aktualisieren
   und die offene Altlast im Issue nachvollziehbar halten.
6. Vor dem Merge nach `main` die Merge-Regeln prüfen und den abschließenden
   Merge nach Möglichkeit squashen.
