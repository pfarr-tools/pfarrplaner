# GitHub-Environments für Release und Deployment

Der Workflow `.github/workflows/release.yml` veröffentlicht bei einem Release-Tag
das Produktionsimage, das Handbuch und – sofern konfiguriert – die
Produktionshosts. Alle dabei verwendeten Zugangsdaten werden ausschließlich aus
GitHub-Environments gelesen. Repository-Secrets sind für diese Zugriffe nicht
vorgesehen.

Diese Datei beschreibt die Einrichtung und die Umstellung. Secret-Werte werden
weder hier noch in Workflows, Tests oder Logs festgehalten.

## Zuordnung der Environments

| Environment | Job in `release.yml` | Secrets | Zweck |
| --- | --- | --- | --- |
| `dockerhub` | `production-image` | `DOCKERHUB_USERNAME`, `DOCKERHUB_TOKEN` | Anmeldung an Docker Hub und Push des versionierten Images `pfarrtools/pfarrplaner:vVERSION` |
| `manual` | `manual` | `MANUAL_DEPLOY_SSH_KEY`, `MANUAL_DEPLOY_KNOWN_HOSTS` | Authentifizierung und Hostprüfung für die Rsync-Veröffentlichung der Handbuch-Website |
| `production` | `deploy-production` | `PRODUCTION_DEPLOY_SSH_KEY`, `PRODUCTION_DEPLOY_KNOWN_HOSTS` | Authentifizierung und Hostprüfung für das serielle Update der Produktionshosts |

Nicht vertrauliche Konfiguration bleibt in Variables: `MANUAL_DEPLOY_USER`,
`MANUAL_DEPLOY_HOST` und `MANUAL_DEPLOY_PATH` gehören zum Environment `manual`,
`PRODUCTION_HOSTS` zum Environment `production`. Sie können ohne
Geheimnisbehandlung übernommen werden, sollten aber ebenfalls im jeweiligen
Environment liegen, damit die Konfiguration des Jobs lokal auffindbar ist.

GitHub lässt bei `secrets.<NAME>` Environment-Secrets Vorrang vor
Repository-Secrets haben. Solange ein gleichnamiges Repository-Secret existiert,
bleibt es daher als Fallback wirksam. Die Umstellung ist erst abgeschlossen,
wenn die Repository-Secrets entfernt sind.

## Migrationscheckliste

Voraussetzungen: ADMIN- oder Schreibrecht am Repository
`pfarr-tools/pfarrplaner`, Zugriff auf den verifizierten Geheimnis-Speicher, in
dem die vorhandenen Werte liegen, sowie ein dokumentierter Rollback-Pfad. GitHub
zeigt vorhandene Secret-Werte nicht an; sie werden aus dem Geheimnis-Speicher
neu eingegeben und nicht in Dateien, Issues oder Logs kopiert.

- [ ] Repository und Branch prüfen: Einstellungen des Repositories
      `pfarr-tools/pfarrplaner`, nicht einer Fork oder eines anderen Projekts.
- [ ] Unter **Settings → Environments → New environment** das Environment
      `dockerhub` exakt wie im Workflow anlegen.
- [ ] Im Environment `dockerhub` unter **Add secret** die Secrets
      `DOCKERHUB_USERNAME` und `DOCKERHUB_TOKEN` mit den vorhandenen Werten aus
      dem Geheimnis-Speicher anlegen.
- [ ] Das Environment `manual` anlegen und dort die Secrets
      `MANUAL_DEPLOY_SSH_KEY` und `MANUAL_DEPLOY_KNOWN_HOSTS` sowie die
      Variables `MANUAL_DEPLOY_USER`, `MANUAL_DEPLOY_HOST` und
      `MANUAL_DEPLOY_PATH` anlegen.
