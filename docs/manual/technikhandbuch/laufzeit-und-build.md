[//]: # (TOC: 5. Laufzeit, Build und Hintergrundprozesse)

# Laufzeit, Build und Hintergrundprozesse

## PHP-Laufzeit

Pfarrplaner setzt derzeit PHP `^8.4` voraus. Die Anwendung läuft klassisch als Laravel-Webanwendung und kann zusätzlich mit Octane-/RoadRunner-Bausteinen erweitert werden.

## Frontend-Build

Das Frontend wird mit Vite gebaut. Relevante Schritte:

- `npm install`
- `npm run build`
- lokal optional `npm run dev`

Die Produktions-Caddy-Konfiguration versieht gebaute Vite-Dateien unter
`/build/` mit `Cache-Control: public, max-age=31536000, immutable`. Auch die
unveränderlichen Bibelantworten unter `/bible/text/` werden ein Jahr lang
öffentlich und unveränderlich gecacht. Dynamische Laravel-Antworten erhalten
dagegen keine pauschale öffentliche Cache-Regel.

Entwicklungs- und Produktions-Caddy setzen zusätzlich
`X-Frame-Options: SAMEORIGIN` und `X-Content-Type-Options: nosniff`. Die
vollständige Ressourcen-CSP sendet die Anwendung selbst; sie ist standardmäßig
erzwungen und bricht weder den Vite-Entwicklungsserver noch die Vue-Bundles.
`script-src` enthält bewusst kein `unsafe-eval`: Deshalb aliast `vite.config.js`
`vuedraggable` auf die mitgelieferte ESM-Quelle statt auf deren UMD-Bundle,
dessen Webpack-Global-Shim `Function('return this')()` aufrufen würde. Details
zum Quelleninventar stehen im
[Sicherheitsaudit](sicherheitsaudit.md#content-security-policy).

## Dokumentations-Build

Für die Handbook-Site gibt es eine eigene Pipeline:

- `./planer dev manual build` erzeugt die generierten Seiten und Lizenzseiten.
- `./planer dev manual dusk` führt die Browser-Screenshot-Tests aus.
- `./planer dev manual site` baut die statische Website und die drei PDFs.
- `./planer dev manual all` verbindet Screenshot-, Generierungs- und Site-Build.
- `./planer dev manual deploy --dry-run` prüft die Veröffentlichung ohne Übertragung.
- `./planer dev manual deploy` veröffentlicht die fertige Site per Rsync.
- `./planer dev manual source-publish` veröffentlicht die Quellen in das konfigurierte Quell-Repository.

Dieselben Aktionen können als eigenständige Entwicklungsbefehle mit Doppelpunkt
aufgerufen werden, zum Beispiel `./planer dev manual:build` oder
`./planer dev manual:deploy --dry-run`. Die verschachtelte Schreibweise
`./planer dev manual build` bleibt weiterhin gültig.

Der Site- und PDF-Build läuft im Dev-Compose-Workflow im dedizierten
`manual`-Container. Dadurch sind Zensical, mkdocs-exporter und der für den
PDF-Druck benötigte Chromium-Headless-Browser unabhängig von der
Python-Installation des Hostsystems. `./planer dev manual site` verwendet
diesen Container automatisch.

Die Website wird mit `zensical build` aus einer kompatiblen `mkdocs.yml`
gebaut. Die Theme-Variante `classic` bewahrt das bisherige Erscheinungsbild von
Material for MkDocs, einschließlich der zusätzlichen CSS- und JavaScript-
Anpassungen. Für jedes Handbuch erzeugt Zensical anschließend eine separate
Site; `mkdocs-exporter build` druckt daraus ein PDF-Book mit Deckblatt und
Inhaltsverzeichnis. MkDocs bleibt nur als transitive Abhängigkeit des Exporters
installiert und wird nicht mehr direkt aufgerufen.

Die zugrunde liegenden Laravel-, Node- und JavaScript-Befehle können weiterhin
direkt verwendet werden. Der Dev-Einstieg `./planer dev manual` setzt jedoch
den gemeinsamen Manual-Pfad `docs/manual` korrekt und führt PHP-Schritte im
Anwendungscontainer aus.

Der Handbook-Build erzeugt jetzt:

- `benutzerhandbuch/`
- `administratorhandbuch/`
- `technikhandbuch/`
- eine gemeinsame Landing-Page unter `https://handbuch.pfarrplaner.de/`

Beim automatischen Release startet der Push des Git-Tags den GitHub-Actions-
Workflow. Dieser führt den vollständigen Manual-Build einschließlich
Dusk-Screenshot-Tests aus, baut die statische Website und die PDFs und
veröffentlicht anschließend die Website. Der lokale Releasepfad führt diese
Docker- und Manual-Schritte nicht aus.

## Screenshot-Workflow

Benutzerhandbuch-Screenshots werden über Dusk-Tests unter `tests/Browser/Manual/` erzeugt. Der kombinierte Build mit temporärem Laravel-Server läuft über `scripts/build-manual-with-server.js`.

## Barrierefreiheitsprüfung

`./planer dev a11y:check` prüft Blade- und Vue-Templates statisch auf `<img>`
ohne `alt` und `<html>` ohne `lang`. `src/quality/a11y-baseline.txt` ist leer;
neue Verstöße brechen den Lauf ab. Die Prüfung benötigt weder ChromeDriver
noch einen Testserver und ist Teil von `./planer dev quality`.

Kontrastverhältnisse, Fokusreihenfolge, Screenreader-Semantik und das nach
der Inertia-Hydration erzeugte DOM prüft die Playwright-Suite mit
`@axe-core/playwright` in `./planer dev test:e2e`. Die Suite läuft gegen eine
isolierte Testinstanz und ist Teil der CI. Für Prüfungen, die nur manuell
sinnvoll sind, steht die
[Barrierefreiheits-Prüfliste](barrierefreiheit-pruefliste.md) zur Verfügung.

## Browser-Tests (Dusk)

Für lokale Browser-Tests steht `npm run test:dusk` zur Verfügung. Der Aufruf startet `php artisan dusk:run --compact` mit der kompakten Collision-Ausgabe im Stil von `php artisan test --compact`. Während längerer stiller Phasen gibt der Runner zusätzlich regelmäßige Statusmeldungen aus, damit ein langsamer Browser-Test nicht wie ein Hänger aussieht.

Aus dem Root-Repository werden die Manual-Screenshot-Tests bevorzugt über
`./planer dev manual dusk` beziehungsweise als Teil von `./planer dev manual all`
gestartet. Die direkten npm- und Artisan-Befehle gelten für einen Lauf im
`src/`-Checkout beziehungsweise innerhalb des App-Containers.

Zusätzlich gibt es gezielte Varianten für die lokale Fehlersuche:

- `npm run test:dusk:compact` verwendet ebenfalls die kompakte Collision-Ausgabe und erlaubt zusätzliche Optionen wie `--stop-on-failure`.
- `npm run test:dusk:debug` zeigt die jeweils laufenden PHPUnit-Browser-Tests direkt im Terminal an.
- `npm run test:dusk:testdox` verwendet die PHPUnit-TestDox-Ausgabe.

Der Dusk-Command baut das Frontend standardmäßig genau einmal selbst, setzt die SQLite-Testdatenbank zurück und startet bei Bedarf einen lokalen Laravel-Testserver. Ein vorhandenes `public/hot` entfernt er vor dem Browserlauf, damit Vite die gebauten Assets verwendet, und stellt es nach Beendigung des Laufs mit dem ursprünglichen Inhalt wieder her, sofern Vite die Datei nicht bereits neu angelegt hat. Für schnellere Wiederholungsläufe stehen unter anderem diese Optionen zur Verfügung:

Wenn keine `.env.dusk` vorhanden ist, erzeugt der Runner dafür eine temporäre,
isolierte Dusk-Umgebung mit einer dateibasierten Session und der fest
vorgegebenen SQLite-Datei `database/database.dusk.sqlite`. Eine vorhandene
`.env.dusk` wird vor dem Lauf geprüft; bei MariaDB, PostgreSQL, SQLite `:memory:`
oder einem anderen Datenbankpfad bricht der Runner ab, damit niemals die
offizielle Entwicklungsdatenbank verwendet wird. Der lokale Testserver läuft
mit mehreren PHP-CLI-Workern und
ohne ungeleitete Ausgabepipes; dadurch bleiben Login-Sessions und lange
Screenshot-Läufe auch bei vielen Manual-Testklassen stabil. Jede Manual-
Testmethode erhält außerdem eine neue Browser-Sitzung.

- `php artisan dusk:run --without-build` verwendet den vorhandenen Vite-Build erneut.
- `php artisan dusk:run --stop-on-failure` bricht nach dem ersten fehlschlagenden Browser-Test ab.
- `php artisan dusk:run --without-server` verwendet einen bereits laufenden lokalen Server mit passender `APP_URL`.

Entwickler-Hilfsrouten werden in Pfarrplaner bewusst restriktiv behandelt:

- `APP_DEBUG` fällt ohne explizite Umgebungsvariable auf `false` zurück.
- Laravel Boost ist standardmäßig deaktiviert und muss über `BOOST_ENABLED=true` bewusst eingeschaltet werden.
- Ignition-Housekeeping und runnable solutions bleiben standardmäßig deaktiviert und werden nur bei expliziter Freigabe über Umgebungsvariablen aktiviert.
- Telescope bleibt standardmäßig deaktiviert und wird nur über `TELESCOPE_ENABLED=true` bewusst freigeschaltet.
- Dusk-Hilfsrouten verlangen gleichzeitig `APP_ENV=dusk` und `DUSK_ENABLED=true`. Der isolierte `dusk:run`-Testlauf setzt beide Werte standardmäßig. Normale Entwicklungs-, Test- und Produktionsumgebungen erhalten für `/_dusk` und `/_dusk/*` HTTP 404; eigene Dusk-Konfigurationen und Server für `--without-server` müssen ebenfalls die dedizierte Umgebung verwenden.

## Fehlerbehandlung der Startseite und des Mitwirkenden-Reiters

Die Startseite lädt ihre Reiter und die Schnellauswahl parallel und getrennt
von der aktiven Ansicht. Der Gottesdiensteditor lädt Personen, Teams und
Dienste unabhängig voneinander. Jeder dieser API-Aufrufe besitzt ein
Zeitlimit von 15 Sekunden und einen eigenen Fehlerzustand mit erneutem
Ladeversuch. Verspätete oder fehlende Antworten werden über
Anfrageversionen verworfen, sodass sie keine neueren Inhalte oder bereits
ausgewählte Mitwirkende überschreiben. Die Regressionstests liegen in
`tests/js/Pages/HomeScreen.test.js`, `tests/js/Pages/ServiceEditor.test.js`,
`tests/Feature/PeopleSelectApiFeatureTest.php` und
`tests/Browser/Stage2/ServiceEditorFeatureTest.php`.

## Scheduler und Queue

Technisch gehören diese Prozesse fest zur Laufzeit:

- `schedule:run`
- Queue-Worker
- Neustart der Worker nach Code- oder Konfigurationswechsel

Der Scheduler führt `youtube:update` alle zehn Minuten und `youtube:unpublish`
stündlich aus. Beide Befehle gliedern ihre Ausgabe nach Gemeinden und Diensten
und fassen die Ergebnisse am Ende zusammen; `youtube:update` bestätigt
ausdrücklich, ob der nächste Gottesdienst auf dem aktiven Streamschlüssel liegt
und ob Auto-Start/Stop wie konfiguriert gesetzt ist. Für eine manuelle,
nicht verändernde Diagnose steht `youtube:check` mit optionaler Orts-ID zur
Verfügung. Der Befehl prüft Zugangsdaten, Token-Abruf, API-Verbindung, die
Anzahl der unvollständigen, auf den aktiven Streamschlüssel gebundenen
Streams sowie Streamschlüssel und Auto-Start/Stop des nächsten Gottesdienstes
und liefert bei fehlgeschlagenen Prüfungen einen Fehler-Exit-Code. Die
Streamzählung entspricht der aktiven Streamerfassung des
Streaming-Troubleshooters: Abgeschlossene Broadcasts bleiben unberücksichtigt,
mehrere gleichzeitig aktive oder kein aktiver Stream gelten als Fehler.

## Browser-Laufzeit

Da Pfarrplaner Puppeteer und Browsershot nutzt, gehören Chromium und Node.js
zur Laufzeit des App-Containers. Das Docker-Image installiert Chromium
unter `/usr/bin/chromium`; PDF-Ausgaben verwenden diesen Pfad standardmäßig.
Puppeteer bleibt als Produktionsabhängigkeit installiert; npm und die
Entwicklungsabhängigkeiten werden nach dem Frontend-Build entfernt. Browsershot
verwendet den lokalen Pfad `node_modules` direkt und benötigt npm zur Laufzeit
nicht. Für eine
abweichende Chromium-Installation kann der Pfad über
`BROWSERSHOT_CHROME_PATH` in der Umgebung gesetzt werden. Fehlt eine dieser
Laufzeitabhängigkeiten, schlagen PDF-, Screenshot- oder Exportfunktionen fehl.
