# Pfarrplaner — Repository Guide

Dieses Repository enthält die Docker-, Betriebs- und Migrationsschicht für
Pfarrplaner. Die Laravel-Anwendung liegt als Git-Subtree unter `src/`. Die
fachlichen und PHP-spezifischen Regeln von `src/AGENTS.md` gelten auch hier;
diese Datei ergänzt sie um die Regeln für das Root-Repository.
Verbindliche Qualitätsstandards und die aktuellen Gate-Werte stehen in
[`QUALITY.md`](QUALITY.md); diese Datei verweist darauf.

## Commit Messages

Commit-Nachrichten verwenden Conventional Commits. Die Beschreibung ist immer
auf Deutsch:

```text
<type>(<scope>): Kurze Beschreibung auf Deutsch.
```

Die Beschreibung ist ein großgeschriebener deutscher Satz. Der Punkt richtet
sich nach dem verwendeten Typ:

- `fix`: Beschreibung mit abschließendem Punkt
- `feat`: Beschreibung ohne abschließenden Punkt
- `chore`: Beschreibung ohne abschließenden Punkt
- `build`: Beschreibung ohne abschließenden Punkt
- `docs`: Beschreibung ohne abschließenden Punkt
- `test`: Beschreibung ohne abschließenden Punkt

Der Scope ist optional; für Releases wird `chore(release)` verwendet. Beispiele:

```text
feat: Docker-Betrieb für MariaDB ergänzen
fix: Fehler beim Wiederherstellen eines Backups beheben.
chore: Compose-Konfiguration aktualisieren
docs: Installationshandbuch ergänzen
chore(release): 2026.15.0
```

## Versionen und Releases

- Bis zur bewussten Freigabe von Pfarrplaner 3 bleibt das CalVer-Schema
  `YYYY.MINOR.PATCH` gültig. Der erste Release der Produktgeneration 3 ist
  ausdrücklich `3.0.0` (`v3.0.0`); danach gilt Semantic Versioning.
- Ein Kalenderjahrwechsel (Zeitgrenze `Europe/Berlin`) löst allein keine
  Versionserhöhung oder neuen Release aus. In der CalVer-Übergangszeit bildet
  ein ausdrücklicher Release bei einem neuen Jahr zuerst die Basis `YYYY.0.0`
  und wendet darauf den automatisch bestimmten Typ an (`YYYY.0.1` bzw.
  `YYYY.1.0`); die Basis wird niemals veröffentlicht.
- Ab 3.0.0 bestimmt ausschließlich das Release-Skript den Release-Typ aus den
  Commits seit dem letzten veröffentlichten Release: Breaking Changes
  (`!` oder `BREAKING CHANGE:`/`BREAKING-CHANGE:`) ergeben Major, `feat:`
  Minor, `fix:` und `perf:` Patch; reine `docs`, `test`, `style`, `ci`,
  `chore`, `build` und `refactor` erzeugen keinen Release. Manuelle
  `major`/`minor`/`patch`-Overrides sind entfernt. Der einmalige Übergang von
  CalVer auf `3.0.0` erfolgt ausdrücklich dokumentiert mit
  `PFARRPLANER_RELEASE_SEMVER_TRANSITION=1 ./planer release`.
- `./planer release --dry-run` zeigt Typ, Version, Commit-Bereich und
  Release Notes ohne Dateisystem-, Git- oder Netzwerk-Schreiboperationen an.
- Die Anwendungsversion wird in `src/package.json`, den Root-Versionen in
  `src/package-lock.json` und `src/CHANGELOG.md` gemeinsam aktualisiert;
  historische Vergleichslinks bleiben korrekt. Unveränderliche
  Build-Metadaten (Version, Commit, Releasedatum, Versionsschema) werden in das
  Produktionsimage übernommen; die Laufzeitumgebung wird getrennt angezeigt.
- Release-Commits heißen `chore(release): VERSION`. Release-PR-, Publish- und
  Direct-Verfahren, Qualitätsgates, Docker-Tags und Deployment-Pipeline bleiben
  unverändert; historische Tags werden nicht umgeschrieben oder umbenannt.
- Releases werden aus einem geeigneten Arbeitsbranch in `main` übernommen.
- Nach einem Release wird `main` veröffentlicht; anschließend wird die Arbeit
  im Arbeitsbranch fortgesetzt.
- Ein Release darf erst nach relevanten Tests, Build-Prüfungen und einem Review
  der Migrations- und Betriebsdokumentation veröffentlicht werden.

## Git-Subtree

`src/` ist der Quellcode-Subtree des ursprünglichen Pfarrplaner-Repositories.
Änderungen am Anwendungscode müssen daher fachlich und technisch mit den
Regeln in `src/AGENTS.md` übereinstimmen. Beim Aktualisieren des Subtrees sind
keine Dateien aus `src/` stillschweigend zu überschreiben; lokale Änderungen
werden vorher geprüft und erhalten.

