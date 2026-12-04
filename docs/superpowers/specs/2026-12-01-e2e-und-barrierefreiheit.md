# Design: E2E-Suite und Barrierefreiheitsprüfung

## Ziel und Geltungsbereich

Issue #168, Abschnitt 10 beziehungsweise Phase 5, fordert eine echte
Browser-Abdeckung für die Lücken 35, 39, 42, 43, 44, 46 und 65. Diese Arbeit
ergänzt die vorhandene Dusk-Suite, ersetzt sie aber nicht und senkt keine
bestehenden Qualitätsgates. Die Suite läuft ausschließlich gegen eine isolierte
Testinstanz mit eigener Datenbank und eigenem Soketi-Dienst; Entwicklungs- und
Produktionsdaten werden niemals überschrieben.

## Gewählter Ansatz

- `@playwright/test` als Browser-Runner mit einer einzigen, zentralen
  TypeScript-Konfiguration `src/playwright.config.ts`.
- Der Chromium aus dem Docker-Image wird über `executablePath` angesprochen.
  Der Pfad ist über `PLAYWRIGHT_CHROMIUM_PATH` beziehungsweise
  `BROWSERSHOT_CHROME_PATH` konfigurierbar; standardmäßig wird
  `/usr/bin/chromium` verwendet. Beim npm-Install werden keine Browser-Artefakte
  geladen (`PLAYWRIGHT_SKIP_BROWSER_DOWNLOAD=1` in der zentralen Bilddefinition).
- Die Basis-URL kommt aus `PLAYWRIGHT_BASE_URL` mit `APP_URL` als Fallback. Es
  gibt keine feste Portnummer im Testcode. `PLAYWRIGHT_E2E=1` muss gesetzt sein,
  und bekannte Produktivhostnames werden abgelehnt.
- Zwei Projekte: `chromium` für Desktop-Abläufe und `mobile-chromium` mit
  `devices['Pixel 5']` für die ausschließlich dort laufenden `*.mobile.spec.js`.
- HTML-Reporter als Artefakt unter `src/build/playwright-report/`; Traces und
  Screenshots unter `src/build/playwright-results/`. Beide Pfade sind bereits
  über `.gitignore` ausgeschlossen.
- `@axe-core/playwright` führt auf repräsentativen Seiten eine echte
  WCAG-Analyse aus. Freigaben sind ausschließlich einzeln mit Regel und Selektor
  dokumentiert; `src/quality/a11y-baseline.txt` wird nicht als Ignore-Liste
  verwendet.

## Tests und Abdeckung

| Box | Datei | Inhalt |
| --- | --- | --- |
| 35 | `src/playwright.config.ts`, `src/package.json` | Runner, Browserpfad, Basis-URL, Isolationsprüfung, Desktop- und Mobilprojekt, HTML-Artefakt. |
| 39 | `src/tests/e2e/seating.spec.js` | Anmeldung im Browser, automatische Platzierung und anschließende Zuweisung eines festen Sitzplatzes im Editor; API nur für die Ergebnisprüfung. |
| 42 | `src/tests/e2e/realtime.spec.js` | Zwei getrennte Browser-Kontexte, Soketi-Vorabprüfung im Stil von `test:soketi`, Änderung in Sitzung A und Broadcast-Nachweis in Sitzung B. |
| 43 | `src/tests/e2e/mobile.spec.js` | Anmeldeseite, Opfereingabe und Startseite bei Pixel-5-Viewport inklusive Prüfung auf horizontales Scrollen. |
| 44 | `src/tests/e2e/a11y.spec.js` | `axe`-Analyse der Anmeldeseite, Informationsseite, Opfereingabe und angemeldeten Startseite; neue Verstöße brechen den Lauf ab. |
| 46 | `docs/manual/technikhandbuch/barrierefreiheit-pruefliste.md` | Manuelle Prüfliste für Tastatur, Kontrast, Screenreader, Zoom und Fokus. |
| 65 | diese Datei | Verdrahtung lokal und in CI. |

Zusätzlich enthält `src/tests/e2e/smoke.spec.js` einen seedfreien Test der
Anmeldeseite und der Weiterleitung auf geschützten Seiten, und
`src/tests/e2e/offerings.spec.js` prüft die externe Opfereingabe vollständig im
Browser. Ein Dokumenten-Download-Test wurde nicht ergänzt, weil dafür ein
Anhang-Fixture und ein signierter Download-Code nötig wären; die bestehende
`api`/Feature-Abdeckung bleibt dafür maßgeblich.