- [ ] Das bestehende Environment `production` prüfen: Secrets
      `PRODUCTION_DEPLOY_SSH_KEY` und `PRODUCTION_DEPLOY_KNOWN_HOSTS` sowie die
      Variable `PRODUCTION_HOSTS` müssen dort liegen. Bestehende Schutzregeln
      nicht ohne Freigabe abschwächen.
- [ ] Schutzregeln passend zum Freigabeprozess setzen: erforderliche
      Reviewer entsprechend der bisherigen Release-Freigabe, keine kürzere
      Wartezeit als im Prozess vorgesehen. Für `dockerhub` und `production`
      **Deployment branches and tags** auf `v*.*.*` beschränken. Für `manual`
      zusätzlich `main` zulassen, damit der Smoke-Test per `workflow_dispatch`
      den Build ausführen kann.
- [ ] Smoke-Test ohne Veröffentlichung: `release.yml` über **Run workflow** auf
      `main` starten. `quality-gate` und `manual` müssen erfolgreich bauen; die
      Schritte mit SSH-Agent und `manual deploy` sowie die Jobs
      `production-image` und `deploy-production` müssen wegen der
      `push`-Bedingung übersprungen werden. Es werden keine Zugangsdaten
      benötigt und keine Artefakte veröffentlicht. Je nach Schutzregel kann der
      Lauf eine Freigabe durch Reviewer erfordern.
- [ ] Nach erfolgreichem Smoke-Test und einer verifizierten Umstellung die
      Repository-Secrets `DOCKERHUB_USERNAME`, `DOCKERHUB_TOKEN`,
      `MANUAL_DEPLOY_SSH_KEY` und `MANUAL_DEPLOY_KNOWN_HOSTS` unter
      **Settings → Secrets and variables → Actions → Repository secrets**
      entfernen. Ebenso prüfen, dass keine `PRODUCTION_*`-Secrets auf
      Repository-Ebene liegen.
- [ ] `./planer dev workflows:check` sowie die zentrale zizmor-Prüfung mit
      `--persona=auditor` ausführen. Es dürfen keine
      `secrets-outside-env`-Findings entstehen.
- [ ] `bash scripts/tests/release_process_test.sh` und `git diff --check`
      ausführen; beide müssen erfolgreich sein.
- [ ] Nach dem nächsten echten Release prüfen, dass Image-Push, Manual-Deploy
      und Produktionsdeploy weiterhin funktionieren. Falls Zugangsdaten
      zwischenzeitlich exponiert wurden, Schlüssel und Tokens rotieren.

## Rollback

Falls ein Environment fehlt oder die Umstellung ein Release blockiert, werden
die betroffenen Secrets vorübergehend auf Repository-Ebene neu angelegt und der
Workflow-Commit zurückgenommen. Werte dafür kommen ausschließlich aus dem
verifizierten Geheimnis-Speicher, niemals aus Logs oder Fehlermeldungen. Nach
dem Rollback die Environment-Bindung erneut prüfen und die temporären
Repository-Secrets nach der nächsten erfolgreichen Umstellung wieder entfernen.

## Strukturprüfung ohne Zugangsdaten

`scripts/tests/release_process_test.sh` enthält einen nicht veröffentlichenden
Release-Smoke-Test. Er prüft statisch:

- die Environment-Bindung `dockerhub`, `manual` und `production` je Job;
- die sechs erwarteten Secret-Namen und ihre Zuordnung zu den Jobs;
- dass jeder Job mit `secrets[.]`-Zugriff ein `environment:` besitzt;
- dass `production-image` und `deploy-production` nur bei `push` laufen und die
  drei veröffentlichenden Schritte im Job `manual` an `push` gebunden sind;
- dass der Job `quality-gate` keine Secrets liest.

Der Test benötigt weder GitHub-Zugriff noch echte Zugangsdaten und löst keine
Veröffentlichung aus. Die tatsächliche Ausführung mit Environment-Secrets bleibt
dem Smoke-Test per `workflow_dispatch` und dem nächsten Release vorbehalten.