Root-Betriebsänderungen gehören in das Root-Repository. Änderungen an der
Laravel-Anwendung gehören unter `src/`. Eine Änderung, die beides betrifft,
wird in der Dokumentation und in den Commit-Nachrichten nachvollziehbar
beschrieben.

## Sicherheit und Daten

- Niemals `.env`, `.env.*`, Backups, Datenbank-Dumps, Objektbestände,
  `vendor/`, `node_modules/` oder Laufzeitdaten committen.
- Niemals `.env` oder eine Produktionsdatenbank mit Testdaten überschreiben.
- Vor Import, Restore, Pull und Migration müssen Zielumgebung und Datenbankname
  explizit geprüft werden; bei Unsicherheit ist der Vorgang abzubrechen.
- Legacy-Schlüssel wie `APP_KEY` und `DATABASE_KEY` dürfen nur über die
  dokumentierte Migrationslogik übernommen und niemals in Logs ausgegeben
  werden.
- Produktive Änderungen benötigen ein verifiziertes Backup und einen
  dokumentierten Rollback-Pfad.

## Docker und Betrieb

- `./planer` ist der zentrale Einstiegspunkt für Entwicklung, Datenpflege,
  Backups, Migrationen und Produktionsupdates.
- Portwerte kommen aus `.env`; keine festen lokalen Ports in Skripten oder
  Compose-Dateien einführen, wenn sie konfigurierbar sein müssen.
- MariaDB, Redis, MinIO, Soketi und Worker-Dienste müssen ihre gesundheits- bzw.
  betriebsrelevanten Abhängigkeiten berücksichtigen.
- MinIO ist der verbindliche Objektspeicher; neue Dateipfade dürfen nicht
  ungeprüft direkt auf `storage/app` festgelegt werden.
- Lokale Tests verwenden ausschließlich die vom `./planer dev test`-Befehl
  vorgegebene Isolation oder eine ausdrücklich konfigurierte Testdatenbank.
- Für repräsentative Tests mit der Produktionsdatenbanktechnologie dient
  `./planer dev test:mariadb`; der Befehl erzeugt ein eigenes Compose-Projekt
  mit einer separaten Testdatenbank und entfernt dessen Volume anschließend.
- PHPUnit darf niemals direkt mit der Standardkonfiguration des App-Containers
  ausgeführt werden: `RefreshDatabase` kann sonst die Dev-Datenbank
  zurücksetzen oder verändern. Direkte fokussierte Läufe benötigen mindestens
  `APP_ENV=testing`, eine separate Datenbankverbindung und einen separaten
  Datenbanknamen; SQLite `:memory:` ist für unabhängige Tests bevorzugt.
- Vor jedem Testlauf ist die tatsächlich wirksame Datenbankverbindung und der
  Datenbankname zu prüfen. Bei einer Verbindung zur Dev- oder
  Produktionsdatenbank wird der Testlauf abgebrochen.

## Dokumentation

Jede Änderung an Installation, Updates, Migration, Backups, Storage,
Mail-Relay, Ports, Worker-Prozessen oder anderen Betreiber-Schnittstellen wird
im [Installations-, Migrations- und Betriebshandbuch](docs/admin/installation-und-migration.md)
nachgeführt.

Die drei Pfarrplaner-Handbücher bleiben inhaltlich konsistent:

- Benutzerhandbuch: ausschließlich nutzerbezogene Abläufe
- Administratorenhandbuch: Installation, Betrieb, Backups, Updates,
  Sicherheit und Fehlerbehebung
- Technisches Handbuch: Architektur, APIs, Integrationen und Erweiterungen

Deutsche Prosa verwendet korrekte Umlaute und `ß`; ASCII bleibt technischen
Bezeichnern, Dateinamen, URLs und CLI-Optionen vorbehalten.

## Arbeitsweise

- Vor Änderungen die betroffenen Dateien und den aktuellen Git-Status prüfen.
- Neue Funktionalität zuerst mit einem fokussierten Testfall beschreiben und
  anschließend implementieren.
- Vor einem Commit mindestens `git diff --check` sowie die für die Änderung
  relevanten Tests oder Builds ausführen.
- Vor Aussagen über Fertigstellung, funktionierende Tests oder einen
  erfolgreichen Push die entsprechende Prüfung frisch ausführen.
- Committen oder pushen nur auf ausdrücklichen Auftrag. Ein solcher Auftrag
  liegt für den aktuellen Repository-Aufbau ausdrücklich vor.
- Commits und Merges nach `main` sind nur erlaubt, wenn Formatierung,
  Qualitätsprüfung und Tests grün sind. Vor jedem Merge nach `main` müssen
  `./planer dev format:check`, `./planer dev quality` und `./planer dev test
  --no-browser --no-js` frisch und erfolgreich ausgeführt worden sein.
