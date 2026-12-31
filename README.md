# Pfarrplaner

Dieses Repository bündelt die Pfarrplaner-Anwendung mit ihrer Docker-basierten
Betriebs- und Migrationsstruktur. Der Laravel-Quellcode liegt unter `src/` und
wurde als Git-Subtree aus dem ursprünglichen Pfarrplaner-Repository importiert.
Das Originalprojekt verweist für diesen Betriebsweg auf dieses Repository.

Pfarrplaner ist eine kollaborative Plattform für evangelische
Kirchengemeinden. Die Anwendung unterstützt dabei, Gottesdienste gemeinsam zu
planen, Absprachen im Team zu organisieren, Urlaub und Abwesenheiten im Blick
zu behalten und Kasualien zu verwalten.

Das Projekt stammt aus dem [Evangelischen Kirchenbezirk
Balingen](https://www.kirchenbezirk-balingen.de) der [Evangelischen
Landeskirche in Württemberg](https://www.elk-wue.de) und wird praxisnah für
den Alltag in Gemeinden weiterentwickelt.

## Was Pfarrplaner bietet

- gemeinsame Planung von Gottesdiensten und anderen Terminen
- Übersichten für Teams, Dienste und Verantwortlichkeiten
- Verwaltung von Urlaub, Abwesenheiten und Vertretungen
- Bearbeitung von Kasualien und weiteren gemeindlichen Arbeitsabläufen
- webbasierte Zusammenarbeit für Pfarramt, Gemeindebüro und weitere Beteiligte

Die Anwendung basiert auf Laravel, Inertia.js und Vue.

## Architektur

Die Entwicklungsumgebung besteht aus:

- Laravel/PHP-FPM und Caddy
- MariaDB 11
- Redis mit Passwortschutz
- MinIO als verpflichtendem S3-kompatiblem Objektspeicher
- Soketi für WebSocket-Broadcasting
- Laravel Horizon und Scheduler
- Vite-Devserver
- Mailpit für lokale E-Mail-Tests

Die Produktionsumgebung verwendet Laravel Octane mit Swoole. Ein send-only
Postfix-Container kann über das optionale Compose-Profil `mail` aktiviert
werden. Die Anwendung stellt Mails über Horizon asynchron zu.

## Voraussetzungen

Benötigt werden Docker Engine mit Docker Compose sowie Git. Für den lokalen
Entwicklungsbetrieb sollten die konfigurierten Ports frei sein; sie können in
`.env` geändert werden.

## Produktionsumgebung starten

```sh
./planer install
./planer up -d --build
./planer status
```

`install` richtet die Produktionsinstanz interaktiv ein. `bootstrap` bleibt als
kompatibler Alias erhalten. Dabei werden
`APP_PROVIDER`, der Administrator, optionale Backup-Ziele, Mailversand und
wahlweise ein Backup- oder Legacy-Import abgefragt. Wenn keine Daten importiert
werden, wird ein initialer Super-Administrator angelegt.

Für Entwicklung wird der Modus ausdrücklich angegeben:

```sh
./planer install --dev
./planer dev up -d --build
./planer dev status
```

Der Produktions-Bootstrap setzt `APP_ENV=production`, deaktiviert den
Debug-Modus und verwendet immer das Compose-Projekt `pfarrplaner`.

Häufige Befehle:

```sh
./planer logs app
./planer shell
./planer artisan migrate
./planer dev composer install
./planer dev npm run build
./planer dev test
./planer down
```

Der sichere Testbefehl verwendet eine isolierte SQLite-Datenbank. Ein direkter
Aufruf von `./planer artisan test` wird wegen der möglichen Datenbankzerstörung
bewusst geschützt. Auch der Dusk-Teil von `./planer dev test` bricht ab, sobald
keine SQLite-Datei unter `src/database/database.dusk.sqlite` verwendet wird;
die offizielle Entwicklungsdatenbank kann damit nicht als Testziel dienen.

## Daten, Backups und Migration

```sh
cp backup-example.yaml backup.yaml
chmod 600 backup.yaml
./planer backup targets
./planer backup init
./planer backup create
./planer backup verify
./planer data push user@server:/opt/pfarrplaner
./planer data pull user@server:/opt/pfarrplaner
```

Beim `data pull` wird der lokale MinIO-Dienst vor dem Objektimport automatisch
neu erzeugt, damit API und Console wieder mit den in `.env` konfigurierten
Host-Ports veröffentlicht sind.

Für eine bestehende Datei-/MySQL-Installation wird die Legacy-Migration genutzt:

```sh
./planer migrate legacy /var/www/pfarrplaner --prod --dry-run
./planer migrate legacy user@server:/var/www/pfarrplaner --dev --dry-run
./planer migrate legacy user@server:/var/www/pfarrplaner --prod --dry-run
./planer migrate legacy user@server:/var/www/pfarrplaner --prod --confirm
```

Ein absoluter lokaler Pfad wird direkt gelesen; nur ein Pfad mit `user@host:`
verwendet SSH. Für den Produktionsimport ist `--prod` erforderlich; für einen
Entwicklungsimport `--dev`.

Dabei werden DB-Zugangsdaten und `APP_KEY`/`DATABASE_KEY` aus der Legacy-`.env`
gelesen. Die lokalen Infrastrukturwerte bleiben erhalten. Dateien werden nach
MinIO übernommen; Debugdaten wie `failed_jobs` und Telescope-Historie werden
nicht importiert. Der Dry-Run ist vor jeder bestätigten Migration erforderlich.

## Produktion

Produktionswerte werden ausschließlich in der produktiven `.env` hinterlegt;
Backup-Ziele und Backup-Geheimnisse stehen ausschließlich in der nicht
versionierten, auf `0600` gesetzten `backup.yaml`.
Die Produktions-Compose-Datei verwendet persistente Volumes, interne
Backend-Netzwerke, Octane/Swoole und MariaDB. Ein Update erfolgt nach einem
verifizierten Backup:

```sh
./planer backup create
./planer update --backup-confirmed
```

Der optionale send-only-Postfix wird mit den Mail- und TLS-Variablen aus `.env`
aktiviert. Details zu DNS, DKIM, Queue, Sicherheit und Rollback stehen in
[`docs/mail.md`](docs/mail.md):

```sh
docker compose -f compose.production.yaml --profile mail up -d postfix
```

## Releases und Updates

Ein Release wird aus dem aktuellen `main` vorbereitet. Bis zur Freigabe von
Pfarrplaner 3 gilt übergangsweise das Schema `YYYY.MINOR.PATCH`; der erste
Release der neuen Produktgeneration ist `3.0.0` (`v3.0.0`), danach gilt
Semantic Versioning. Ein Kalenderjahrwechsel löst allein keine Versionserhöhung
aus. Ab 3.0.0 bestimmt das Release-Skript den Typ ausschließlich aus den
Commits: Breaking Changes ergeben Major, Features Minor, Fixes/Performance
Patch; reine Dokumentations-, Test- oder Wartungscommits erzeugen keinen
Release. Manuelle Typ-Overrides sind entfernt. Der Befehl aktualisiert Version
und Changelog in `src/`, erstellt einen Release-Branch und öffnet einen PR. Er
pusht noch keinen Release-Tag:

```sh
./planer release
./planer release --dry-run
```

Nach erfolgreicher Qualitätsprüfung und Merge des PRs wird der Tag auf dem
geprüften `main` veröffentlicht:

```sh
git switch main
git pull --ff-only origin main
./planer release publish
```

Repository-Admins können einen Release alternativ ausdrücklich direkt
veröffentlichen:

```sh
./planer release --direct
```

Der einmalige Übergang von CalVer auf `3.0.0` erfolgt ausdrücklich mit
`PFARRPLANER_RELEASE_SEMVER_TRANSITION=1 ./planer release`; danach gibt es
keine manuellen Typ-Overrides mehr.

Der Befehl prüft die GitHub-Admin-Rechte, pusht den Release-Commit per
Fast-Forward nach `main` und veröffentlicht anschließend den passenden Tag.
Der PR-Ablauf bleibt der Standard. Falls nur der Tag-Push fehlschlägt, zeigt
der Befehl den konkreten `git push origin vVERSION`-Wiederholungsbefehl an.

Erst der Tag-Push startet GitHub Actions. Der Workflow baut und veröffentlicht
das versionierte Produktionsimage unter `pfarrtools/pfarrplaner` und
veröffentlicht das Handbuch. Das Produktionsupdate zieht dieses veröffentlichte
Image:

```sh
./planer backup create
./planer update --ref v2026.15.0 --backup-confirmed
```

Für einen ausdrücklich lokalen Build stehen `./planer build [--ref <tag|commit>]`
und `./planer update --build` zur Verfügung.

## Dokumentation

Das verbindliche [Installations-, Migrations- und Betriebshandbuch](docs/admin/installation-und-migration.md)
beschreibt Konfiguration, Objektmigration, Backups/Restore, sichere Updates,
Mail-Relay, Daten-Push/Pull und Fehlerbehebung.

Die drei Handbücher und ihre gemeinsamen Medien liegen unter
[`docs/manual/`](docs/manual/). Eine Übersicht der Dokumentationsstruktur steht
in [`docs/README.md`](docs/README.md).

Das vollständige [Benutzerhandbuch](https://handbuch.pfarrplaner.de) beschreibt
die Bedienung der Anwendung.

## Bereitstellung und Unterstützung

Pfarrplaner ist freie Software für Kirchengemeinden. Gehostete Versionen
werden derzeit ausschließlich für Kirchengemeinden aus dem Kirchenbezirk
Balingen und dem Kirchenbezirk Herrenberg angeboten. Für Interesse an einer
Demoversion oder Fragen zur Nutzung wenden Sie sich bitte an
[Pfarrer Christoph Fischer](https://christoph-fischer.de).

Die Weiterentwicklung kostet Zeit und Geld. Wenn Ihnen Pfarrplaner hilft,
können Sie das Projekt freiwillig unterstützen:

- einmalig per [PayPal](https://paypal.me/potofcoffee)
- regelmäßig per [Liberapay](https://liberapay.com/christoph.fischer)

Ein besonderer Dank gilt dem [Laravel Framework](https://laravel.com) und den
Autorinnen und Autoren der eingesetzten Open-Source-Bibliotheken. Eine
Übersicht befindet sich in [`src/CREDITS.md`](src/CREDITS.md).

## Lizenz

Pfarrplaner ist freie Software unter der [GNU General Public License, Version 3](https://www.gnu.org/licenses/gpl-3.0.html)
oder einer späteren Version.
