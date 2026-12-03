# ASVS 5.0.0: Aufgaben für das Betreiberumfeld

Diese Datei beschreibt Aufgaben, die nicht im Anwendungsrepository umgesetzt
werden können, sondern im Betreiberumfeld liegen. Sie ergänzt die
[dokumentierten Ausnahmen](asvs-exceptions.md) und die
[Level-2-Bewertung](../manual/technikhandbuch/asvs-5.0.0-l2-audit.md).

Es werden keine Zugangsdaten, keine privaten Schlüssel, keine Zertifikate und
keine IP-Adressen aus Produktivsystemen aufgeführt. Hosts, Pfade und Netze sind
als Platzhalter geschrieben und müssen vom Betreiber mit den eigenen Werten
befüllt werden. Werte gehören in den verifizierten Geheimnis-Speicher, nicht in
Issues, Logs, Dateien oder Chat-Nachrichten.

Die Liste ist eine interne Arbeitsunterlage. Sie ist **keine Zertifizierung,
keine Konformitätsaussage und keine unabhängige Prüfung**. Ein hier
beschriebener Schritt ist erst erledigt, wenn die Verifikation durchgeführt
und das Ergebnis an das Repository zurückgemeldet wurde.

| Issue | Thema | Betroffenes Umfeld |
| --- | --- | --- |
| [#300](https://github.com/pfarr-tools/pfarrplaner/issues/300) | GitHub-Environment-Secrets | GitHub-Repository, Release-Prozess |
| [#293](https://github.com/pfarr-tools/pfarrplaner/issues/293) | Transportverschlüsselung intern und Mail-Relay | Proxy-, Container- und Mail-Infrastruktur |
| [#287](https://github.com/pfarr-tools/pfarrplaner/issues/287) | Secret-Management für Backend-Geheimnisse | Geheimnis-Speicher, Deployment |
| [#264](https://github.com/pfarr-tools/pfarrplaner/issues/264) | Egress-Allowlist | Netzwerk-, Firewall- und Proxy-Team |

## #300 — GitHub-Environment-Secrets für Release und Deployment

- **Ziel:** Alle Secrets und Variables des Release-Workflows liegen in den
  GitHub-Environments `dockerhub`, `manual` und `production`; gleichnamige
  Repository-Secrets sind entfernt.
- **Warum:** Die Workflows sind bereits an die Environments gebunden und die
  statische Prüfung meldet keine Findings. Solange noch Repository-Secrets
  existieren, wirken sie als Fallback und ist die Umstellung nicht abgeschlossen
  ([#300](https://github.com/pfarr-tools/pfarrplaner/issues/300), Checkliste
  [`docs/admin/github-environments.md`](../admin/github-environments.md)).

### Schritte

1. **Zielrepository und Rechte prüfen.** GitHub-Einstellungen von
   `pfarr-tools/pfarrplaner` öffnen, nicht die eines Forks oder eines anderen
   Projekts; Admin- beziehungsweise Schreibrecht bestätigen.
   *Warum:* Ein Fehlgriff hier legt Geheimnisse in die falsche Umgebung oder
   scheitert erst beim Release.
2. **Vorhandene Werte im verifizierten Geheimnis-Speicher ermitteln.** GitHub
   zeigt gespeicherte Secret-Werte nicht an; die Werte werden dort nachgelesen
   und bei der Neueingabe übernommen.
   *Warum:* Es gibt keinen anderen Weg, einen Wert aus GitHub zurückzuholen;
   Kopieren in Issues, Logs oder Dateien ist ausgeschlossen.
3. **Environment `dockerhub` anlegen beziehungsweise prüfen** und dort
   `DOCKERHUB_USERNAME` und `DOCKERHUB_TOKEN` hinterlegen.
   *Warum:* Der Job `production-image` ist an dieses Environment gebunden und
   benötigt beide Werte für Anmeldung und Image-Push.
4. **Environment `manual` anlegen beziehungsweise prüfen** mit
   `MANUAL_DEPLOY_SSH_KEY`, `MANUAL_DEPLOY_KNOWN_HOSTS` sowie den Variables
   `MANUAL_DEPLOY_USER`, `MANUAL_DEPLOY_HOST` und `MANUAL_DEPLOY_PATH`.
   *Warum:* Der Job `manual` braucht diese Werte für die Rsync-Veröffentlichung
   und für den Smoke-Test ohne Veröffentlichung.
5. **Bestehendes Environment `production` prüfen** mit
   `PRODUCTION_DEPLOY_SSH_KEY`, `PRODUCTION_DEPLOY_KNOWN_HOSTS` und der Variable
   `PRODUCTION_HOSTS`. Bestehende Schutzregeln nicht ohne Freigabe abschwächen.
   *Warum:* Der serielle Produktionsdeploy hängt an diesen Werten; eine
   versehentlich gelockerte Schutzregel umgeht die Freigabe.
6. **Schutzregeln und Deployment-Branches prüfen:** erforderliche Reviewer
   entsprechend dem Freigabeprozess; `dockerhub` und `production` auf
   `v*.*.*` beschränken; `manual` zusätzlich `main` erlauben.
   *Warum:* Nur Tag-Läufe dürfen veröffentlichen, während der Smoke-Test auf
   `main` laufen können muss.
7. **Smoke-Test ohne Veröffentlichung** über **Run workflow** auf `main`
   starten. `quality-gate` und `manual` müssen erfolgreich sein; die Schritte
   mit SSH-Agent und `manual deploy` sowie `production-image` und
   `deploy-production` müssen wegen der `push`-Bedingung übersprungen werden.
   *Warum:* Damit ist die Environment-Bindung nachgewiesen, ohne Artefakte oder
   Zugangsdaten in Produktion wirken zu lassen.
8. **Repository-Secrets entfernen:** `DOCKERHUB_USERNAME`, `DOCKERHUB_TOKEN`,
   `MANUAL_DEPLOY_SSH_KEY`, `MANUAL_DEPLOY_KNOWN_HOSTS` unter **Settings →
   Secrets and variables → Actions → Repository secrets** löschen und prüfen,
   dass keine `PRODUCTION_*`-Secrets auf Repository-Ebene liegen.
   *Warum:* Erst damit ist der Fallback beseitigt und die Umstellung
   abgeschlossen.
9. **Prüfungen gemäß Checkliste ausführen:** Workflow-Strukturprüfung,
   zentrale Workflow-Prüfung mit `--persona=auditor`,
   `bash scripts/tests/release_process_test.sh` und `git diff --check`.
   *Warum:* Es dürfen keine `secrets-outside-env`-Findings entstehen; der
   statische Test bestätigt die sechs Secret-Namen und ihre Job-Zuordnung.
10. **Nach dem nächsten echten Release nachprüfen**, ob Image-Push,
    Manual-Deploy und Produktionsdeploy weiterhin funktionieren. Bei
    zwischenzeitlicher Exponierung Schlüssel und Tokens rotieren.
    *Warum:* Der Smoke-Test belegt die Struktur, nicht die tatsächliche
    Wirksamkeit der Zugangsdaten.

### Verifikation

- Smoke-Test auf `main` erfolgreich, ohne veröffentlichte Artefakte.
- Keine Secrets unter Repository-Ebene; alle sechs Namen nur in den drei
  Environments.
- Keine `secrets-outside-env`-Findings; `release_process_test.sh` und
  `git diff --check` erfolgreich.
- Rollback-Pfad dokumentiert: Im Fehlerfall werden betroffene Secrets
  vorübergehend auf Repository-Ebene neu angelegt, der Workflow-Commit
  zurückgenommen und temporäre Secrets nach der nächsten erfolgreichen
  Umstellung entfernt. Werte kommen ausschließlich aus dem verifizierten
  Geheimnis-Speicher.

### Rückmeldung an das Repo

Kurzer Kommentar an [#300](https://github.com/pfarr-tools/pfarrplaner/issues/300)
mit Datum des Smoke-Tests, bestätigter Environment-Bindung und dem Hinweis,
dass Repository-Secrets entfernt sind. Keine Werte, keine Tokens, keine
Hostnamen.

## #293 — Transportverschlüsselung für interne Dienste und das Mail-Relay

- **Ziel:** Kein Klartext für Datenbank-, Cache-, Objektstore-, Push- und
  Mail-Relay-Verkehr; TLS-Terminierung und Zertifikate sind dokumentiert.
- **Warum:** Die Bewertung
  [`V10-V12-oauth-crypto-transport.md`](asvs-evaluations/V10-V12-oauth-crypto-transport.md)
  weist V12.3.1 und V12.3.3 als Lücken aus. MariaDB, Redis, MinIO und Soketi
  laufen ohne TLS, Caddy reicht per HTTP an Octane weiter, und
  `MAIL_RELAY_TLS_LEVEL` defaultet auf `may`, was einen unverschlüsselten
  SMTP-Zustellbetrieb erlaubt ([#293](https://github.com/pfarr-tools/pfarrplaner/issues/293)).

### Schritte

1. **Topologie festlegen und dokumentieren.** Aktuell terminiert der externe
   Reverse Proxy TLS; `OCTANE_HTTPS=false` und `TRUST_PROXY=*` setzen das
   voraus. Entscheiden, ob die internen Hops weiterhin durch ein strikt
   internes Netz geschützt und als Risiko akzeptiert werden oder ob TLS bis
   zu den Diensten beziehungsweise bis Octane geführt wird. Für Letzteres ist
   `OCTANE_HTTPS=true` ausdrücklich in `.env` zu setzen.
   *Warum:* Ohne eindeutige Topologie ist nicht prüfbar, wo welche Kontrolle
   liegt und welche Annahme `TRUST_PROXY` trägt.
2. **Interne Endpunkte inventarisieren:** MariaDB, Redis, MinIO
   (`AWS_ENDPOINT`, `mc alias set`), Soketi (`PUSHER_HOST`, `PUSHER_SCHEME`,
   Browser `wss://`), Caddy → `app:8000` samt Healthcheck sowie den SMTP-Relay
   (`MAIL_RELAY_HOST`). Hosts und Ports aus der eigenen Konfiguration
   verwenden, keine Werte aus diesem Dokument in Produktion übernehmen.
   *Warum:* Nur inventarisierte Verbindungen können auf TLS umgestellt und
   später geprüft werden.
3. **Zertifikate bereitstellen:** Serverzertifikate und, falls mTLS gewünscht
   ist, Clientzertifikate aus dem verifizierten Geheimnis-Speicher oder über
   die dokumentierten `secrets/`-Mounts einspielen. Private Keys gehören nicht
   in das Repository, in `.env` oder in Logs; Hostnamen im Zertifikat müssen
   zu den verwendeten Dienstnamen passen; eine Rotation ist vorzusehen.
   *Warum:* Die vorhandenen HTTPS-Clients prüfen `verify_peer` und
   `verify_peer_name`; ein nicht passendes Zertifikat lässt die Verbindung
   scheitern.
4. **Datenbank, Cache und Objektspeicher umstellen:** Serverseitig TLS
   aktivieren und die Clientverbindungen entsprechend konfigurieren
   (MySQL-SSL-Optionen, Redis-TLS, `https://…` für `AWS_ENDPOINT`, TLS für den
   Bucket-Initialisierungsaufruf von `mc`).
   *Warum:* Andernfalls bleiben Zugangsdaten und Inhalte innerhalb des Docker-
   Netzes im Klartext, auch wenn der externe Proxy HTTPS anbietet.
5. **Soketi und WebSocket absichern:** TLS-Terminierung für den
   Broadcast-Endpunkt festlegen, `PUSHER_SCHEME` auf HTTPS und die
   Browser-Verbindung auf `wss://` setzen; die
   Origin-Allowlist für den Handshake wird in [#264](#264--egress-allowlist-für-ausgehende-verbindungen)
   mitgeplant.
   *Warum:* Ohne TLS können Kanalauthorisierung und Broadcast-Daten
   abgehört werden.
6. **Caddy → Octane klären:** Bei TLS bis zur Anwendung den Caddy auf HTTPS
   zum App-Port umstellen, `OCTANE_HTTPS=true` setzen und den Healthcheck auf
   HTTPS anpassen. Bleibt bewusst HTTP im internen Netz, ist diese Entscheidung
   als Risikoakzeptanz zu dokumentieren.
   *Warum:* Der aktuelle Healthcheck nutzt HTTP; eine halb umgestellte
   Verbindung erzeugt stille Fehler oder suggeriert fälschlich
   durchgängige Verschlüsselung.
7. **Mail-Relay erzwingen:** `MAIL_RELAY_TLS_LEVEL` von `may` auf `encrypt`
   oder `verify` setzen; für `verify` eine vertrauenswürdige CA bereitstellen.
   Die Reload- beziehungsweise Neuerstellungsreihenfolge für den `postfix`-
   Container beachten.
   *Warum:* `may` erlaubt den Rückfall auf unverschlüsselte Zustellung;
   `encrypt` verlangt TLS, `verify` prüft zusätzlich das Zertifikat.
8. **Änderungen zuerst in einer Testumgebung fahren**, danach mit verifiziertem
   Backup und dokumentiertem Rollback-Pfad in Produktion übernehmen. Die
   Betriebsdokumentation (`docs/admin/installation-und-migration.md` und
   Administratorhandbuch Mail-/Sicherheitskapitel) nachziehen.
   *Warum:* Eine TLS-Umstellung kann Dienste vollständig unerreichbar machen;
   der Rollback muss vorher feststehen.

### Verifikation

- Aus Sicht der Container: Verbindungen zu Datenbank, Cache, Objektspeicher,
  Soketi und Relay nur über TLS; keine Klartext-Listener mehr aktiv.
- Zertifikatsprüfung ohne `verify => false` oder gleichwertige Ausnahmen;
  Ablaufdatum und Rotation dokumentiert.
- Healthchecks von `app`, `web` und `postfix` grün; Mail-Relay-Logs zeigen
  STARTTLS beziehungsweise TLS, keinen Klartext-Fallback.
- `PUSHER_SCHEME` und Browser-Client verwenden `wss://`.
- Keine Geheimnisse in Logs, `git diff --check` erfolgreich.

### Rückmeldung an das Repo

Kommentar an [#293](https://github.com/pfarr-tools/pfarrplaner/issues/293) mit
der gewählten Topologie, dem gesetzten `MAIL_RELAY_TLS_LEVEL` (als
Konfigurationsname, ohne Zeichenfolgen anderer Secrets), dem
Verifikationsdatum und den aktualisierten Dokumentationspfaden. Danach wird die
Inventur im Repo nachgeführt.

## #287 — Secret-Management für Backend-Geheimnisse

- **Ziel:** Backend-Geheimnisse liegen in einem verwalteten Secret-Store mit
  zentraler Erstellung, Zugriffskontrolle, Audit, Rotation und Zerstörung;
  `.env` ist nicht mehr der zentrale Kompromisspunkt.
- **Warum:** Die Bewertung
  [`V13-V15-config-data-architecture.md`](asvs-evaluations/V13-V15-config-data-architecture.md)
  weist V13.3.1 als Lücke aus. Heute liegen Werte in `.env` und unter
  `secrets/`; `.dockerignore`, Modus 600 und die Historienprüfung sind
  Teilmaßnahmen, aber kein Secret-Store. [#197](https://github.com/pfarr-tools/pfarrplaner/issues/197)
  beziehungsweise [#300](https://github.com/pfarr-tools/pfarrplaner/issues/300)
  regeln nur die CI-Secrets in GitHub-Environments
  ([#287](https://github.com/pfarr-tools/pfarrplaner/issues/287)).

### Schritte

1. **Inventar der Geheimnisse aufnehmen** anhand von `.env.example`,
   `compose.production.yaml` und den `secrets/`-Mounts: nur Namen, Zweck,
   besitzende Rolle und derzeitigen Aufbewahrungsort, niemals Werte.
   *Warum:* Ohne Inventar bleibt unklar, was migriert werden muss und wer
   verantwortlich ist.
2. **Secret-Store auswählen:** verwalteter Dienst oder selbst betriebener
   Vault, mit Zugriffskontrolle pro Identität, Audit-Log, Versionierung,
   Rotationsunterstützung und einer Schnittstelle für das Deployment. Die
   Wahl wird begründet und die Betriebsverantwortung festgelegt.
   *Warum:* Kriterien müssen vor der Migration stehen, sonst entsteht ein
   zweiter unkontrollierter Ablageort.
3. **Zugriffsmodell festlegen:** getrennte Identitäten für Anwendung,
   Horizon, Scheduler und Wartung; nur die jeweils benötigten Geheimnisse;
   CI-Zugriffe weiterhin über GitHub-Environments, nicht über Backend-Konten.
   Root- beziehungsweise gemeinsam genutzte Konten bleiben aus dem
   Anwendungs- und Healthcheck-Pfad draußen.
   *Warum:* Least Privilege begrenzt die Folgen eines kompromittierten
   Dienstes und macht Audit-Einträge zuordenbar.
4. **Migrationsplan erstellen:** Werte aus dem verifizierten Geheimnis-Speicher
   in den neuen Store übernehmen, nicht aus Logs oder Fehlermeldungen;
   Bereitstellung zur Laufzeit über Umgebungsinjektion oder die vorhandenen
   read-only `secrets/`-Mounts; `.env` schrittweise von Geheimnissen befreien.
   Die Erstinstallation darf weiterhin zufällige Werte erzeugen.
   *Warum:* Eine dokumentierte Reihenfolge verhindert Ausfälle durch fehlende
   Secrets und bewahrt die Werte vor versehentlicher Veröffentlichung.
5. **Rotations- und Zerstörungsverfahren definieren:** Regelrotation und
   Notfallrotation, Versionen, Widerruf alter Werte, Umgang mit Backups und
   die Löschung nicht mehr benötigter Geheimnisse; zuerst in einer
   Testumgebung proben.
   *Warum:* Rotation und sichere Entsorgung sind der Kern der ASVS-Anforderung
   und müssen nachweisbar sein.
6. **Betriebsdokumentation nachziehen:** `docs/admin/installation-und-migration.md`,
   Administratorhandbuch Sicherheit und Technikhandbuch
   `codequalitaet-und-workflow.md` um Store-Wahl, Zugriffsrollen, Rotation und
   Notfallvorgehen ergänzen.
   *Warum:* Ohne dokumentierte Abläufe ist die Kontrolle nicht prüfbar und
   im Incident-Fall nicht sicher bedienbar.

### Verifikation

- Audit-Log zeigt Erstellung, Lesezugriff, Rotation und Löschung mit
  zuordenbarer Identität.
- Pro Dienst ist nur der benötigte Zugriff vorhanden; keine Geheimnisse in
  `.env`, Repository-Dateien, Issues, Logs oder Images.
- Rotationsprobe in der Testumgebung erfolgreich, Rollback-Pfad dokumentiert.
- Die im Technikhandbuch beschriebene Historienprüfung meldet keine neuen
  Funde; `git diff --check` erfolgreich.

### Rückmeldung an das Repo

Kommentar an [#287](https://github.com/pfarr-tools/pfarrplaner/issues/287) mit
der Art des gewählten Stores, dem Stand der Migration, dem Datum der
Rotationsprobe und den aktualisierten Dokumentationspfaden. Keine echten
Hostnamen, Pfade oder Zugangsdaten.

## #264 — Egress-Allowlist für ausgehende Verbindungen

- **Ziel:** Ausgehende Verbindungen sind auf die tatsächlich benötigten Ziele
  beschränkt — in der Anwendung, im Proxy, in den Docker-Netzwerken und in der
  Firewall. Standard ist „deny“.
- **Warum:** Die Bewertung
  [`V13-V15-config-data-architecture.md`](asvs-evaluations/V13-V15-config-data-architecture.md)
  weist V13.2.4 und V13.2.5 als Lücken aus.
  `src/app/Tools/SafeRemoteFileFetcher.php:71-88` blockiert zwar private und
  reservierte Adressen, kennt aber keine Allowlist erlaubter Ziele;
  `sentry-egress` und `mail-egress` sind nicht auf konkrete Hosts begrenzt
  ([#264](https://github.com/pfarr-tools/pfarrplaner/issues/264)).

### Schritte

1. **Ziele inventarisieren:** Sentry-Host aus der DSN, Mail-Relay-Host,
   Google-API-Endpunkte, Kommunikations- beziehungsweise Kalenderintegration,
   gegebenenfalls Matomo sowie DNS, Zeitsynchronisation und Paketquellen für
   Updates. Zusätzlich die vom Nutzer kontrollierten URLs, die
   `SafeRemoteFileFetcher` verarbeitet. Namen und Ports aus der eigenen
   Konfiguration eintragen; Platzhalter wie `<SENTRY_HOST>` oder
   `<RELAY_HOST>` bleiben in dieser Datei bewusst unspezifisch.
   *Warum:* Eine Allowlist ohne vollständiges Inventar blockiert produktive
   Funktionen oder ist wirkungslos.
2. **Ebenen der Allowlist festlegen:** Anwendung (Schema, Host, Port und Pfad
   für benutzerkontrollierte URLs), feste Integrationsclients, Proxy-Outbound,
   Docker-Netzwerke und Host-Firewall. Für jede Ebene dieselbe
   Zielmenge verwenden und Abweichungen begründen.
   *Warum:* Eine einzelne Ebene lässt sich umgehen; die Kombination
   begrenzt sowohl SSRF als auch laterale Bewegung.
3. **Firewall-Regeln setzen:** Ausgehend nur die inventarisierten Ziele und
   Ports erlauben, alle anderen ausgehenden Verbindungen von Web-, App-,
   Horizon-, Scheduler- und Postfix-Containern verwerfen und abgelehnte
   Versuche protokollieren.
   *Warum:* Docker-interne Netze können externe Ziele nicht von selbst auf
   bestimmte Hosts einschränken; das leistet die Firewall.
4. **Netzwerke prüfen:** `backend` und `mail` bleiben intern; `sentry-egress`
   und `mail-egress` werden auf das jeweils erforderliche Ziel reduziert.
   Nach Compose-Änderungen die betroffenen Dienste neu erstellen.
   *Warum:* Die bislang breiten Egress-Netze sind der in der Bewertung
   beanstandete Pfad.
5. **Anwendungs- und Proxy-Allowlist mit dem Repo-Team abstimmen:** Host- und
   Pfadliste für `SafeRemoteFileFetcher` und die Integrationen definieren;
   SSRF-Schutz (blockierte private/reservierte Ziele, keine Redirects)
   beibehalten und einen Regressionstest mit einem nicht erlaubten Ziel
   ergänzen.
   *Warum:* Die Code-Änderung gehört unter `src/`; eine rein netzseitige
   Regel ersetzt keine Prüfung im Anwendungscode.
6. **Stufenweise einführen:** zuerst nur protokollieren ("monitor only"),
   dann in einer Testumgebung durchsetzen und erst danach in Produktion
   übernehmen. Verifiziertes Backup und dokumentierter Rollback-Pfad sind
   Voraussetzung.
   *Warum:* Unbekannte Ziele werden sonst kurzfristig nicht erreichbar, ohne
   dass die Ursache im Log steht.

### Verifikation

- Erlaubte Ziele sind aus den Containern erreichbar; ein bewusst unbekanntes
  externes Ziel wird von Firewall und Anwendung abgelehnt.
- Keine ausgehenden Verbindungen in nicht inventarisierte Netze oder Ports;
  abgelehnte Zugriffe erscheinen im Log.
- SSRF-Regressionstest im Repo erfolgreich; keine echten Prod-Hosts oder
  -Adressen in Testdaten oder Doku.
- `git diff --check` erfolgreich; Änderungen an Compose und Doku nachgezogen.

### Rückmeldung an das Repo

Kommentar an [#264](https://github.com/pfarr-tools/pfarrplaner/issues/264) mit
der Zahl und Art der erlaubten Ziele (Hostnamen und Portbereiche, keine
IP-Adressen), dem Zeitpunkt der Aktivierung und dem Pfad zum
SSRF-Regressionstest. Danach wird die Inventur im Repo nachgeführt.

## Hinweise zur Nachführung

Die vier Aufgaben schließen nicht automatisch die zugehörigen Issues. Nach
erfolgreicher Verifikation und Rückmeldung aktualisiert das Repo-Team die
Matrix `docs/manual/technikhandbuch/asvs-5.0.0-l2-checkliste.csv`, die
Bewertungen unter `docs/security/asvs-evaluations/` und die betroffenen
Handbücher. Erst danach werden die Issues im Rahmen der Nachverfolgung zu
[#225](https://github.com/pfarr-tools/pfarrplaner/issues/225) abgeschlossen.

Diese Datei behauptet keine ASVS-Zertifizierung und ersetzt keine unabhängige
Sicherheitsprüfung.