- Auf Feature-Branches darf der Prüfumfang während der Arbeit reduziert sein;
  vor dem Merge nach `main` müssen jedoch dieselben Prüfungen vollständig
  grün sein. Abschließende, Issue- und Branch-schließende Merges nach `main`
  werden nach Möglichkeit als Squash-Commit ausgeführt.

### Qualitätsprüfung

- Neue oder geänderte PHP-Deklarationen erhalten aussagekräftige PHPDoc-Blöcke;
  neue oder geänderte JavaScript-/Vue-Deklarationen erhalten JSDoc.
- Qualitätswerkzeuge laufen ausschließlich über Docker: `./planer dev format`,
  `./planer dev format:check`, `./planer dev analyse`, `./planer dev taint:check`,
  `./planer dev lint`, `./planer dev docs:check`, `./planer dev secrets:check`,
  `./planer dev workflows:check` und `./planer dev quality`.
- Prettier ist für JavaScript, Vue, Skripte, CSS, SCSS, Sass, JSON und YAML
  verbindlich;
  `blade-formatter` ist für `src/resources/views/**/*.blade.php` verbindlich.
  Beide Formatter werden ausschließlich über `./planer dev format` bzw.
  `./planer dev format:check` ausgeführt.
- Vendor-Templates unter `src/resources/views/vendor` und generierte Dateien
  bleiben von der Blade-Formatierung ausgeschlossen. Nicht-idempotente
  Sonderstellen werden direkt im Template mit der dokumentierten
  `blade-formatter-disable`-Direktive begrenzt.
- `./planer dev quality` ist schreibgeschützt. Automatische Korrekturen werden
  nur mit den ausdrücklich dafür vorgesehenen Formatierungsbefehlen ausgeführt.
- Baselines dokumentieren nur bestehende Altlasten. Neue Verstöße dürfen nicht
  durch Ignore-Regeln oder pauschale Unterdrückungen verborgen werden.
- GitHub-Actions-Referenzen werden auf vollständige Commit-SHAs gepinnt und
  mit dem zugehörigen Versions-Tag kommentiert.
- Weiche Komplexitätshinweise (50 Zeilen je Funktion, 400 je Klasse bzw.
  Komponente, höchstens 5 Parameter, Verschachtelung 3, Zyklomatik 10,
  NPath 200, höchstens 20 öffentliche Methoden und 15 Klassenimports je
  Klasse sowie duplizierte Sequenzen ab 8 Token) sind Review-Hinweise und
  keine automatische fachliche Zerlegungspflicht.

## Issues und Arbeitsgrundlage

- Jede neue Aufgabe arbeitet auf einem vorhandenen GitHub-Issue auf. Wenn
  keines angegeben ist, wird vor der Umsetzung ein passendes Issue angelegt.
- Der abgestimmte Design- bzw. Umsetzungsplan wird als Kommentar im
  zugehörigen Issue dokumentiert.
- Der abschließende Commit verweist auf das Issue und markiert es mit
  `fixed`/`close` als erledigt.
- Gefixte Issues werden nach erfolgreicher Verifikation ohne abweichende
  Anweisung immer geschlossen.

## Fehlerüberwachung

Produktionsfehler werden über GlitchTip überwacht.

- GlitchTip-Issues werden in GitHub niemals nur mit `#nn` referenziert, weil
  GitHub solche Verweise als GitHub-Issue interpretiert. Verwende stattdessen
  immer einen vollständigen, beschrifteten GlitchTip-Link mit dem passenden
  Titel, zum Beispiel `[GlitchTip: Undefined array key isoDate](https://glitchtip.pfarr.tools/organizations/pfarrtools/issues/30/)`.

- Verwende den `glitchtip`-MCP-Server, um Produktionsfehler zu untersuchen.
- Ordne Fehler diesem Repository über das passende GlitchTip-Projekt zu.
- Das Projekt `pfarrplaner-dev` erfasst die lokale Entwicklungsumgebung; das
  Projekt `pfarrplaner` erfasst ausschließlich die Produktionsserver.
- Wenn du an einem Issue aus GlitchTip arbeitest, füge dem GlitchTip-Issue
  immer einen Kommentar mit einem Link zum erstellten GitHub-Issue hinzu und
  im GitHub-Issue umgekehrt einen Link zum GlitchTip-Issue.
- Prüfe Stacktraces und Ereignisdetails, bevor du Fehlerbehebungen vorschlägst.
- Markiere Issues niemals ohne ausdrückliche Genehmigung als gelöst.
- Übernehme niemals personenbezogene Daten oder Zugangsdaten aus Fehlerereignissen
  in Commits oder GitHub-Issues.