## Umgebungsvariablen

| Variable | Verwendung |
| --- | --- |
| `PLAYWRIGHT_E2E=1` | Pflichtkennzeichen für die freigegebene Testumgebung. |
| `PLAYWRIGHT_BASE_URL` | Basis-URL der isolierten Instanz, ohne festen Port im Code. |
| `PLAYWRIGHT_CHROMIUM_PATH`, `BROWSERSHOT_CHROME_PATH` | Optionaler Pfad zur Browser-Binärdatei. |
| `PLAYWRIGHT_WEB_SERVER_COMMAND` | Optionaler lokaler Startbefehl; ohne Wert wird ein bereits laufender Server erwartet. |
| `PLAYWRIGHT_WORKERS`, `PLAYWRIGHT_VIDEO` | Optionales Parallelitäts- und Video-Verhalten. |
| `PLAYWRIGHT_E2E_USER_ID` | Kennung des ausdrücklich für Browser-Tests angelegten Benutzers mit Schreibrecht auf der Fixture-Gemeinde. |
| `PLAYWRIGHT_E2E_SERVICE_SLUG`, `PLAYWRIGHT_E2E_SERVICE_ID` | Fixture-Gottesdienst für Anmeldung und Echtzeitaktualisierung. |
| `PLAYWRIGHT_E2E_OFFERINGS_URL` | Frisch signierte URL der öffentlichen Opfereingabe. |
| `PLAYWRIGHT_E2E_FIXED_SEAT` | Optionaler gültiger Sitzplatz für die Admin-Platzierung. |
| `PLAYWRIGHT_SOKETI_HOST`, `PLAYWRIGHT_SOKETI_PORT`, `PUSHER_APP_ID`, `PUSHER_APP_KEY`, `PUSHER_APP_SECRET` | Soketi-Zugang für die Vorabprüfung. Das zentrale Skript übernimmt Host und Port aus `SOKETI_TEST_HOST` und `SOKETI_TEST_PORT` des vorhandenen `test:soketi`; die Pusher-Namen bleiben identisch. |

Die Anmeldung innerhalb der Tests nutzt die bewusst geschützten Dusk-Hilfsrouten
`/_dusk/login/{userId}`. Die isolierte Instanz muss dafür `APP_ENV=dusk` und
`DUSK_ENABLED=true` setzen; eine 404 wird als Verdrahtungsfehler gemeldet. Die
Fixture-Daten werden von der zentralen Skriptseite in der separaten Testdatenbank
angelegt, nicht von den Tests selbst.

## Verdrahtung lokal – Vorschlag für `planer`

Die folgenden Zeilen sind Vorschläge und wurden in diesem Auftrag nicht
angewendet. Sie gehören in den Entwicklungsbefehl, nicht in den Produktionspfad.

1. Hilfetext im `usage`-Block, direkt nach der Zeile
   `  ./planer dev a11y:check`:

```text
  ./planer dev test:e2e [Playwright-Optionen]
```

2. Fallunterscheidung in `run_dev()`, direkt nach
   `    test:mariadb) "$ROOT/scripts/mariadb-test.sh" "$@" ;;`:

```bash
    test:e2e) "$ROOT/scripts/e2e-test.sh" "$@" ;;
```

3. Liste der erlaubten Entwicklungsbefehle (Zeile mit
   `test|test:mariadb|coverage:php|...`) um `test:e2e` ergänzen:

```bash
  test|test:mariadb|test:e2e|coverage:php|composer|npm|pint|format|format:check|analyse|taint:check|architecture:check|migration:test|backup:restore:test|performance:check|documents:check|octane:check|typecheck|security:audit|security:semgrep|security:trivy|security:zap|secrets:check|workflows:check|docs:check|a11y:check|lint|lint:fix|deadcode:check|coverage:check|mutation:check|quality|complexity:check|fresh)
```

4. Neues Skript `scripts/e2e-test.sh` (zentral anzulegen) nach dem Muster von
   `scripts/mariadb-test.sh`: eigenes Compose-Projekt mit frischer Datenbank und
   Soketi ohne Host-Ports, `APP_ENV=dusk`, `DUSK_ENABLED=true`, gesetzte
   Fixture-Variablen, anschließend `compose run --rm app npm run test:e2e -- "$@"`,
   `trap`-basiertes Entfernen nur dieses Projekts und seiner Volumes. Ein
   vorhandener HTML-Bericht wird vor dem Lauf nicht gelöscht, sondern vom
   Reporter überschrieben.

