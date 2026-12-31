[//]: # (TOC: 6. Deployment und Betrieb)

# Deployment und Betrieb

## Repository- und Release-Struktur

Der Root-Checkout enthält die Betriebsdateien; `src/` ist der Laravel-Subtree.
Release- und Produktionsoperationen werden aus dem Root ausgeführt. Der
Laravel-Code darf nicht als unabhängiger Produktionscheckout neben dem
Root-Repository aktualisiert werden.

## Vorgesehener Produktionsweg

Ein Release wird zuerst als Release-Branch mit PR vorbereitet und nach
erfolgreicher Prüfung nach `main` übernommen:

```sh
./planer release minor
```

Nach dem Merge wird der lokale `main` aktualisiert und der Release-Tag
veröffentlicht:

```sh
git switch main
git pull --ff-only origin main
./planer release publish
./planer backup create
./planer update --ref v2026.15.0 --backup-confirmed
```

`release` aktualisiert Version und Changelog, erstellt den Release-Commit,
pusht den Branch und öffnet einen PR; es pusht keinen Tag. Die Versionierung
folgt dem Schema `YYYY.MINOR.PATCH`. Ein Jahreswechsel allein erhöht keine
Version; bei einem ausdrücklichen Release in einem neuen Kalenderjahr
(`Europe/Berlin`) wird zuerst die Basis `YYYY.0.0` gebildet und darauf der
tatsächliche Typ angewendet: Patch ergibt `YYYY.0.1`, Minor `YYYY.1.0`. Die
Basis wird nicht als eigener Release, Tag oder Changelog-Eintrag
veröffentlicht, und übersprungene Jahre springen direkt auf das aktuelle Jahr.
Ohne Typangabe gilt weiterhin Feature als Minor und sonst Patch. Die Option
`major` wird in der Übergangsregel nicht unterstützt und bricht vor
Dateiänderungen ab, weil sie ein künstliches zukünftiges Kalenderjahr erzeugen
würde. Release-PR-, Publish- und Direktverfahren, Qualitätsgates, Docker-Tags
und Deployment-Pipeline bleiben unverändert; historische Tags werden nicht
umgeschrieben. `release publish` prüft, dass der Release-PR samt erforderlicher
Qualitätsprüfung auf `main` gemergt ist, und veröffentlicht erst dann den Tag.
Der Tag-Push startet
GitHub Actions. Der Workflow baut daraufhin das versionierte Image
`pfarrtools/pfarrplaner:vVERSION` und veröffentlicht das Handbuch. `update`
zieht dieses Image, führt Migrationen aus, aktualisiert die öffentlichen Assets
und startet App, Horizon und Scheduler mit Health-Check neu. Nach erfolgreichem
Health-Check entfernt es alte lokale Release-Images und den ungenutzten
Build-Cache; ältere Release-Tags bleiben in der Registry für Rollbacks
verfügbar. Wenn `MAIL_POSTFIX_ENABLED=true` gesetzt ist,
aktiviert der Updatepfad automatisch das Compose-Profil `mail` und startet
Postfix gemeinsam mit App, Horizon und Scheduler. Dadurch bleibt der interne
Hostname `postfix` auch nach einem Containerwechsel erreichbar.

Repository-Admins können stattdessen einen Release ausdrücklich direkt
veröffentlichen:

```sh
./planer release patch --direct
```

Das Skript prüft die Admin-Rechte des angemeldeten `gh`-Benutzers, pusht den
Release-Commit per Fast-Forward nach `main` und danach den annotierten Tag. Der
Tag startet denselben Release-Workflow mit vorgeschalteten Qualitätsgates. Der
PR-Ablauf bleibt ohne `--direct` der Standard. Falls der Commit bereits auf
`main` liegt, der Tag-Push aber scheitert, nennt das Skript den konkreten
Wiederholungsbefehl, zum Beispiel `git push origin v2026.24.1`.

## Docker-Deployment

Im Containerbetrieb läuft das Deployment reproduzierbar über das veröffentlichte
Root-Produktionsimage und `compose.production.yaml`. Entscheidend sind persistente
MariaDB-, Redis- und MinIO-Volumes, konsistente `.env`-Werte, ein geprüftes
Backup und ein sauberer Umgang mit Migrationen, Horizon und Scheduler.

Die Produktions-Compose-Datei trennt interne Backend- und Mail-Netzwerke von
einem nicht internen `sentry-egress`-Netzwerk. App, Horizon und Scheduler sind
an dieses Egress-Netzwerk angebunden, damit der Sentry-Client den in
`SENTRY_LARAVEL_DSN` konfigurierten Host über HTTPS erreichen kann. Der
Egress-Pfad muss in Firewall und DNS des Servers erlaubt sein; die internen
Netzwerke bleiben ohne direkten externen Zugriff.

## Release-Kontext

Das Repository enthält Release-Skripte, die neben Versionsständen auch den
Neubau und die Auslieferung des Handbuchs berücksichtigen. Manual-Operationen
können unabhängig davon ausgeführt werden:

```sh
./planer dev manual all
./planer dev manual deploy --dry-run
./planer dev manual deploy
```

## GitHub-Actions-Deploy auf Produktionshosts

Der Release-Workflow kann nach erfolgreichem Image- und Manual-Build einen
seriellen Produktionsdeploy ausführen. Die Zielhosts werden über die
GitHub-Variable `PRODUCTION_HOSTS` als JSON-Matrix konfiguriert; reale
Hostnamen und Pfade werden dadurch nicht im Repository versioniert:

```json
{
  "include": [
    {
      "name": "prod-a",
      "user": "deploy",
      "host": "prod-a.example.org",
      "path": "/srv/pfarrplaner"
    },
    {
      "name": "prod-b",
      "user": "deploy",
      "host": "prod-b.example.org",
      "path": "/srv/pfarrplaner"
    }
  ]
}
```

Der Job verwendet das geschützte Environment `production` sowie die Secrets
`PRODUCTION_DEPLOY_SSH_KEY` und `PRODUCTION_DEPLOY_KNOWN_HOSTS`. Pro Host
wird der Root-Checkout zuerst mit `git pull --ff-only` aktualisiert, danach
werden per SSH `./planer prod backup create` und
`./planer prod update --ref <Release-Tag> --backup-confirmed` ausgeführt. Das
Update wartet auf den Produktions-Health-Check und bereinigt danach alte lokale
Images und den Build-Cache; ein Fehler stoppt den seriellen Rollout.

## Health und Monitoring

Für Monitoring ist mindestens der Health-Endpunkt sinnvoll:

- `GET /api/health`

Zusätzlich sollten Sie Caddy, den App-Health-Endpunkt, Horizon, Scheduler,
MariaDB, Redis, MinIO und – bei aktiviertem Mail-Profil – Postfix überwachen.