## Verdrahtung in CI – Vorschlag für `.github/workflows/quality.yml`

Die Zeilen sind Vorschläge und wurden in diesem Auftrag nicht angewendet.
Nach dem Schritt „Repräsentative Featuretests gegen isolierte MariaDB
ausführen“ (`./planer dev test:mariadb`):

```yaml
      - name: E2E-Browsersuite gegen isolierte Instanz ausführen
        run: ./planer dev test:e2e
```

Zusätzlich ein eigener Artefakt-Schritt, damit der HTML-Bericht auch bei
fehlgeschlagenen Pull-Requests verfügbar bleibt:

```yaml
      - name: Playwright-Bericht archivieren
        if: always()
        uses: actions/upload-artifact@ea165f8d65b6e75b540449e92b4886f43607fa02 # v4
        with:
          name: playwright-report-${{ github.run_id }}-${{ github.run_attempt }}
          path: src/build/playwright-report/
          if-no-files-found: warn
          retention-days: 30
```

Das `if: always()` ist bewusst gewählt: Gerade ein roter Lauf braucht den
Bericht. Der Schritt „Umgebung beenden“ entfernt anschließend das Compose-Projekt
und seine Volumes.

## Weitere zentrale Schritte

- `src/package-lock.json` wird ausschließlich zentral per `npm install`
  aktualisiert; eine manuelle Bearbeitung ist unzulässig.
- In der Bilddefinition `PLAYWRIGHT_SKIP_BROWSER_DOWNLOAD=1` neben dem bereits
  vorhandenen `PUPPETEER_SKIP_DOWNLOAD=1` setzen. Empfohlen wird der Lauf im
  App-Container, der Chromium und Node bereits enthält; alternativ muss der
  Node-`target` den Browser installieren.
- `src/knip.json` um `playwright.config.ts` und `tests/e2e/**/*.js` in `entry`
  und `project` ergänzen, sonst erscheinen die neuen devDependencies als
  ungenutzt.
- `src/tsconfig.json` kann `playwright.config.ts` in `include` aufnehmen; die
  restlichen E2E-Dateien bleiben JavaScript mit JSDoc und werden wie die
  vorhandenen `tests/js`-Dateien nicht in die Vue-Typprüfung einbezogen.
- `QUALITY.md` und das technische Handbuch erhalten Einträge für die E2E-Suite
  und den axe-Lauf. Die vorhandenen Gate-Werte bleiben unverändert.
- `docs/manual/technikhandbuch/index.md` und
  `docs/manual/technikhandbuch/laufzeit-und-build.md` verlinken die neue
  Prüfliste und ersetzen die Aussage, eine Browser-basierte Barrierefreiheits-
  prüfung sei „derzeit nicht Teil der automatisierten Gates“.
- `src/scripts/check-jsdoc.mjs` und `src/scripts/run-changed-tool.mjs` prüfen
  derzeit keine `.ts`-Dateien beziehungsweise keine Dateien unter `tests/e2e`.
  Soll die JSDoc- und Formatierungspflicht auch für die E2E-Suite gelten, sind
  die Pfadfilter zentral zu erweitern.

## Verifikation und offene Punkte

- Die Suite ist ohne laufende App, ohne installierte npm-Pakete und ohne die
  beschriebenen Fixtures nicht ausführbar. Dieser Auftrag konnte daher nur
  statische Prüfungen (`node --check`, `git diff --check`) durchführen.
- Die signierte Opfer-URL ist zeitlich begrenzt und muss pro Lauf neu erzeugt
  werden; ein fest codierter Wert darf nicht in die Konfiguration eingecheckt
  werden.
- Die `axe`-Freigabeliste ist leer. Sollte eine dokumentierte Altlast auf einer
  geprüften Seite sichtbar sein, ist sie einzeln mit Regel und Selektor zu
  begründen und im technischen Handbuch nachzutragen – nicht über die statische
  Baseline zu unterdrücken.
- Die Echtzeitprüfung setzt voraus, dass der Fixture-Benutzer den privaten Kanal
  `services.city.{cityId}` abonnieren darf und der Datenbank-Commit den
  Broadcast auslöst. Beides ist über die vorhandene Autorisierung und den
  `ServiceRealtimeObserver` gegeben, muss aber im isolierten Stack verifiziert
  werden.
- Ein Test für den Dokumenten-Download bleibt offen, weil dafür ein
  Anhang-Fixture und ein signierter Download-Code nötig wären.
