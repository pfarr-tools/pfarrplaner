# Pfarrplaner: Installation, Migration und Betrieb

Dieses Dokument ist das verbindliche Installations- und Migrationshandbuch für
die Docker-Struktur von Pfarrplaner. Vor jeder Übernahme oder Aktualisierung
werden ein Backup, ein Testlauf und eine dokumentierte Rückfallmöglichkeit
benötigt.

## Schutz der Browser-Testzugänge

Dusk-Hilfsrouten (`/_dusk` und `/_dusk/*`) erlauben eine Test-Anmeldung ohne
Passwort. Sie sind ausschließlich bei gleichzeitigem `APP_ENV=dusk` und
`DUSK_ENABLED=true` freigegeben. In normalen Entwicklungs-, Test- und
Produktionsumgebungen blockiert die Anwendung diese Zugänge mit HTTP 404,
auch wenn `DUSK_ENABLED` versehentlich aktiviert wurde.

Der isolierte `dusk:run`-Testlauf setzt beide Werte standardmäßig. Eigene
Dusk-Konfigurationen müssen ebenfalls `APP_ENV=dusk` verwenden; niemals die
Produktionsumgebung dafür umstellen. Produktionsinstallationen sollen keine
Composer-Entwicklungsabhängigkeiten enthalten. Nach einem Update lässt sich
die Sperre ohne Anmeldung mit `GET /_dusk/user` prüfen: Erwartet wird HTTP 404.
Ein in lokalen Testumgebungen vorhandenes `public/hot` wird für den Dusk-Lauf
entfernt und anschließend mit dem ursprünglichen Inhalt wiederhergestellt,
sofern Vite die Datei nicht bereits neu angelegt hat.

## Content Security Policy

Die Anwendung sendet für HTML-Antworten eine vollständige Content Security
Policy im **erzwungenen** Modus (`Content-Security-Policy`). Die Quellenliste
liegt in `src/config/csp.php`; Inventur, Nonce-Verfahren und die beiden engen
Ausnahmen für Einbettungen stehen im
[Sicherheitsaudit](../manual/technikhandbuch/sicherheitsaudit.md#content-security-policy).
In der lokalen Entwicklung ergänzt die Middleware die Origin des
Vite-Entwicklungsservers automatisch, solange `public/hot` vorhanden ist. Für
`./planer dev up` ist dazu keine eigene CSP-Konfiguration nötig; ohne Hot-File
und im Produktionsbetrieb bleibt die Origin aus der Policy entfernt.

`CSP_ENFORCE` ist standardmäßig `true`. Wenn nach einem Update unerwartet
Ressourcen blockiert werden, setzen Sie in der `.env` der betroffenen Umgebung:

```env
CSP_ENFORCE=false
```

Anschließend die Dienste mit der vorhandenen Umgebung neu erstellen:

```sh
./planer up -d --force-recreate app horizon scheduler
```

Die Anwendung sendet dann wieder nur `Content-Security-Policy-Report-Only`;
Datenbank und Objektspeicher bleiben unverändert, ein Image-Rollback ist für
diesen Schalter nicht nötig. Der Caddy ergänzt bewusst keinen eigenen
`Content-Security-Policy`-Header, weil er die Anwendungspolicy überschreiben
würde. Auf öffentlichen Einbettungspfaden entfernt er zusätzlich
`X-Frame-Options`, damit diese Seiten weiterhin in fremden Seiten eingebettet
werden können.

## Browser-Header, CORS, Cookies und Proxies

Neben der CSP setzt die Anwendung global `Referrer-Policy:
strict-origin-when-cross-origin`. Endpunkte mit sensiblen Einladungslinks
behalten ihren engeren Wert `no-referrer`. Der Wert lässt sich mit
`REFERRER_POLICY` überschreiben; ungültige Werte fallen auf den sicheren
Standard zurück.

HSTS wird ausschließlich auf HTTPS-Antworten ausgeliefert. Der Standard ist
`max-age=31536000; includeSubDomains`; `HSTS_ENABLED`, `HSTS_MAX_AGE`,
`HSTS_INCLUDE_SUBDOMAINS` und `HSTS_PRELOAD` erlauben eine Anpassung. Über
reines HTTP – etwa in der lokalen Entwicklung – wird kein HSTS-Header gesetzt,
damit Anmeldung und CSRF nicht blockiert werden. Der produktive Caddy sendet
denselben HSTS-Header nur, wenn der vorgeschaltete Proxy
`X-Forwarded-Proto: https` meldet. HTTP-TRACE weist der Caddy mit HTTP 405 ab;
die Anwendung prüft die Methode zusätzlich (`BLOCK_TRACE_METHODS=true`).

CORS-Antworten verwenden grundsätzlich die Origins aus `CORS_ALLOWED_ORIGINS`.
Die Variable nimmt eine kommaseparierte Liste exakter Origins im Format
`https://host[:port]` auf. Ist sie leer, gilt die Origin aus `APP_URL`.
Öffentliche Embed-Routen geben die im Embed-Link angegebene Origin frei, wenn
sie mit dem `Origin`-Header des Browsers übereinstimmt. Für diese Einbettung
ist keine zusätzliche Eintragung der Website in `CORS_ALLOWED_ORIGINS`
erforderlich. Authentifizierte Routen bleiben auf die konfigurierte Allowlist
beschränkt.

Session-Cookies erhalten bei HTTPS und ohne `SESSION_DOMAIN` den Präfix
`__Host-`, das JavaScript-lesbare XSRF-Cookie bei HTTPS den Präfix
`__Secure-`. Über HTTP behalten beide Cookies ihre bisherigen Namen, weil
Browser präfigierte Cookies sonst verwerfen würden. Für bestehende Clients
wird zusätzlich der Name `XSRF-TOKEN` gesetzt. Die Präfixe lassen sich über
`SESSION_COOKIE_PREFIX` und `XSRF_COOKIE_PREFIX` deaktivieren oder ersetzen.

## Sitzungsrichtlinie

Neben der Inaktivitätsgrenze `SESSION_LIFETIME` gilt eine absolute maximale
Sitzungslebensdauer. Danach wird eine Sitzung unabhängig von ihrer letzten
Aktivität beendet und die Anmeldung muss erneut erfolgen. Zusätzlich wird die
Zahl paralleler Sitzungen je Konto begrenzt: Bei einer Neuanmeldung werden die
ältesten Sitzungen verworfen, die über dem Limit liegen. Für sicherheitsrelevante
Kontoänderungen gilt ein kurzes Fenster, in dem die Anmeldung als frisch gilt;
danach ist eine erneute Bestätigung erforderlich.

| Einstellung | Standard | Bedeutung |
| --- | ---: | --- |
| `SESSION_ABSOLUTE_LIFETIME` | 480 Minuten | Absolute maximale Lebensdauer einer Sitzung. |
| `SESSION_MAX_CONCURRENT_SESSIONS` | 3 | Höchstzahl gleichzeitiger Sitzungen je Konto. |
| `SESSION_REAUTHENTICATION_WINDOW` | 10 Minuten | Zeitfenster für eine frische Anmeldung vor sicherheitsrelevanten Änderungen. |

Alle Werte stehen in Minuten beziehungsweise Sitzungen. Nicht numerische,
negative, null oder über dem Höchstwert liegende Werte werden auf den Standard
zurückgesetzt. Die Höchstwerte betragen 10080 Minuten, 10 Sitzungen und 120
Minuten. Eine Verkürzung der absoluten Lebensdauer führt zu häufigeren
Neuanmeldungen; eine Verlängerung über einen Arbeitstag hinaus sollte nur nach
Risikobewertung erfolgen.

Für die Zählung, Anzeige und den Widerruf einzelner Sitzungen ist
`SESSION_DRIVER=database` erforderlich. Ist `SESSION_CONNECTION` gesetzt, muss
sie dieselbe Datenbankverbindung wie `database.default` verwenden. Mit anderen
Sessiontreibern bleibt die Anwendung nutzbar; die Sitzungsverwaltung bietet
dann nur die aktuelle Sitzung an und weist auf die fehlende Unterstützung hin.

Benutzer:innen sehen ihre Sitzungen unter **Profil → Sicherheit → Aktive
Sitzungen**. Super-Administratoren erreichen die Sitzungen eines anderen
Kontos über dessen Benutzerbearbeitung. Beim Widerruf werden nur Sitzungen der
Datenbank entfernt; bereits ausgestellte API-Tokens bleiben davon unberührt.
Persönliche API-Tokens verwalten Benutzer:innen im Profil unter **Sicherheit →
API-Tokens** über **Tokens verwalten**. Die Tokenverwaltung bleibt unter
`/user/tokens` erreichbar.

Beim Logout entfernt die Anwendung clientseitig alle lokal gespeicherten
Kasualienentwürfe, also die Autosaves unter `autosaves` im `localStorage`-Eintrag
`pfarrplaner` sowie die historischen Beerdigungsentwürfe unter `funerals`.
Andere Einträge des gemeinsamen Speichers, etwa die Einstellung der
Seitenleiste, bleiben erhalten. Ein `Clear-Site-Data`-Header wird bewusst nicht
gesendet: Er würde die gesamte Origin-Speicherung (`storage`) und damit auch
nicht sensible Einstellungen und Legacy-Daten löschen, lässt sich nicht auf
einzelne Schlüssel begrenzen und wird über reines HTTP ohnehin von Browsern
ignoriert. Die gezielte clientseitige Bereinigung ist auch bei HTTP wirksam und
umfasst alle Logout-Wege über den Inertia-Router. Ein Nutzer kann einem
verbleibenden Entwurf nicht ausdrücklich zustimmen; die Aufbewahrung endet
zwingend mit der Abmeldung.

## Zielstruktur und Erstinstallation

Die Betriebsdateien liegen am Repository-Root, der Laravel-Code unter
`src/`. Der Pflichtkern besteht aus PHP-FPM, Caddy, MariaDB, Redis, MinIO,
Horizon, Scheduler und Soketi. Dauerhafte Anwendungsdateien liegen im
MinIO-Bucket; lokale Volumes enthalten nur Laufzeitdaten, Logs und temporäre
Dateien. Die Entwicklungsumgebung verwendet `compose.yaml` mit PHP-FPM, die
Produktion `compose.production.yaml` mit Laravel Octane/Swoole.

Voraussetzungen sind Docker Engine mit Compose Plugin, mindestens 2 CPU-Kerne,
4 GB RAM, ausreichend Speicher für MariaDB, MinIO und Backups, ein DNS-Name
mit TLS sowie ein unabhängiges Backup-Ziel außerhalb des Servers.

```sh
./planer install
```

Für eine Produktionsumgebung wird der Produktionsmodus verwendet. Er fragt die
öffentliche URL oder den Hostnamen ab, setzt `APP_ENV=production` und legt eine
vollständig kommentierte `.env` mit allen verfügbaren Betriebs-, Backup-,
Mail-Relay- und Integrationsvariablen an:

```sh
./planer install
./planer up -d --build
./planer status
```

Die Installation setzt das Compose-Projekt fest auf `pfarrplaner` und
fragt `APP_PROVIDER`, den ersten Administrator, Backup-Ziele und den Mailmodus
ab. Zusätzlich fragt er die optionale Sentry-DSN (`SENTRY_LARAVEL_DSN`) und den
Sentry-Tag (`SENTRY_TAG`) für die Fehlerüberwachung ab. Optional kann
anschließend ein Restic-Backup oder eine Legacy-Installation
übernommen werden. Ohne Datenimport wird ein initialer
`Super-Administrator:in` angelegt. Entwicklung verwendet ausdrücklich
`./planer install --dev` und `./planer dev ...`. Der bisherige Befehl
`./planer bootstrap` bleibt als Alias erhalten.

Bei der Datenübernahme startet der Bootstrap die Produktionsdienste zunächst
selbst. Für ein Backup werden Ziel und Backup-ID abgefragt und der Restore nur
nach der Bestätigung `JA` angewendet. Für eine Legacy-Installation wird zuerst
ein Dry-Run ausgeführt; ein absoluter lokaler Pfad wird direkt gelesen, während
nur `user@host:/absoluter/pfad` SSH verwendet. Wird keine Quelle gewählt,
werden Migrationen, die Rollen über `roles:sync` und der initiale Administrator
eingerichtet.

Die versionierte Rollen- und Berechtigungsstruktur liegt in
`src/config/roles.php`. Nach Änderungen oder bei einer bestehenden Installation
kann der Abgleich zunächst ohne Datenbankänderung geprüft werden:

```sh
./planer artisan roles:sync --dry-run
./planer artisan roles:sync
```

Der Abgleich ist idempotent und löscht unbekannte bestehende Rollen und
Berechtigungen nicht automatisch. Anschließend setzt der Befehl den
Permission-Cache immer über `permission:cache-reset` zurück, auch bei
`--dry-run`, damit nach einem Datenimport keine veralteten Rollen- oder
Berechtigungsdaten im Cache verbleiben.

`./planer install --dev --defaults` ist für automatisierte
Entwicklungsumgebungen geeignet; mit `--defaults` werden synthetische
Produktionsdefaults verwendet. Vor dem öffentlichen Betrieb müssen insbesondere
`APP_URL`, Backup-Ziel, Mail-Relay und `HORIZON_ALLOWED_EMAILS` geprüft werden.
Für YouTube-Livestreams ist zusätzlich die [Google-Integration](#google-und-youtube-integration)
einzurichten. Die kommentierte `.env.example` ist die vollständige Referenz
aller Einstellungen.

### Dienstkonten und Zugangsdaten

Die Produktionsdienste verwenden getrennte Konten mit möglichst geringen
Rechten:

| Dienst | Konto | Rechte |
| --- | --- | --- |
| MariaDB | `DB_USERNAME` für die Anwendung | Rechte auf die Anwendungsdatenbank; Root nur für den Server selbst. |
| MariaDB-Healthcheck | kein Konto | `mariadb-admin ping` prüft nur die Erreichbarkeit, ohne Passwort. |
| MinIO | AWS-Zugangsdaten der Anwendung | Eigenes Dienstkonto mit Rechten ausschließlich auf `AWS_BUCKET`. |
| MinIO-Provisionierung | `MINIO_ROOT_USER` und `MINIO_ROOT_PASSWORD` | Nur für den MinIO-Server und das Initialisieren von Bucket und Dienstkonto. |
| Redis | `REDIS_PASSWORD` | Passwortgeschützter Zugriff aus dem privaten Netz. |
| Soketi | `PUSHER_APP_ID`, `PUSHER_APP_KEY`, `PUSHER_APP_SECRET` | Eigene Broadcasting-App; keine Root-Konten. |

`docker/minio-init/entrypoint.sh` legt beim Start den Bucket an und erzeugt das
Anwendungskonto neu. Die zugehörige Policy erlaubt `s3:*` nur auf den
konfigurierten Bucket und `s3:ListAllMyBuckets`; damit kann ein kompromittierter
Anwendungsprozess weder Root-Rechte noch fremde Buckets erreichen. Das Skript
wird schreibgeschützt eingehängt. Die MinIO-Root-Zugangsdaten stehen nur in
`.env` und in der Umgebung des MinIO-Containers beziehungsweise des
Init-Containers, nicht in der Anwendungsumgebung. Der MinIO-Healthcheck nutzt
weiterhin die Root-Variablen innerhalb des MinIO-Containers, weil das Image
keinen authentifizierungsfreien Probe-Befehl anbietet; diese Werte sind nicht
mit den Anwendungszugangsdaten identisch.

`DB_ROOT_PASSWORD`, `MINIO_ROOT_USER`, `MINIO_ROOT_PASSWORD`,
`AWS_ACCESS_KEY_ID`, `AWS_SECRET_ACCESS_KEY`, `REDIS_PASSWORD` und die Soketi-
Werte erzeugt das Bootstrap zufällig. Die `.env` erhält Modus `600`; Secret-
Dateien werden schreibgeschützt eingehängt und bleiben außerhalb des
Docker-Build-Kontextes. Es gibt weiterhin keine kurzlebigen Tokens oder
Zertifikate und keinen verwalteten Secret-Store; die Rotation erfolgt durch
Ändern der Werte in `.env` und anschließendes Neuerstellen der Container.

Bei einem Update einer bestehenden Installation ist einmalig `./planer install`
auszuführen. Es ergänzt fehlende `MINIO_ROOT_*`-Werte, ohne vorhandene
Anwendungsgeheimnisse zu ersetzen; solange die Variablen fehlen, greift die
Compose-Datei auf die bisherigen AWS-Werte zurück. Vor dem Wechsel der
Root-Zugangsdaten sind Datenbank und MinIO zu sichern und die Sicherung zu
verifizieren. Nach einer Rotation der AWS-Zugangsdaten erzeugt der Init-Container
das Anwendungskonto mit dem neuen Secret; die Anwendung wird erst nach seinem
erfolgreichen Abschluss gestartet.

## Google und YouTube: Integration einrichten

Die Google-Integration wird für das Anlegen und Verwalten von YouTube-
Livestreams benötigt. Die OAuth-Anmeldedaten werden ausschließlich über `.env`
bezogen. Eine Datei `config/client_secret.json` wird nicht angelegt und darf
nicht in das Repository oder in ein Backup der Anwendung übernommen werden.

### 1. Google-Cloud-Projekt vorbereiten

1. Öffnen Sie die [Google Cloud Console](https://console.cloud.google.com/)
   und wählen Sie das Projekt aus, das für Pfarrplaner verwendet werden soll.
   Ein eigenes Projekt für die jeweilige Betreiberorganisation ist empfohlen.
2. Aktivieren Sie die **YouTube Data API v3**.
3. Richten Sie den OAuth-Zustimmungsbildschirm ein. Als Anwendungstyp genügt
   die interne Organisationsanwendung, sofern nur Konten der eigenen
   Organisation verwendet werden; andernfalls ist der von Google verlangte
   externe Veröffentlichungs- und Testprozess zu beachten.
4. Erstellen Sie unter **APIs und Dienste → Anmeldedaten** einen OAuth-
   Client vom Typ **Webanwendung**.
5. Tragen Sie als autorisierte Weiterleitungs-URI exakt folgende Adresse ein:

   ```text
   https://<öffentliche-app-url>/google/auth/city
   ```

   Dabei muss `<öffentliche-app-url>` ohne abschließenden Schrägstrich dem
   Wert von `APP_URL` entsprechen. Tragen Sie zusätzlich die öffentliche
   Basisadresse als autorisierten JavaScript-Ursprung ein:

   ```text
   https://<öffentliche-app-url>
   ```

   Für eine lokale Entwicklung mit der Standardadresse sind das
   `http://localhost:8180/google/auth/city` und
   `http://localhost:8180`.

### 2. Zugangsdaten in `.env` hinterlegen

Übernehmen Sie die Client-ID und das Client-Secret aus der Google Cloud
Console in die `.env` der passenden Umgebung:

```env
APP_URL=https://pfarrplaner.example.org
GOOGLE_APP_CLIENT_ID=<client-id>.apps.googleusercontent.com
GOOGLE_APP_SECRET=<client-secret>
```

`GOOGLE_APP_SECRET` ist ein Zugangsschlüssel und darf nicht in Issues, Logs,
Screenshots oder Versionskontrolle erscheinen. Die Werte werden nicht in
`config/` gespeichert. Nach einer Änderung müssen die Dienste mit der neuen
Umgebung neu erstellt werden:

```sh
./planer up -d --force-recreate app horizon scheduler
```

### 3. YouTube-Konto mit einem Ort verbinden

Die OAuth-Verbindung wird pro Kirchengemeinde beziehungsweise Ort hergestellt
und speichert dort die von Google ausgegebenen Zugriffs- und Erneuerungs-Token.
Melden Sie sich als berechtigte Administratorin oder berechtigter Administrator
an und öffnen Sie die OAuth-Route für den gewünschten Ort:

```text
https://<öffentliche-app-url>/google/auth/city?city=<ORT-ID>&nextStep=/
```

`<ORT-ID>` ist die numerische ID des Ortes. Die Anwendung leitet anschließend
zu Google weiter. Melden Sie sich dort mit dem YouTube-Konto an, das den
betreffenden Kanal und die benötigten Livestream-Berechtigungen verwaltet, und
bestätigen Sie den Zugriff. Nach dem Rücksprung prüft die Anwendung den
OAuth-Callback und speichert die Token in der Ortsdatenbank. Schützen Sie die
Datenbank und `APP_KEY` entsprechend den allgemeinen Sicherheitsvorgaben.

Alternativ öffnen Sie im Gemeinde-Editor in der oberen Aktionsleiste die
Schaltfläche **Mit Google verbinden** beziehungsweise **Google neu verbinden**.
Sie startet denselben OAuth-Vorgang für die bearbeitete Gemeinde und führt nach
der Bestätigung in den Editor zurück. Der Reiter **Streaming** zeigt einen
Status-Hinweis zur Google-Verbindung; können die Streamschlüssel wegen einer
abgelaufenen oder fehlenden Verbindung nicht geladen werden, erscheint dort ein
entsprechender Warnhinweis. Die manuelle URL bleibt für die Ersteinrichtung und
als direkter Zugang verfügbar.

Anschließend öffnen Sie im Ortseditor den Reiter **Streaming** und hinterlegen
die YouTube-Kanaladresse sowie – falls automatische Übertragungen verwendet
werden – den aktiven und passiven Streamschlüssel. Die Streamschlüssel werden
in YouTube Studio erzeugt und niemals in Git oder im Handbuch dokumentiert.

### 4. Einrichtung prüfen

Erstellen Sie testweise einen Gottesdienst mit dem Reiter **Streaming** und
legen Sie einen YouTube-Livestream an. Prüfen Sie außerdem die geplanten
Aufgaben:

```sh
./planer artisan schedule:list
./planer artisan youtube:update
./planer artisan youtube:unpublish
./planer artisan youtube:check
./planer artisan youtube:check <ORT-ID>
```

`youtube:check` prüft die YouTube-Einrichtung ohne Daten zu verändern. Ohne
Argument werden alle Gemeinden mit hinterlegter YouTube-Konfiguration
kontrolliert; mit einer optionalen Orts-ID wird nur dieser Ort geprüft. Die
Ausgabe meldet für jede Gemeinde mit `[OK]`, `[WARN]` und `[FAIL]`, ob die
Google-Zugangsdaten vorhanden sind, der Token-Abruf funktioniert, die
YouTube-API erreichbar ist und ob genau ein unvollständiger Stream auf den
aktiven Streamschlüssel gebunden ist. Mehrere gleichzeitig aktive oder kein
aktiver Stream werden dabei wie im Streaming-Troubleshooter als Problem
gemeldet. Zusätzlich wird geprüft, ob der nächste Gottesdienst dem aktiven
Streamschlüssel zugeordnet ist. Bei aktiviertem Auto-Start/Stop wird
geprüft, ob beide Optionen für diesen Gottesdienst gesetzt sind. Der Exit-Code
ist ungleich null, sobald eine Prüfung fehlschlägt.

Ohne `GOOGLE_APP_CLIENT_ID` oder `GOOGLE_APP_SECRET` werden die YouTube-
Aufgaben kontrolliert übersprungen. Ein Fehler `client_secret.json does not
exist` weist auf ein veraltetes Image oder einen nicht aktualisierten Dienst
hin; prüfen Sie dann die Variablen in `.env`, `APP_URL` und die
`--force-recreate`-Ausführung. Ein Fehler `redirect_uri_mismatch` bedeutet,
dass die URI in der Google Cloud Console nicht exakt mit
`APP_URL/google/auth/city` übereinstimmt.

Wenn `SENTRY_LARAVEL_DSN` gesetzt ist, benötigen App-, Horizon- und
Scheduler-Container ausgehenden HTTPS-Zugriff auf den konfigurierten
Sentry-Host (normalerweise TCP 443). Die Produktions-Compose-Datei bindet
diese Container dafür zusätzlich an ein nicht internes Egress-Netzwerk; die
fachlichen Backend- und Mail-Netzwerke bleiben intern. Nach einer Änderung an
der Compose-Konfiguration müssen die betroffenen Dienste neu erstellt werden:

```sh
./planer up -d --force-recreate app horizon scheduler
```

Ein fehlender Egress-Pfad verhindert das Senden von Sentry-Ereignissen auch
dann, wenn DSN und Sentry-Tag korrekt in `.env` gesetzt sind.

Im Produktionsmodus setzt das Bootstrap `OCTANE_HTTPS=false`, weil Pfarrplaner
typischerweise hinter einem externen TLS-Reverse-Proxy betrieben wird. Der
Reverse Proxy terminiert TLS; die interne Verbindung zwischen Proxy, Caddy und
Octane bleibt HTTP. Wenn die konkrete Topologie eine direkte HTTPS-Verbindung
bis zu Octane benötigt, muss `OCTANE_HTTPS=true` ausdrücklich in `.env` gesetzt
werden. Für mehrere Instanzen auf einem Server fragt das
Bootstrap den Docker-Projektnamen ab; er muss pro Instanz eindeutig sein. Der
Default ist `pfarrplaner`.

Für die Weitergabe des extern beendeten HTTPS bleibt `TRUST_PROXY` in der
Beispielumgebung aus Kompatibilitätsgründen erhalten. Ein `*` wird von der
Anwendung jedoch nicht mehr als Vertrauen aller Proxies ausgewertet: Die
Middleware übernimmt nur konkrete IP-Adressen oder CIDR-Blöcke. Die eigentliche
Konfiguration steht in `TRUSTED_PROXIES` und umfasst standardmäßig lokale
Adressen sowie die privaten Netzbereiche, in denen die internen Proxy-Dienste
laufen. Tragen Sie dort die tatsächlichen Adressen beziehungsweise Netze Ihres
Reverse Proxies ein und entfernen Sie alle nicht benötigten Bereiche, damit
ein Client `X-Forwarded-For` nicht für IP-basierte Limits missbrauchen kann.
Ein vom Client gesetzter RFC-7239-Header `Forwarded` wird verworfen; der
produktive Caddy entfernt ihn zusätzlich vor der Weitergabe an die Anwendung.
Signierte öffentliche Links (zum Beispiel Dimissoriale, Dienstanfrage,
Opfererfassung und Streaming-Troubleshooter) werden aus Schema, Host und Pfad
der jeweiligen Anfrage gebildet. Achten Sie deshalb darauf, dass der
vorgeschaltete Proxy `X-Forwarded-Proto`, `X-Forwarded-Host` und
`X-Forwarded-Port` passend weiterreicht und seine Adresse in
`TRUSTED_PROXIES` enthalten ist; sonst können Links hinter dem Proxy mit
falschem Schema oder Host erzeugt werden und bei der Prüfung abgelehnt werden.

Der Horizon-Zugang wird über `HORIZON_ALLOWED_EMAILS` gesteuert. Die Variable
enthält eine komma-separierte Liste gültiger Benutzer-E-Mail-Adressen:

```env
HORIZON_ALLOWED_EMAILS=admin@example.org,office@example.org
```

Leerzeichen werden entfernt und die Prüfung ist unabhängig von Groß- und
Kleinschreibung. Eine leere Liste gewährt in Produktionsumgebungen niemandem
Zugriff auf `/horizon`.

`.env` wird nur angelegt, wenn sie fehlt, und niemals ohne interaktive
Bestätigung verändert. Bei einer vorhandenen `.env` ist die Standardantwort auf
die Fortsetzungsfrage Nein. Nach der Bestätigung werden vorhandene Werte als
Eingabe-Defaults verwendet; unbekannte Werte bleiben erhalten. Domain-Werte und
Sicherheitsgeheimnisse werden zusätzlich jeweils separat zur Ersetzung bestätigt.
Die Installation erzeugt beim ersten Anlegen zufällige Werte für `APP_KEY`,
`DATABASE_KEY`, `TOKEN_SALT`, die MariaDB-/Redis-Passwörter, den MinIO-
Secret-Schlüssel und die Soketi-Schlüssel. Externe Zugangsdaten wie Mail-,
Stripe- oder andere Provider-Geheimnisse werden nicht automatisch gesetzt.
Backup-Ziele und Backup-Geheimnisse stehen ausschließlich in `backup.yaml`.
Produktion verlangt `APP_ENV=production`.

```sh
./planer dev up -d
./planer dev artisan migrate
./planer dev status
```

## Sichere Tests und Objektspeicher

```sh
./planer dev test
./planer dev test tests/Feature/ExampleTest.php
./planer dev test --filter=test_index_loads
./planer artisan <befehl>
```

Ein optionaler Datei- oder Verzeichnispfad begrenzt den PHPUnit-Lauf auf diese
Tests. `--filter` wird zusätzlich an PHPUnit weitergereicht und kann nach
Testname oder regulärem Ausdruck auswählen, zum Beispiel:
`./planer dev test tests/Feature/ExampleTest.php --filter=test_index_loads`.
`./planer dev test` erzwingt SQLite im Speicher und verwendet einen isolierten
Array-Cache. `TestCommand` ruft für alle in der Projekt-`.env` vorkommenden
Schlüsselnamen `Env::getRepository()->clear()` auf. Da Laravels Repository
immutable ist, werden nur zuvor aus der `.env` geladene Werte entfernt;
extern gesetzte gleichnamige Variablen bleiben erhalten. Wirksam wird die
Testisolation deshalb durch die explizit an den PHPUnit-Kindprozess
übergebenen Werte `APP_ENV=testing`, `DB_CONNECTION=sqlite` und
`DB_DATABASE=:memory:` sowie die `force="true"`-Einträge in `phpunit.xml`;
dadurch bleiben auch extern gesetzte Entwicklungsdatenbankwerte wirkungslos.
So schreibt PHPUnit keine Berechtigungs- oder Rollendaten in den gemeinsamen
Redis-Cache der Entwicklungsumgebung; sonst könnten Testläufe die
Spatie-Permission-IDs der lokalen Datenbank überschreiben und trotz gültiger
Rollen unerwartete 403-Antworten auslösen.
`./planer dev architecture:check` führt die Architekturtests mit derselben
Isolation aus.
`./planer dev test:mariadb` führt zusätzlich ausgewählte Featuretests in einer
eigenen MariaDB-Testumgebung aus. Der Befehl verwendet einen separaten
Compose-Projektnamen, feste Testzugangsdaten und den Datenbanknamen
`pfarrplaner_mariadb_test`; er liest keine `.env`-Datei und entfernt alle
Testcontainer und Volumes nach dem Lauf. Nur diese streng begrenzte
MariaDB-Testumgebung erhält ihre Datenbankwerte an PHPUnit weiter; ein
eigener Umgebungstest (`tests/MariaDb/MariaDbTestEnvironmentTest.php`)
schlägt fehl, falls der Lauf fälschlich SQLite statt MariaDB verwendet.
`./planer dev migration:test` prüft Migrationskonventionen und die vollständige
Migrationskette auf einer frischen SQLite-Testdatenbank. Zusätzlich testet der
Befehl das Upgrade vom letzten veröffentlichten Stand `v2026.22.4`: Die
archivierten Release-Migrationen werden anhand eines SHA-256-Manifests geprüft,
auf einer separaten SQLite-Testdatenbank ausgeführt und mit den aktuellen
Migrationen fortgesetzt. Der Test bestätigt den Erhalt vorhandener Stadt-,
Gemeinde-, Pool- und Benutzerdaten, die deterministische Bereinigung doppelter
Legacy-Pivots, die Übernahme historischer FQCN-Morph-Typen in stabile Aliasse,
die neu angelegten Unique-Indizes und das Vorhandensein zentraler neuer
Tabellen. Alle Datenbanken sind isolierte Testdateien; der Befehl läuft als
Pull-Request-Gate.
`./planer dev artisan test` wird mit einer Warnung blockiert; auch
`./planer dev exec app php artisan test` wird ohne Ausführung blockiert.
Für beide Fälle ist `./planer dev test` zu verwenden.
`./planer dev fresh` benötigt zusätzlich `--force`.

`./planer dev octane:check` prüft die Anwendungsebene des Long-Running-
Servers: Konfigurationsvertrag (Swoole, Trust-Proxies als String), State-Reset-
Listener, statische Anwendungsobjekte, Benutzer-/Mandantenisolation und der
Austausch des Request-Bindings zwischen aufeinanderfolgenden Requests.
`./planer dev octane:integration:check` ergänzt einen echten Swoole-Worker in
einem isolierten Compose-Projekt mit eigener Datenbank und ohne Host-Ports;
geprüft werden wechselnde Requests zweier Benutzer, der Speichertrend und ein
Worker-Neustart. Die betrieblichen Shell-Regressionstests für Octane und
Trust-Proxies bleiben bestehen.

`./planer dev documents:check` validiert generierte Dokumente: DOCX-, XLSX-
und PPTX-Dateien werden auf XML-Wohlgeformtheit, Pflichtbestandteile,
Relationships und Content-Types geprüft; ICS-Exporte werden auf Zeitzonen und
Wiederholungsregeln validiert; PDF-Reports werden über ihr HTML-Rendering und
eine eingecheckte, normalisierte Visuelle Referenz geprüft. Auch dieser Lauf
benötigt keine externen Dienste und keine Produktionsdaten.

`./planer dev test:e2e` startet eine isolierte Instanz mit eigener Datenbank
und Soketi und führt die Playwright-Suite einschließlich der axe-core-
Barrierefreiheitsanalyse aus. `./planer dev deployment:smoke <URL>` prüft nach
einem Deployment Health, Anmeldeseite und eine geschützte Ansicht; die
Basis-URL kommt aus der Umgebung, es gibt keinen festen Port.

`./planer dev migration:test` prüft die Migrationskette in isolierten Schritten:
Statisch werden Dateinamen, eindeutige Zeitstempel und das Vorhandensein von
`up()` und `down()` geprüft; fachlich werden zentrale Tabellen nach einer
Neuinstallation und der Erhalt vorhandener Daten sowie die Bereinigung und
Morph-Alias-Migration beim Upgrade vom Release `v2026.22.4` geprüft. Außerdem
werden die dokumentierten vorwärtsgerichteten Migrationen geprüft, die einen
Rollback ablehnen. Die zusätzlichen Schema-, Legacy-Pivot- und Morph-Tests
laufen im Rahmen von `./planer dev test:mariadb` auch gegen die isolierte
MariaDB-Paritätsumgebung.
Bekannte Altlasten (zwei historische Dateinamen und zwei doppelte Zeitstempel)
sind im Test ausdrücklich begründet. Die Prüfung läuft ausschließlich gegen
isolierte SQLite-Testdatenbanken und berührt keine Dev- oder Produktionsdatenbank.

Zusätzlich bricht die gemeinsame PHPUnit-Basis direkte Testaufrufe ab, wenn
`APP_ENV`, `DB_CONNECTION` oder die isolierte Testdatenbank nicht korrekt
gesetzt sind. Dadurch kann `RefreshDatabase` keine Dev- oder Produktionsdaten
mehr erreichen.

### Soketi- und Realtime-Prüfung

Die App verwendet intern `soketi:6001`; in der Entwicklung verwendet der
Browser den in `SOKETI_PORT` veröffentlichten Host-Port. In Produktion gibt es
keinen Soketi-Hostport: Der Caddy übernimmt unter `/app/*` den
WebSocket-Handshake und leitet ihn intern an `soketi:6001` weiter. Der Browser
verbindet sich daher mit `wss://<Host aus APP_URL>/app/<App-Key>`; der
Browserport ist 443 und lässt sich nur über `PUSHER_CLIENT_PORT` überschreiben.
Das Frontend erzwingt `wss`, sobald die Seite über HTTPS geladen wurde, selbst
wenn die Serverkonfiguration noch `http` meldet. Der interne Serverversand
bleibt bei `PUSHER_HOST`, `PUSHER_PORT` und `PUSHER_SCHEME`; er läuft im
privaten Backend-Netzwerk und benötigt dort kein TLS. Der vorgeschaltete
Reverse Proxy muss den öffentlichen Host-Header unverändert an den Caddy
weitergeben, damit die Origin-Prüfung greift.

Der Handshake ist auf die dokumentierten App- und Frontend-Origins beschränkt.
`SOKETI_ALLOWED_ORIGINS` nimmt eine kommaseparierte Liste exakter
Browser-Origins im Format `https://host[:port]` auf und ist in Produktion
zwingend. Das Soketi-Entrypoint lehnt leere Listen, `*` und Platzhalter-Hosts
ab; ein stiller Fallback auf eine Wildcard existiert nicht. Zusätzlich prüft
der produktive Caddy bei `/app/*`, dass der `Origin`-Header genau
`https://<Host>` der angefragten App entspricht. Fremde Origins erhalten HTTP
403. Die Entwicklungsvorgabe ist `http://localhost:8180`; bei abweichender
`APP_URL` ist `SOKETI_ALLOWED_ORIGINS` entsprechend zu setzen. Im
Entwicklungsmodus bleibt der Soketi-Hostport veröffentlicht und die
Caddy-Prüfung greift dort nicht; in Produktion darf kein Soketi-Hostport
geöffnet werden.

App-ID, Key und Secret müssen in Laravel und im Soketi-Container identisch sein. Produktionsupdates starten
Soketi vor App und Workern und warten auf den TCP-Gesundheitscheck. App und
Worker werden erst anschließend gestartet; sie verwenden den internen Namen
`soketi` im privaten Backend-Netzwerk. Der Caddy wartet zusätzlich auf den
Soketi-Gesundheitscheck, damit die WebSocket-Route nicht vor dem Dienst
startet. Die Prüfung darf keine
Produktionsdatenbank verwenden:

```sh
./planer dev status
./planer dev npm run test:soketi
```

Der Test verbindet einen Pusher-kompatiblen WebSocket-Client, veröffentlicht
ein signiertes Testereignis über die Soketi-HTTP-API und prüft den empfangenen
Payload. Bei Änderungen an `.env` sind App und Soketi neu zu erstellen:

```sh
./planer dev up -d --force-recreate app soketi vite
./planer dev npm run test:soketi
```

Keys und Secrets dürfen weder in Logs noch in Testausgaben erscheinen.
Die statische Prüfung `bash docker/soketi/check-allowed-origins.sh` kontrolliert
die Origin-Liste, die Ablehnung von Wildcards, die Caddy-Origin-Prüfung und den
sicheren Browserport. Sie verändert keine Dateien und ergänzt die
Compose-Validierung mit `docker compose config -q`.

### Große Datei-Uploads

Der gemeinsame Uploader verarbeitet Bildbearbeitung und Variantenbildung im
Browser. Dateien unterhalb der Schwelle werden direkt als Multipart-Upload
gesendet; größere Dateien verwenden resumierbare Upload-Sessions. Die
Standardwerte sind 10 MiB Schwelle, 5 MiB Chunk-Größe und 60 Minuten
Session-Gültigkeit. Zusätzlich gelten folgende serverseitig durchgesetzte
Grenzen:

| Grenze | Standard | Umweltvariable |
| --- | ---: | --- |
| Maximale Größe je Upload-Sitzung | 100 MiB | `ATTACHMENT_UPLOAD_MAX_SIZE` |
| Nutzerkontingent für aktive Uploads | 500 MiB | `ATTACHMENT_UPLOAD_USER_QUOTA` |
| Entpackte Gesamtgröße eines Archivs | 256 MiB | `ATTACHMENT_ARCHIVE_MAX_UNCOMPRESSED_SIZE` |
| Dateianzahl in einem Archiv | 1000 | `ATTACHMENT_ARCHIVE_MAX_FILES` |
| Kompressionsverhältnis entpackt/komprimiert | 1000:1 | `ATTACHMENT_ARCHIVE_MAX_COMPRESSION_RATIO` |

Das Nutzerkontingent gilt für die Summe der noch nicht abgeschlossenen,
nicht abgelaufenen Sitzungen einer Benutzerin oder eines Benutzers jeweils
einschließlich des neuen Uploads. Abgeschlossene oder abgelaufene Sitzungen
zählen nicht hinein. Die Archivgrenzen werden beim Entpacken von IDML-Paketen
und bei der Inhaltsprüfung hochgeladener ZIP-Archive vor der Verarbeitung
geprüft, damit präparierte Archive Speicher und Laufzeit nicht erschöpfen.

```env
ATTACHMENT_UPLOAD_THRESHOLD=10485760
ATTACHMENT_UPLOAD_CHUNK_SIZE=5242880
ATTACHMENT_UPLOAD_EXPIRY_MINUTES=60
ATTACHMENT_UPLOAD_MAX_SIZE=104857600
ATTACHMENT_UPLOAD_USER_QUOTA=524288000
ATTACHMENT_ARCHIVE_MAX_UNCOMPRESSED_SIZE=268435456
ATTACHMENT_ARCHIVE_MAX_FILES=1000
ATTACHMENT_ARCHIVE_MAX_COMPRESSION_RATIO=1000
```

Alle Werte stehen in Bytes, die Dateianzahl als ganze Zahl und das
Kompressionsverhältnis als Faktor. Zu niedrig gesetzte Grenzen führen dazu,
dass sonst gültige Uploads oder Pakete abgelehnt werden; eine Erhöhung über
die genannten Standards hinaus sollte nur nach Prüfung des verfügbaren
Speichers und der Laufzeitbudgets erfolgen.

Das mitgelieferte Container-Image setzt `upload_max_filesize=100M`,
`post_max_size=110M` und `memory_limit=256M` für PHP-FPM und PHP-CLI. Damit
decken die PHP-Grenzen die dokumentierte maximale Anhanggröße ab; ohne diese
Einstellung bricht ein direkter Multipart-Upload bereits oberhalb der
PHP-Standardgrenze von 2 MiB ab und in der Warteschlange erscheint eine
Verbindungsfehlermeldung. Bei einem eigenen PHP-Betrieb müssen diese Werte
entsprechend gesetzt werden. Ebenfalls zu prüfen sind Zeitlimits und
Body-Größenlimits eines vorgeschalteten Reverse Proxys: Bricht dieser die
Verbindung ab, zeigt der Uploader „Die Verbindung zum Server wurde
unterbrochen" und bietet einen erneuten Versuch an.

#### Erlaubte Dateitypen

Für die resumierbaren Uploads des gemeinsamen Uploaders gilt: Die Endung eines
Anhangs muss auf der Positivliste in `src/config/attachments.php` stehen. Der vom Browser übermittelte MIME-Typ
muss zu dieser Endung passen; wird er nicht übermittelt, prüft der Server beim
Abschluss den tatsächlichen Inhalt. Diese Inhaltsprüfung gilt immer, auch bei
passendem MIME-Typ.

| Endungen | Zugelassene MIME-Typen | Inhaltsprüfung |
| --- | --- | --- |
| `jpg`, `jpeg` | `image/jpeg` | JPEG-Signatur |
| `png` | `image/png` | PNG-Signatur |
| `gif` | `image/gif` | GIF-Signatur |
| `webp` | `image/webp` | RIFF/WebP-Signatur |
| `bmp` | `image/bmp`, `image/x-ms-bmp` | BMP-Signatur |
| `pdf` | `application/pdf` | PDF-Kennung |
| `doc`, `xls`, `ppt` | `application/msword`, `application/vnd.ms-excel`, `application/vnd.ms-powerpoint` | OLE2-Dokumentsignatur |
| `docx`, `xlsx`, `pptx` | die jeweiligen OpenXML-MIME-Typen | lesbares ZIP mit `word/document.xml`, `xl/workbook.xml` beziehungsweise `ppt/presentation.xml` |
| `odt`, `ods`, `odp` | die jeweiligen ODF-MIME-Typen | lesbares ZIP mit passendem `mimetype`-Eintrag |
| `txt`, `csv` | `text/plain`, `text/csv`, `application/csv` | reiner Text ohne NUL-Bytes, Skript- oder HTML-Anfang |
| `zip` | `application/zip`, `application/x-zip-compressed` | lesbares ZIP innerhalb der Archivgrenzen |
| `idml` | `application/zip`, `application/vnd.adobe.indesign-idml-package` | lesbares ZIP mit `designmap.xml` innerhalb der Archivgrenzen |

Nicht erlaubt sind ausführbare und aktive Formate, insbesondere `php`,
`phtml`, `phar`, `exe`, `bat`, `cmd`, `sh`, `ps1`, `js`, `html`, `htm`, `svg`,
`jar` und `jsp`. Auch gefährliche Doppelendungen wie `gottesdienst.php.jpg`
oder `bild.jpg.exe` werden abgelehnt, wenn die letzte Endung scheinbar
erlaubt ist. Archive dürfen keine Pfadtraversal-Einträge und keine
ausführbaren Dateien enthalten.

Ein Upload mit unzulässiger Endung, falschem MIME-Typ oder nicht passendem
Inhalt wird mit einer Fehlermeldung abgelehnt und nicht gespeichert. Bei
bereits laufenden Sitzungen erfolgt die Inhaltsprüfung beim Abschluss.

Die Formatprüfung ist auf resumierbare Upload-Sessions begrenzt. Dateien
unterhalb der Schwelle werden über den klassischen Multipart-Pfad der
jeweiligen Fachmodule übernommen und durchlaufen sie nicht. Sie ist außerdem
keine Antivirenprüfung: Sie erkennt keine infizierten Dateien mit ansonsten
erlaubtem Format; dafür ist ein gesonderter Virenscan erforderlich.

Temporäre Chunks liegen im konfigurierten Laravel-Storage und damit in der
Pfarrplaner-Installation im verbindlichen MinIO-Objektspeicher. Der Scheduler
bereinigt abgelaufene Upload-Sessions stündlich. Bei Änderungen an Storage-
oder Compose-Konfigurationen sind die üblichen Backup- und
`--force-recreate`-Prüfungen anzuwenden; temporäre Upload-Chunks dürfen nicht
als dauerhafte Anhangsdaten behandelt werden.

`FILESYSTEM_DRIVER=s3` und `AWS_ENDPOINT` zeigen auf den Live-MinIO-Bucket.
Die Compose-Dateien beziehen den MinIO-Server als community-gepflegten,
öffentlichen Build von `ghcr.io/coollabsio`; die offiziellen MinIO-Community-
Images sind nicht mehr anonym aus Docker Hub oder Quay beziehbar. Ein eigener
Initialisierungsdienst bringt `mc` zusammen mit einer Shell mit, wartet auf den
S3-Endpunkt und legt den Bucket an. Erst danach starten App, Horizon und
Scheduler. Für produktive Umgebungen sollten die verwendeten Image-Tags nach
der Prüfung zusätzlich auf freigegebene Digests fixiert werden.
Backups verwenden eigene Restic-Repositories. Ein lokales Repository ist für
Entwicklung geeignet; Produktion muss ein unabhängiges SFTP-Repository
aktivieren.

Bei der Übernahme werden mindestens `storage/app`, `storage/inbox`, öffentliche
Upload-Verzeichnisse und alle datenbankreferenzierten Dateien geprüft.
Schlüssel werden nicht umbenannt. Cache, Sessions, Logs und temporäre
PDF-Dateien werden nicht als langlebige Objekte übernommen.

### FTP-Inbox für Scanner

Die Compose-Umgebungen enthalten den Dienst `ftp` als Eingang für Scanner und
andere Ablagequellen. Der Dienst schreibt in das persistente Volume
`ftp_inbox`; die App sieht denselben Inhalt unter
`/var/www/html/storage/inbox`. Die Laravel-Inbox-API übernimmt daraus nur PDF-,
JPG-, JPEG- und PNG-Dateien. Dauerhafte Anhänge werden anschließend wie bisher
im MinIO-Bucket gespeichert.

`./planer install` fragt den FTP-Benutzernamen, die Passivadresse, den
FTP-Port, den passiven Portbereich und – verdeckt – das FTP-Passwort ab. Der
Passivbereich muss aus dem Scanner-Netz erreichbar sein. Die Werte stehen in
`.env` und dürfen nicht in Tickets oder Git übernommen werden. Für
automatisierte lokale Einrichtungen erzeugt `./planer install --defaults` ein
zufälliges Passwort; für Produktion muss die Passivadresse anschließend auf
die tatsächlich erreichbare Serveradresse geprüft werden.

Die Inbox ist ein Eingang und kein Ersatz für MinIO. Noch nicht verarbeitete
Dateien werden nicht in den MinIO-/Restic-Satz aufgenommen; vor dem Löschen
des `ftp_inbox`-Volumes müssen sie verarbeitet oder separat gesichert werden.

### Schutz von Protokolldateien

Der App-Entrypoint setzt beim Start Eigentümer und Gruppe aller Verzeichnisse
unter `src/storage/`, `src/bootstrap/cache/` und `backups/` auf `www-data`.
Die Rechte lauten `u+rwX,g+rwX,o-rwx`: Benutzer und Gruppe dürfen lesen und
schreiben, alle anderen Benutzer des Containers haben keinen Zugriff.
`src/storage/logs/query.log` erhält ausdrücklich Modus `660`. Optional
geschriebene Tageslogs (`DAILY_LOGS=true`) und der CSRF-419-Kanal verwenden
ebenfalls Modus `0660` statt `0664`. Die alten, weltweiten Rechte
(`a+rwX` beziehungsweise `666`) sind damit entfernt; Schreibzugriff hat nur
noch die `www-data`-Gruppe.

Dateilogs sind weiterhin nicht über HTTP erreichbar: Der Caddy gibt nur
`public/` statisch frei, nicht `src/storage/`. Lesen und Prüfen erfolgt über
`./planer logs app`, `./planer logs horizon` und `./planer logs scheduler`
beziehungsweise über `docker compose exec` im jeweiligen Container. Die Dateien
werden nicht unveränderbar gespiegelt; ein kompromittierter Prozess mit
Zugriff auf die `www-data`-Gruppe kann sie weiterhin verändern. Für forensische
Zwecke sind deshalb die Container-Logs und, sofern konfiguriert, die
Sentry-/GlitchTip-Übertragung außerhalb des Containers maßgeblich. Änderungen an
diesen Rechten erfordern einen Neustart der betroffenen Container, damit der
Entrypoint sie erneut setzt.

## Lokale Docker-Artefakte nach Builds und Produktionsupdates

`scripts/build-production.sh` bereinigt nach jedem Produktionsbuild den
Docker-BuildKit-Cache und nicht mehr referenzierte Images. Zusätzlich bleiben
lokal nur das aktuelle Release-Tag des Pfarrplaner-Produktionsimages sowie die
aktuellen lokalen und veröffentlichten Image-Namen erhalten. Ältere Releases
bleiben im konfigurierten Docker-Registry-Repository verfügbar und werden nicht
aus der Registry gelöscht. Docker-Volumes, Container anderer Projekte und
Pfarrplaner-Laufzeitdaten werden von dieser Bereinigung nicht verändert.

`scripts/update-production.sh` führt dieselbe Bereinigung nach einem
erfolgreichen Healthcheck aus und behält dabei das gerade aktualisierte
Release-Tag. Scheitert das Update vor dem Healthcheck, bleiben die bisherigen
lokalen Release-Images als Rückfallpunkt erhalten. Scheitert die Bereinigung,
meldet der Update-Befehl einen Fehler; die bereits gestartete neue Version
bleibt aktiv und die Bereinigung kann mit demselben Skript erneut ausgeführt
werden.

Der GitHub-Actions-Produktionsworkflow aktualisiert den Root-Checkout des Hosts
vor Backup und Update mit `git pull --ff-only`. Dadurch verwendet das Update
den aktuellen Betriebs- und Bereinigungscode aus `main`; bei lokalen
Änderungen, die den Fast-Forward verhindern, bricht der Rollout vor dem Backup
und der Aktualisierung ab.

Die Bereinigung läuft auch nach einem fehlgeschlagenen Build oder Push. Der
ursprüngliche Fehlercode bleibt dabei erhalten; falls das neue Image nicht
entstanden ist, bleibt das zuletzt vorhandene Release-Tag als lokaler
Rückfallpunkt erhalten.

## Backups und Restore

`./planer backup create` startet einen kurzlebigen Backup-Container. Wenn die
App läuft, sperrt der Root-Befehl während der lokalen Erfassung den HTTP- und
API-Zugriff über den Laravel-Wartungsmodus. Horizon und Scheduler werden nur
dann angehalten, wenn sie vorher liefen; MariaDB und MinIO bleiben verfügbar.
Nach der lokalen Erfassung wird die App wieder freigegeben und die zuvor
laufenden Worker werden gestartet, während der Backup-Container den Restic-
Upload fortsetzt. Die Erfassung erstellt eine MariaDB-Sicherung und exportiert
den Live-MinIO-Bucket, legt beides mit Deployment-Konfiguration und
`manifest.json` in einem geschützten Staging-Verzeichnis ab und lädt denselben
unveränderlichen Satz in jedes aktivierte Restic-Repository. Restic verschlüsselt
und versioniert die Snapshots; AWS S3 ist kein Backup-Backend.

Ein bereits vor dem Backup aktivierter Laravel-Wartungsmodus bleibt bestehen.
Bei einem Fehler oder Abbruch stellt die Aufräumlogik den zuvor aktiven
Wartungs- und Dienstzustand soweit möglich wieder her. Wenn App, Horizon oder
Scheduler vorher nicht liefen, werden sie nicht ungefragt gestartet.
Der App-Healthcheck kann während dieser Wartungsphase erwartungsgemäß
fehlschlagen; der Container wird deshalb nicht heruntergefahren.

Der aktuelle MinIO-Export sichert Objektinhalt, Schlüssel und Größeninventar.
MinIO-Versionenhistorie, Tags und Bucket-Metadaten werden nicht als eigene
Historie reproduziert; falls die produktive Bucket-Konfiguration diese benötigt,
muss vor dem Restore ein entsprechendes MinIO-Wiederherstellungsverfahren
ergänzt werden.

Die Aufbewahrung wird separat ausgeführt: 14 tägliche, 8 wöchentliche und 12
monatliche Snapshots sind der Standard. `create` löscht niemals alte Backups.

```sh
./planer backup targets
./planer backup create
./planer backup list
./planer backup status
./planer backup verify
./planer backup prune
./planer backup check
./planer backup init
./planer backup restore 20261012T030000Z --target offsite
./planer backup create
```

`./planer backup status` schreibt `backups/status.json` in das bereits mit dem
App-Container geteilte Backup-Volume. Die Datei enthält je Ziel Name, Typ,
Aktivierung, Pflichtstatus, ein maskiertes Ziel, die Erreichbarkeit sowie die
vorhandenen Snapshots mit Zeit und Backup-ID. Zugangsdaten, Restic-Passwörter
und SSH-Schlüssel werden nicht exportiert. Die Datei wird zusätzlich nach
`create`, `init`, `prune` und `verify` automatisch aktualisiert. Administrator:innen
sehen die Übersicht im Startbildschirm-Reiter „Backups“; ohne Statusdatei bleibt
dort der Hinweis auf die Kommandozeile sichtbar. „Gesund“ bedeutet in dieser
Übersicht nur, dass das Ziel erreichbar ist und mindestens einen Snapshot
enthält; eine vollständige Integritätsprüfung führt `./planer backup verify`
durch. Der Pfad der Statusdatei lässt sich über `BACKUP_STATUS_DIRECTORY` und
`BACKUP_STATUS_FILE` in der App-Umgebung abweichen; im Regelbetrieb sind die
Voreinstellungen ausreichend.

`./planer backup init` prüft vor der Initialisierung jedes aktivierten Ziels,
ob dort bereits ein Restic-Repository liegt. In diesem Fall wird das Ziel nur
nach der ausdrücklichen Bestätigung `j` oder `ja` (alternativ `y` oder `yes`)
geleert und neu initialisiert. Die Voreinstellung ist „Nein“; Enter oder eine
andere Eingabe bricht die Ersetzung ab. Vorhandene Backup-Daten werden dabei
nicht verändert. Das gilt auch für SFTP-Ziele.

Die interaktiven Ja/Nein-Fragen im Bootstrap zeigen den Standard in Groß- bzw.
Kleinschreibung: `[J/n]` bedeutet, dass Enter „Ja“ auswählt, `[j/N]` bedeutet,
dass Enter „Nein“ auswählt. Ungültige Eingaben werden erneut abgefragt.

`restore` schreibt standardmäßig in ein separates Verzeichnis. Ein Anwenden auf
eine laufende Installation ist erst mit `--apply --yes`, einer vorherigen
Sicherheitskopie und quieszierten Diensten zulässig. Die Wiederherstellung
benötigt nur ein einzelnes Offsite-Repository und niemals alte Spatie-Archive.
`backup.yaml`, Restic-Passwörter und SSH-Dateien müssen für einen Notfall
zusätzlich außerhalb des Systems verwahrt werden.
SSH-Schlüssel oder eine SFTP-Passwortdatei sowie `known_hosts` werden aus dem
projektbezogenen `secrets/`-Verzeichnis nach `/run/secrets/` eingehängt; sie
müssen auf dem Host dem Backup-Benutzer gehören und dürfen nicht gruppen- oder
weltweit lesbar sein. Bei Passwort-Anmeldung verwaltet der Backup-Dienst das
Passwort über einen temporären `SSH_ASKPASS`-Wrapper; es gehört weder in die
SFTP-URL noch in `backup.yaml`.

Für Cron reichen Docker Compose, eine POSIX-Shell und der Projektzugriff auf dem
Host; Restic, `mariadb-dump`, `mc`, SSH und der YAML-Parser befinden sich im
Backup-Image. Die CLI übernimmt die Sperre, daher darf Cron keine zweite
`flock`-Sperre verwenden.

## Aktualisierung mit kurzer Unterbrechung

```sh
./planer backup create
./planer update --backup-confirmed
```

Das Update verhindert parallele Ausrollungen, prüft `APP_ENV=production`, holt
das veröffentlichte Produktionsimage vor dem Umschalten, startet für die
Migrationen die abhängigen Dienste und führt sie mit diesem Image aus. Danach
gleicht es Rollen und Berechtigungen mit `src/config/roles.php` ab, bevor es
öffentliche Assets aktualisiert, App/Worker/Scheduler ersetzt und auf
Gesundheitschecks wartet. `--ref <tag>` verwendet den passenden
veröffentlichten Image-Tag.
Ohne `--ref` holt `update` den aktuellen Branch zuvor mit
`git pull --ff-only`; lokale nicht-committete Änderungen oder nicht
automatisch vorwärts auflösbare Branches brechen das Update sicher ab.
`--build` erstellt stattdessen ausdrücklich ein lokales Produktionsimage; mit
`./planer build --ref <tag|commit>` kann dafür auch ein Commit gebaut werden.

Ist `MAIL_POSTFIX_ENABLED=true` gesetzt, aktiviert `./planer update` automatisch
das Compose-Profil `mail` und startet den internen Postfix-Dienst zusammen mit
App, Horizon und Scheduler. Dadurch bleibt `MAIL_HOST=postfix` nach dem Update
auflösbar. Bei einem externen SMTP-Server bleibt das Profil deaktiviert.

Migrationen müssen expand-and-contract-kompatibel sein: erst neue Strukturen
hinzufügen, dann die Anwendung ausrollen, alte Strukturen erst später
entfernen. Nicht kompatible Änderungen erhalten eine geplante kurze
Wartungszeit. Das vorherige Release bleibt in der Registry als Rollback-
Grundlage verfügbar und wird bei Bedarf erneut lokal gezogen.

Die Migration `2026_12_01_000000_add_unique_constraint_to_city_service`
bereinigt vor dem Unique-Index identische Duplikate in `city_service`. Je
Gemeinde-/Gottesdienstpaar bleibt der Eintrag mit der kleinsten ID erhalten;
die verknüpfte Gemeinde und der Gottesdienst werden nicht verändert. Wie bei
jeder Schemaänderung sind vor einem Produktivupdate ein verifiziertes Backup
und für einen Rollback das vorherige Image vorzuhalten.

### Legacy-Pivots, Morph-Typen und Schema-Härtung

Die Migrationen `2026_12_31_070000_add_unique_constraints_to_legacy_pivots`,
`2026_12_31_120000_migrate_legacy_morph_types` und
`2026_12_31_130000_enforce_legacy_schema_integrity` härten die historisch
gewachsenen Zuordnungstabellen und polymorphen Bezüge ab. Bestehende
Migrationen werden dabei nicht verändert; alle Schritte sind ergänzende
Vorwärtsmigrationen.

- Die Pivot-Bereinigung entfernt doppelte Zuordnungen deterministisch und
  behält je fachlichem Schlüssel den Eintrag mit der kleinsten ID. Sie betrifft
  `city_user`, `parish_user`, `pool_user`, `city_pool`,
  `calendar_connection_city`, `absence_user`, `replacement_user`,
  `service_service_group`, `service_tag`, `service_user`, `user_approver`,
  `user_home`, `user_scopes`, `user_user`, `song_songbook`, `subscriptions`,
  `user_settings` und die bereits eindeutigen Tabellen `city_service`,
  `team_user` und `pool_user_visibility`. Doppelte Zuordnungen werden je
  Schlüssel auf eine Zeile reduziert; gültige fachliche Zuordnungen bleiben
  erhalten.
- Vor dem Anlegen fehlender Fremdschlüssel werden ausschließlich verwaiste
  Zeilen ohne zugehörigen Elterndatensatz entfernt. Ergänzt werden
  kaskadierende Fremdschlüssel für `absence_user`, `approvals`,
  `comments.user_id`, `song_songbook`, `user_user`,
  `calendar_connection_entries.service_id`, `ad_channels.city_id`,
  `liturgy_blocks.service_id` und `liturgy_items.liturgy_block_id`. Die
  Integritätsmigration `2026_12_31_130000_enforce_legacy_schema_integrity`
  protokolliert die Anzahl bereinigter Duplikate, entfernter Waisen und
  ergänzter Fremdschlüssel im Anwendungslog unter
  `Legacy-Schema-Härtung abgeschlossen`. Die ältere Pivot-Migration
  `2026_12_31_070000_add_unique_constraints_to_legacy_pivots` liefert ihre
  Zählung über `LegacyPivotConstraintService::apply()` an den Aufrufer zurück,
  schreibt aber kein eigenes Log. Die Integritätsmigration vermerkt die von ihr
  ergänzten Constraints in der internen Hilfstabelle
  `legacy_integrity_constraints`, damit ein Rollback nur diese eigenen
  Ergänzungen entfernt und vorhandene Alt-Constraints erhält.
- Die Morph-Migration überführt historische FQCN-Werte in
  `attachments.attachable_type`, `comments.commentable_type` und
  `attachment_upload_sessions.attachable_type` in die stabilen Aliasse
  `service`, `absence`, `baptism`, `funeral` und `wedding`. Unbekannte Typen
  bleiben unverändert. Die Anwendung liest weiterhin sowohl Aliasse als auch
  FQCN-Werte und schreibt neue Zuordnungen mit dem Alias. Zusätzlich entstehen
  benannte Lookup-Indizes für die polymorphen Abfragen. Beim Soft-Delete eines
  Service oder einer Kasualie bleiben Kommentare erhalten; beim Force-Delete
  entfernt die Anwendung zugehörige Kommentare einschließlich historischer
  FQCN-Zuordnungen.

Vor einem Produktivupdate sind wie bei jeder Schemaänderung ein verifiziertes
Backup von Datenbank und MinIO sowie das vorherige Anwendungsimage vorzuhalten:

```sh
./planer backup create
./planer backup verify
./planer update --backup-confirmed
```

Die Morph-Migration besitzt einen reversiblen `down()`-Pfad, der Alias-Werte
wieder als FQCN schreibt und ausschließlich die von ihr benannten Lookup-Indizes
entfernt. Die Integritätsmigration entfernt bei einem Rollback über ihre
Markierungstabelle nur die selbst ergänzten Unique-Indizes und benannten
Fremdschlüssel und lässt bereits vorhandene Alt-Constraints unverändert.
Bereits bereinigte Duplikate und verwaiste Zeilen können jedoch nicht aus dem
Schema rekonstruiert werden; für einen vollständigen Rückbau sind deshalb das
vorherige Image und das verifizierte Backup gemeinsam wiederherzustellen. Nach dem Update empfiehlt sich eine Kontrolle der
Migrationsbilanz im Anwendungslog und der übliche Abgleich mit
`./planer artisan roles:sync --dry-run`.

### Poolbezogene Sichtbarkeit der Pfarrer:innen

Die Migration `2026_11_27_000000_create_pool_user_visibility_table` ergänzt die
Pivot-Tabelle `pool_user_visibility`. Sie enthält ausschließlich die
ausdrücklichen Sichtbarkeitszuweisungen von Benutzerkonten zu Pools. Bestehende
Poolmitgliedschaften in `pool_user` werden nicht verändert. Die Migration wird
wie alle Anwendungsmigrationen beim normalen Update ausgeführt:

```sh
./planer backup create
./planer backup verify
./planer update --backup-confirmed
```

Nach dem Update muss die Rolle bzw. Berechtigung mit dem üblichen Abgleich
geprüft werden:

```sh
./planer artisan roles:sync --dry-run
./planer artisan roles:sync
```

Die Rücknahme der Migration entfernt nur die ausdrücklichen
Sichtbarkeitszuweisungen; die normale Poolmitgliedschaft bleibt fachlich
unverändert. Vor einem produktiven Rollback sind trotzdem das vorherige Image
und ein verifiziertes Datenbankbackup gemeinsam zu verwenden, weil die ältere
Anwendung die neue Tabelle nicht kennt. Nach einer Rücknahme müssen die
Sichtbarkeitszuweisungen bei einem erneuten Vorwärtsupdate erneut geprüft und
gegebenenfalls wieder eingerichtet werden.

### Kalender-Read-Model und Webkalender

Der interne Webkalender liest seine Monatsdaten über das zentrale
Calendar-Read-Model. Änderungen an Gottesdiensten, Abwesenheiten und Kasualien
werden über Modellbeobachter automatisch nachprojiziert; die Automatik lässt
sich bei Bedarf mit `CALENDAR_AUTO_PROJECT=false` deaktivieren. Nach einem
Update einer bestehenden Installation kann der Bestand einmalig synchronisiert
werden:

```sh
./planer artisan calendar:rebuild
./planer artisan calendar:verify
```

Die Befehle sind idempotent; `calendar:verify` prüft ohne Schreibzugriff, ob
Projektion und Quelldaten übereinstimmen.

### Terminserien, Ferienregeln und rollierender Horizont

Wiederkehrende Gottesdienste werden aus der fachlichen `rrule`, dauerhaften
Serienausnahmen und den lokalen Ferien-/Feiertagsregeln materialisiert. Der
rollierende Horizont ist über `CALENDAR_RECURRENCE_HORIZON_MONTHS` (Standard
60 Monate), `CALENDAR_RECURRENCE_PAST_MONTHS` (Standard 24 Monate) und
`CALENDAR_RECURRENCE_MAX_OCCURRENCES` (Standard 5000) konfigurierbar. Der
tägliche Scheduler-Befehl `./planer artisan calendar:recurrence:refresh`
erweitert die Vorkommen idempotent in den neuen Horizont, ohne dauerhafte
Ausnahmen zu verlieren.

Lokale Ferien- und Feiertagsdaten werden versioniert aus einer JSON-Datei
eingelesen:

```sh
./planer artisan calendar:holidays:import pfad/zu/ferien.json
```

Die Datei enthält `source` sowie `states` je Bundesland und Jahr mit den
Listen `school` (`name`, `starts_on`, `ends_on`) und `public` (`name`, `date`).
Der Import ersetzt die betroffenen Jahrgänge, setzt den Abdeckungsnachweis und
erneuert anschließend Serien- und Kalenderprojektion. Solange für ein
Bundesland/Jahr die Abdeckung fehlt, weisen Vorschau und UI darauf hin und
begrenzen unsichere Serien-Exporte auf einen endlichen Horizont.

#### Upgrade: manuelle Alt-Ausschlüsse übernehmen

Die Migration `2027_01_02_000000_backfill_legacy_recurrence_exceptions`
überführt beim regulären `./planer update` beziehungsweise `migrate`
automatisch soweit rekonstruierbar manuelle Einzelausschlüsse, die vor der
Serienmigration durch direktes Löschen eines Vorkommens entstanden sind, in
dauerhafte Absagen (`service_recurrence_exceptions`, Art `cancel`). Vorher
erzeugte Serien-Updates konnten solche Löschungen bereits überschreiben;
diese Fälle sowie Lücken außerhalb des damaligen Materialisierungshorizonts
lassen sich nicht mehr zuverlässig erkennen und werden bewusst nicht
erfunden. Aus demselben Grund werden mehrteilige Serien mit aktivierten
Ferien- oder Feiertagsausschlüssen, ungültigen Bestandszeilen, ohne
verbleibende Vergleichszeilen oder mit weniger als zwei vorhandenen
Vorkommen übersprungen. Einzelne Dienste ohne Wiederholung (`rrule = ''`)
beziehungsweise Serien mit genau einem erwarteten Vorkommen werden dagegen
bei fehlenden Vorkommenszeilen und ohne bestehende Ausnahme als Absage
rekonstruiert. Bestehende Ausnahmen bleiben unverändert, vorhandene
Vorkommen und Gottesdienste werden nicht gelöscht.

Der Lauf ist idempotent und kann vor oder nach dem Update geprüft werden:

```sh
./planer artisan calendar:recurrence:backfill-legacy --dry-run
./planer artisan calendar:recurrence:backfill-legacy
```

Nach dem Update werden Projektion und materialisierte Vorkommen wie üblich
über `./planer artisan calendar:rebuild` und
`./planer artisan calendar:recurrence:refresh` aktualisiert. Rekonstruierte
Absagen erscheinen dadurch in Projektion, ICS und CalDAV als dauerhafte
Ausnahmen und werden durch spätere Serien- oder Ferienaktualisierungen nicht
wiederhergestellt.

Die Migration ist vorwärtsgerichtet. Ein automatischer Rollback über
`migrate:rollback` wird abgelehnt, weil rekonstruierte Absagen nicht sicher
von inzwischen neu angelegten Ausnahmen getrennt werden könnten. Für einen
vollständigen Rückfall sind das vorherige Release-Image und das vor dem
Update erstellte, verifizierte Datenbankbackup über das dokumentierte
Restore-Verfahren zu verwenden; rekonstruierte Ausnahmen dürfen nicht manuell
aus der Datenbank entfernt werden.

### Entfernung des veralteten Day-Modells

Die Migration `2026_12_31_110000_drop_legacy_days` entfernt die seit Langem
durch `services.date` abgelöste Tabelle `days`, deren Pivottabelle `city_day`
sowie die Spalte `services.day_id`. Bestehende Gottesdienste werden nicht
verändert; Datum und Uhrzeit liegen ausschließlich in `services.date` und
`services.time`. Vor einem Produktivupdate gelten die üblichen Backup- und
Rollback-Regeln mit vorherigem Image und verifiziertem Datenbankbackup.

### Fachliche Historie der Abwesenheits-Workflows

Die Migration `2026_12_31_100000_create_domain_history_entries_table` legt die
unveränderliche Tabelle `domain_history_entries` für fachliche Entscheidungen
und Statuswechsel an. Bestehende Datensätze bleiben unverändert; neue
Statuswechsel von Abwesenheiten werden automatisch protokolliert. Vor einem
Produktivupdate gelten die üblichen Backup- und Rollback-Regeln.

### Nativer CalDAV-Dienst und Sync-Snapshots

Mit dem nativen CalDAV-Dienst entfällt die SabreDAV-Abhängigkeit;
`sabre/vobject` bleibt als direkte Composer-Abhängigkeit erhalten. Die
Migration `2026_12_31_090000_create_calendar_dav_sync_snapshots_table` legt
`calendar_dav_sync_snapshots` für inkrementelle CalDAV-Sync-Tokens an. Bestehende
Kalenderverbindungen, Kalender-URLs, Objekt-URIs, UIDs und Tokens bleiben gültig.
Clients, die noch einen alten Sabre-Sync-Token senden, erhalten HTTP 403 mit
`valid-sync-token` und führen einmalig eine Vollsynchronisation durch; dadurch
entstehen keine doppelten Termine. Abgelaufene Snapshots werden bei neuen
Sync-Anfragen bereinigt, und die Aktivierung erfordert keine manuelle
Datenmigration.

Wie bei jeder Schemaänderung sind vor einem Produktivupdate ein verifiziertes
Backup und für einen Rollback das vorherige Image vorzuhalten:

```sh
./planer backup create
./planer backup verify
./planer update --backup-confirmed
```

### API-Token sicher migrieren

Die Migration `2026_11_22_000001_hash_legacy_user_api_tokens` ersetzt bisherige
Klartextwerte in `users.api_token` durch SHA-256-Werte. Bereits gehashte Werte
bleiben unverändert. Der Authentifizierungsweg akzeptiert weiterhin den
ursprünglichen Tokenwert, sodass bestehende Integrationen und Kalenderlinks
beim Update keinen Tokenwechsel benötigen. Die Migration ist absichtlich
vorwärtsgerichtet: Ein Rollback der Anwendung allein stellt Klartextwerte nicht
wieder her. Für einen vollständigen Rollback sind das verifizierte Backup und
das vorherige Image gemeinsam wiederherzustellen.

`./planer update` führt die Datenmigration im normalen Ablauf aus. Vor einem
Produktionsupdate sind Datenbank und MinIO zu sichern und die Sicherung zu
verifizieren.

#### Rotation auf persönliche Sanctum-Tokens

Der Legacy-Guard bleibt aus Gründen der Abwärtskompatibilität zunächst aktiv.
Beim ersten Bearer-Header-Login mit `users.api_token` erzeugt die Anwendung ein
persönliches Sanctum-Token namens `API-Token` und liefert es genau einmal im
Antwort-Header `X-Rotated-Api-Token` im Klartext. Der alte Wert funktioniert
während der Gnadenfrist weiter und wird danach abgelehnt; das neue Token ist
ab der Rotation gültig. Die Rotation wird nicht über einen Query-Parameter
ausgelöst, weil dort Zugangsdaten in Logs landen würden.

Für den Betreiber sind folgende Schritte verbindlich:

1. Vor dem Update ein verifiziertes Backup von Datenbank und MinIO erstellen:
   `./planer backup create` und `./planer backup verify`.
2. Das Release mit `./planer update --backup-confirmed` ausrollen. Eine
   Datenbankschema-Änderung ist für die Rotation nicht erforderlich.
3. In `.env` die Gnadenfrist festlegen. Der Standard
   `API_TOKEN_ROTATION_GRACE_MINUTES=10080` entspricht sieben Tagen. Kürzere
   Fenster erhöhen das Risiko, dass noch nicht umgestellte Clients brechen.
4. Externe Clients auf das Bearer-Token aus dem Rotations-Header umstellen.
   DAV-Clients, die keine Antwort-Header verarbeiten können, benötigen vor
   Ablauf der Frist ein allgemeines persönliches Wildcard-Token. Dieses kann im
   Tokenbereich des Profils (**Sicherheit → Tokens verwalten**) ausdrücklich
   über den Verwendungszweck **Allgemeines API-Token (Wildcard)** angelegt
   werden; GraphQL-Lesetokens mit ausgewählten Scopes werden für API-, DAV-
   und ICS-Pfade abgelehnt.
5. Nach Ablauf der Frist prüfen, dass der Legacy-Wert mit HTTP 401 abgelehnt
   wird und allgemeine persönliche Tokens weiterhin funktionieren. Erst danach
   darf `users.api_token` als dauerhaft nicht mehr genutzte Spalte betrachtet
   werden.

`API_TOKEN_ROTATION_ENABLED=false` deaktiviert die automatische Rotation und
hält den Legacy-Guard unverändert aktiv. Diese Einstellung ist nur für ein
kontrolliertes Übergangsfenster gedacht und kein dauerhafter Zielzustand.
Ein Rollback besteht aus dem vorherigen Image plus verifiziertem
Datenbank-Restore; ein Image-Rollback allein stellt die zwischenzeitlich
ausgestellten persönlichen Tokens nicht zurück.

#### CalDAV und iCalendar-Feeds im Betrieb

CalDAV-Clients melden sich unter `/dav/` per HTTP Basic mit der E-Mail-Adresse
des offiziellen Kalenderkontos und einem allgemeinen persönlichen
Sanctum-Token (Wildcard) als Passwort an. Kontopasswörter werden nicht
akzeptiert. Bestehende Legacy-Tokens bleiben bis zum Ablauf der Gnadenfrist
gemäß den Regeln der Tokenrotation gültig. Persönliche GraphQL-Lesetokens mit
ausgewählten Scopes werden an `/dav/` abgelehnt.
iCalendar-Feeds enthalten ihren eigenen Token direkt im Link.

Kalenderfeed-Tokens mit der Fähigkeit `calendar:feed` sind ausschließlich für
die ICS-Links unter `/ical/...` bestimmt; an `/dav/` werden sie wie ein
ungültiges Zugangsdatum mit HTTP 401 abgelehnt. Persönliche GraphQL-Lesetokens
werden auch an ICS-Links abgelehnt. Die DAV-Antworten kündigen mit
`DAV: 1, calendar-access, sync-collection` ausschließlich die implementierte
Read-only-Teilmenge an. Kalender-Collections liefern ein stabiles,
URI-förmiges `DAV:sync-token`; Clients können dieses aus einem `PROPFIND`
übernehmen und anschließend direkt in `sync-collection` verwenden. Alte
Sabre-Sync-Tokens bleiben ungültig und lösen mit HTTP 403 `valid-sync-token`
eine einmalige Vollsynchronisation aus. Die XML-Schutzgrenzen stehen in
`config/caldav.php` (`max_xml_bytes`, `max_xml_nodes`, `max_xml_depth`,
`max_multiget`, `auth_rate_limit`).

Für den vorgeschalteten Reverse Proxy gilt:

- Der `Authorization`-Header muss unverändert bis zur Anwendung
  durchgereicht werden; Header-Whitelists oder Rewrite-Regeln dürfen ihn nicht
  entfernen.
- Auf `/dav/*` und `/.well-known/caldav` darf keine zusätzliche konkurrierende
  `basic_auth`-Regel im Proxy liegen. Eine solche Regel würde das von
  CalDAV-Clients gesendete E-Mail-plus-Token-Paar abweisen oder doppelt
  abfragen, bevor die Anwendung ihre eigene Prüfung mit `Basic realm="… DAV"`
  ausführen kann.
- DAV-Anfragen erhalten keine Web-Sitzung und keine Session- oder
  XSRF-Cookies. Die Anwendung identifiziert jeden Request ausschließlich über
  die DAV-Basic-Zugangsdaten; das gilt auch unter Octane/Swoole mit
  langlebigen Workern.
- Nach einem Update prüft ein Smoke-Test mit einem normalen persönlichen
  Testtoken, dass `PROPFIND` auf `/dav/` und den eigenen Kalender HTTP 207 mit
  DAV-XML liefert, `GET` eines Termins HTTP 200 mit `text/calendar` liefert und
  ungültige Zugangsdaten HTTP 401 mit `WWW-Authenticate` erhalten. Echte
  Zugangsdaten und personenbezogene Daten gehören nicht in Tickets, Logs oder
  Testartefakte.

Die Anwendung liefert für DAV-Anfragen Status, Header und XML-/iCalendar-Body
über eine explizite Symfony/Laravel-Response aus, sodass weder Octane/Swoole
noch klassisches PHP-FPM direkte SAPI-Ausgaben von SabreDAV erhalten.

Für die DAV-Eintragserzeugung werden die benötigten Eloquent-Relationen
(Gottesdienste inklusive Teilnehmergruppen, Orte und Riten-Beziehungen)
gebündelt geladen. Pro Termin entstehen keine zusätzlichen Teilnehmerabfragen
mehr. Antwortet ein `PROPFIND` oder `REPORT` dennoch nach etwa 30 Sekunden mit
HTTP 408 und leerem Body, hat Octane den Request wegen seines Zeitlimits
beendet. Standard sind 30 Sekunden; bei sehr großen Kalendern oder langsam
antwortender Datenbank kann der Wert in `.env` über
`OCTANE_MAX_EXECUTION_TIME` erhöht und der Anwendungsdienst neu erstellt werden
(beispielsweise `./planer up -d --force-recreate app`). Höhere Werte binden
Worker länger, deshalb vorher Datenbanklast, Logs und Kalendergröße prüfen.

#### Allgemeine Ratenbegrenzung für Web- und API-Endpunkte

Zusätzlich zu den bereits vorhandenen Limits für Anmeldung, Passkeys,
E-Mail-Links, CSP-Reports und Extranet-Zugriffe begrenzt die Anwendung
Anmelde-, Opfer-, Anmeldeformular- und API-Endpunkte. Die Standardwerte sind
60 Anfragen pro Minute und IP für Anmeldung, Opfererfassung und
Anmeldeformular, 600 für lesende API-Anfragen und 120 für schreibende
API-Anfragen. Der Health-Check `/api/health` ist ausgenommen.

Die Limits werden zur Laufzeit gelesen und sind ohne erneute Migration über
`.env` anpassbar: `ANTI_AUTOMATION_ENABLED`, `LOGIN_RATE_LIMIT`,
`OFFERING_RATE_LIMIT`, `REGISTRATION_RATE_LIMIT`, `API_READ_RATE_LIMIT` und
`API_WRITE_RATE_LIMIT`. Nach Änderungen an `.env` den Anwendungsspeicher
entsprechend dem dokumentierten Updateablauf neu aufbauen beziehungsweise die
Container neu starten. Ein Wert unter eins deaktiviert die jeweilige
Kategorie; `ANTI_AUTOMATION_ENABLED=false` schaltet alle neuen Limits ab.

Bei Überschreitung antwortet die Anwendung mit HTTP 429 und den Headern
`Retry-After`, `X-RateLimit-Limit`, `X-RateLimit-Remaining` und
`X-RateLimit-Reset`. Für den Betrieb bedeutet das: Externe Integrationen
müssen 429-Antworten beachten und nach `Retry-After` erneut versuchen.
Weil die Zählung je Quell-IP erfolgt, ist eine korrekt gesetzte
`TRUST_PROXY`-Konfiguration Voraussetzung; bei `TRUST_PROXY=*` kann ein Client
den IP-basierten Zähler beeinflussen. Die betroffenen Werte stehen im
Technikhandbuch unter [API-Authentifizierung](../manual/technikhandbuch/api-authentifizierung.md).

### Elektronische Opferunterschriften und revisionssichere Opferurkunden

Die Migration `2026_11_27_000002_add_electronic_offering_settlements` ergänzt
die stadtbezogene Option für elektronische Unterschriften sowie die Tabellen
`offering_settlements` und `offering_settlement_corrections`. Die Option wird
im Stadt-Editor aktiviert. Ist sie aktiv, muss die öffentliche Opfererfassung
für jede eingetragene Opferzähler:in eine Unterschrift als PNG übermitteln.

Nach erfolgreicher Übermittlung archiviert die Anwendung die signierten Bilder,
den normalisierten Abrechnungssnapshot, ein signiertes Manifest und die PDF-
Opferurkunde im konfigurierten privaten Standardspeicher (in Produktion
MinIO). Die Dateien werden nicht ersetzt; Integritätsprüfungen vergleichen
die gespeicherten SHA-256-Prüfsummen und die Manifest-Signatur.

Eine bereits finalisierte Abrechnung kann nur über den authentifizierten
Korrektur-Endpunkt mit Begründung geöffnet werden. Dabei wird die vorherige
Beleg-ID mit Benutzerkonto und Grund in `offering_settlement_corrections`
protokolliert. Die neue Eingabe erzeugt anschließend eine eigene Revision.

Vor dem produktiven Aktivieren sind wie bei jeder Schemaänderung ein
verifiziertes Backup und ein Rollback über das vorherige Image vorzubereiten:

```sh
./planer backup create
./planer backup verify
./planer update --backup-confirmed
```

Die bestehende öffentliche Opfererfassung bleibt unverändert, solange die
Option für die Stadt deaktiviert ist. Ohne aktivierte Option wird weiterhin
die bisherige Opferurkunde ohne elektronische Unterschrift erzeugt.

### Migration der Kontoklassifikation und des Sicherheits-Onboardings

Die Migration `2026_11_18_090000_persist_official_user_and_security_onboarding_state` ergänzt `users.is_official_user`, `users.security_onboarding_email_logins` und `users.security_onboarding_last_shown_at`. Bei Bestandskonten wird `is_official_user` auf `true` gesetzt, wenn zuvor ein nichtleerer Legacy-Passwort-Hash vorhanden war. Für alle Konten setzt die Migration `must_change_password` auf `false`. Die bisherigen Hashwerte bleiben in der Datenbank erhalten, werden nach dem Update aber von keinem Anmelde- oder Verwaltungsweg verwendet.

`./planer update` führt die Migration im normalen Updateablauf aus. Vor einem Produktionsupdate sind Datenbank und MinIO zu sichern und die Sicherung zu verifizieren:

```sh
./planer backup create
./planer backup verify
./planer update --backup-confirmed
```

Prüfen Sie nach dem Update die Anwendungs- und Datenbankgesundheit und testen Sie den E-Mail-Link-Login sowie die Passkey- und TOTP-Einrichtung mit einem dafür vorgesehenen Konto.

Die `down()`-Methode entfernt die drei neuen Spalten. Sie setzt `must_change_password` jedoch nicht auf frühere Einzelwerte zurück und rekonstruiert auch keinen vorherigen Anmeldestatus. Ein vollständiger Rückfall besteht deshalb aus dem vorherigen Anwendungsimage und der vor dem Update erstellten, verifizierten Datenbanksicherung. Führen Sie nicht lediglich `migrate:rollback` aus und starten dann die ältere Anwendung mit dem veränderten Schema. Verwenden Sie das dokumentierte Restore-Verfahren in einer quieszierten Umgebung; `.env`, Datenbank und MinIO dürfen dabei nicht mit Testdaten überschrieben werden.

### Migration der Zwei-Faktor-Spalten

Die Migration `add_two_factor_columns_to_users_table` ergänzt vier nullable
Spalten in der festen Tabelle `users`: das verschlüsselte TOTP-Geheimnis, die
gehashten Recovery-Codes, den Bestätigungszeitpunkt und den Replay-Marker. Die
Migration verwendet absichtlich nicht `TWO_FACTOR_TABLE`; diese Anwendung hat
genau eine authentifizierende Benutzertabelle. Zusätzliche Kontentabellen
benötigen eine eigene, geprüfte Migration.

Vor dem ersten produktiven Lauf sind Datenbank und MinIO zu sichern und die
Sicherung zu verifizieren:

```sh
./planer backup create
./planer backup verify
./planer update --backup-confirmed
```

Die Migration ist vorwärtsgerichtet. `migrate:rollback` verweigert deshalb die
automatische Entfernung der Spalten, damit aktive TOTP-Geheimnisse und
Recovery-Codes nicht versehentlich gelöscht werden. Für einen Rückfall wird
das vorherige Release-Image bei Bedarf aus der Registry gezogen und gestartet;
die verifizierte Datenbanksicherung wird mit dem separaten Restore-Verfahren
in einer quieszierten Umgebung wiederhergestellt;
die vollständige Reihenfolge steht im Abschnitt [Fehlerbehebung und
Rollback](#fehlerbehebung-und-rollback). Ein manuelles `DROP COLUMN` ist kein
zulässiger Rollback.

Die Migration `create_two_factor_login_challenges_table` ergänzt eine
historisch für gehashte und befristete TOTP-E-Mail-Codes verwendete Tabelle.
Der aktive TOTP-E-Mail-Codepfad wurde entfernt. Die Tabelle bleibt für bereits
ausgeführte Migrationen und die Bereinigung alter Datensätze bestehen; neue
Anmeldungen schreiben nicht mehr hinein. Beim Rollback werden ausschließlich
Login-Challenge-Datensätze entfernt, nicht Benutzerkonten oder TOTP-Material.
Die Migration `create_passwordless_login_links_table` speichert stattdessen
gehashte Einmal-Tokens für den passwortlosen E-Mail-Anmeldelink. Beide
Migrationen werden nach Updates wie jede Laravel-Migration über
`./planer update` ausgeführt.

### Migration der administrativen 2FA-Wiederherstellung

Die Migration
`2026_11_16_000001_add_two_factor_recovery_state_and_audit_table` ergänzt den
nullable Marker `users.two_factor_recovery_required_at` und die Tabelle
`two_factor_recovery_audits`. Das Markerfeld sperrt das Zielkonto nach einem
Faktorwiderruf bis zur bestätigten TOTP-Neueinrichtung. Die Audit-Tabelle hält
handelnde und betroffene Benutzer-ID, Supportfall-Referenz, IP-Adresse und
Zeitstempel; sie enthält keine Passwörter, TOTP-Geheimnisse oder
Recovery-Codes. Es gibt absichtlich keine kaskadierenden Fremdschlüssel, damit
Auditzeilen eine Kontolöschung überstehen. Die lokale Demo-Anonymisierung
löscht zugehörige Demo-Auditdaten ausdrücklich.

Die Migration
`2026_11_16_000002_add_two_factor_recovery_attempt_tracking_to_users` ergänzt
den Fehlversuchszähler `users.two_factor_recovery_attempts` und den Zeitstempel
`users.two_factor_recovery_attempted_at`. Beide Werte werden gemeinsam mit der TOTP-Codeprüfung unter einer
Datenbanksperre aktualisiert; damit ist für die Begrenzung kein geteilter Cache
erforderlich.

Beide Migrationen werden beim regulären `./planer update` ausgeführt. Sie sind
vorwärtsgerichtet und verweigern `migrate:rollback`, weil dadurch Recovery-
Marker, Fehlversuchszähler und Audit-Historie verloren gingen. Entfernen Sie
Spalten oder Tabelle nicht manuell. Erstellen und verifizieren Sie vor einem Update ein
Backup der Datenbank und des MinIO-Bestands. Ein erforderlicher Rollback muss
das vorherige Release-Image aus der Registry mit einer verifizierten
Datenbanksicherung im quieszierten Restore-Verfahren kombinieren.

Für die Wiederherstellungsaktion ist zwingend
`SESSION_DRIVER=database` erforderlich. Nur so kann Pfarrplaner aktive
Sitzungen benutzerbezogen widerrufen. Fehlversuche werden mit Zeitstempel am
Super-Admin-Konto gespeichert und unter derselben Datenbanksperre wie die
TOTP-Codeprüfung aktualisiert; dafür ist kein geteilter Cache erforderlich.
Ist `SESSION_CONNECTION` gesetzt, muss
der Verbindungsname derselbe wie `database.default` sein; eine leere Einstellung
verwendet die Standardverbindung. Die Docker-Beispielkonfiguration setzt den
Datenbanktreiber. Die separate `src/.env.example` für den eigenständigen
Laravel-Betrieb verwendet dagegen `file` und muss für diese Funktion angepasst
werden. Der Datei-Cache dieses Beispiels ist dafür unkritisch. Prüfen Sie stets
die wirksame Session-Konfiguration, nicht nur die Beispieldatei. Bei einem
anderen Session-Treiber oder einer abweichenden Session-Datenbank ist die
Recovery-Aktion deaktiviert und darf nicht manuell über Datenbankänderungen
umgangen werden.

### Release erstellen und ausrollen

Bis zur bewussten Freigabe von Pfarrplaner 3 gilt übergangsweise das Schema
`YYYY.MINOR.PATCH`; der erste Release der neuen Produktgeneration ist
ausdrücklich `3.0.0` (`v3.0.0`), danach gilt Semantic Versioning. Ein
Jahreswechsel löst allein keine Versionserhöhung und keinen Release aus; ein
Release entsteht ausschließlich durch einen ausdrücklichen Aufruf des
Release-Prozesses. Auf einem sauberen, aktuellen `main` wird der Release über
den zentralen Einstiegspunkt vorbereitet:

```sh
./planer release
./planer release --dry-run
```

Ab 3.0.0 bestimmt ausschließlich das Release-Skript den Release-Typ anhand der
Conventional Commits seit dem letzten tatsächlich veröffentlichten Release:
`!` im Header oder `BREAKING CHANGE:`/`BREAKING-CHANGE:` im Footer ergeben
Major, `feat:` ergibt Minor, `fix:` und `perf:` ergeben Patch; die höchste
erforderliche Stufe gewinnt. Reine `docs`-, `test`-, `style`-, `ci`-, `chore`-,
`build`- und `refactor`-Commits ohne Breaking Change erzeugen keinen Release.
Manuelle `major`/`minor`/`patch`-Overrides sind entfernt. Der einmalige
Übergang von CalVer auf `3.0.0` ist ausdrücklich auf
`PFARRPLANER_RELEASE_SEMVER_TRANSITION=1 ./planer release` begrenzt und wird
dokumentiert; danach existiert keine dauerhafte Typ-Hintertür. Die
Kalenderjahr-Logik der CalVer-Übergangszeit bleibt unverändert: Bei einem
Release in einem neuen Kalenderjahr (`Europe/Berlin`) wird zuerst die Basis
`YYYY.0.0` gebildet und darauf der automatisch bestimmte Typ angewendet.

`./planer release --dry-run` gibt Typ, Zielversion, Commit-Bereich und Release
Notes ohne Dateisystem-, Git- oder Netzwerk-Schreiboperationen aus. Der
reguläre Befehl erstellt einen Branch `release/VERSION`, aktualisiert
`src/package.json`, die Root-Versionen in `src/package-lock.json` und
`src/CHANGELOG.md` gemeinsam einschließlich historisch korrekter
Vergleichslinks, committet `chore(release): VERSION`, pusht den Branch und
öffnet einen PR nach `main`. Er erstellt und pusht dabei keinen Tag.

Die öffentlichen Schnittstellen für SemVer-Zusagen sind REST-API, CalDAV/iCal,
Integrationen, Im-/Exporte, CLI, Konfiguration sowie Betreiber- und
Upgrade-Schnittstellen. Ein Major-Release ist nur bei inkompatiblen Änderungen
dieser Zusagen vorgesehen; interne Framework-Upgrades allein lösen keinen Major
aus.

Nach erfolgreicher Qualitätsprüfung und Merge des PRs wird `main` lokal
aktualisiert und der Release-Tag veröffentlicht:

```sh
git switch main
git pull --ff-only origin main
./planer release publish
```

`publish` prüft den Merge-PR, dessen erfolgreiche
`Docker-Qualitätsprüfung`, die aktuelle Übereinstimmung mit `origin/main` und
das Fehlen eines gleichnamigen Tags. Danach erstellt und pusht es ausschließlich
den Tag `vVERSION`. Erst dieser Tag-Push startet den GitHub-Actions-Workflow
`Release`. Der Workflow baut und veröffentlicht das Produktionsimage als
`pfarrtools/pfarrplaner:vVERSION` und baut das vollständige Manual einschließlich
Dusk-Screenshot-Tests, statischer Website und PDFs. Anschließend wird die
Website über Rsync veröffentlicht.

Repository-Admins können den Release-Commit und den Tag alternativ mit einem
ausdrücklichen Direktbefehl veröffentlichen:

```sh
./planer release --direct
```

Der Direktweg verlangt, dass der mit `gh` angemeldete Benutzer Admin-Rechte für
das Repository hat. Release-PR-, Publish- und Direktverfahren, Qualitätsgates,
Docker-Tags und Deployment-Pipeline bleiben unverändert; historische Tags
werden nicht umgeschrieben. Er pusht den Release-Commit ohne Force-Push per
Fast-Forward nach `main` und danach den annotierten Versionstag. Der Tag startet
denselben `Release`-Workflow mit denselben Qualitätsgates. Der PR-Weg bleibt
der Standard. Wenn der `main`-Push erfolgreich war, der Tag-Push aber
fehlschlug, veröffentlicht der im Fehler ausgegebene Befehl den bereits lokal
erstellten Tag erneut, zum Beispiel `git push origin v2026.24.1`.

Für den Release-Workflow müssen im GitHub-Repository folgende Werte hinterlegt
sein:

- Secret `DOCKERHUB_USERNAME` und Secret `DOCKERHUB_TOKEN` für die
  Veröffentlichung des Produktionsimages
- Secret `MANUAL_DEPLOY_SSH_KEY` mit dem privaten Deployment-Schlüssel
- Secret `MANUAL_DEPLOY_KNOWN_HOSTS` mit dem geprüften Eintrag für den
  Manual-Host
- Variables `MANUAL_DEPLOY_USER`, `MANUAL_DEPLOY_HOST` und
  `MANUAL_DEPLOY_PATH` für das Rsync-Ziel

Für den optionalen automatischen Produktionsdeploy wird zusätzlich das GitHub
Environment `production` benötigt. Die Produktionsziele werden nicht im
Repository, sondern als Repository- oder Organisationsvariable
`PRODUCTION_HOSTS` gepflegt. Der Wert ist ein JSON-Objekt für die
GitHub-Actions-Matrix, zum Beispiel:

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

Die konkreten Hostnamen und Pfade bleiben Betreiberkonfiguration. Im
Environment `production` werden außerdem folgende Secrets hinterlegt:

- `PRODUCTION_DEPLOY_SSH_KEY` mit dem privaten Ed25519-Schlüssel
- `PRODUCTION_DEPLOY_KNOWN_HOSTS` mit den zuvor geprüften Hostschlüsseln

Ein passendes Schlüsselpaar kann mit `ssh-keygen -t ed25519` erzeugt werden.
Der öffentliche Schlüssel wird auf jedem Zielhost für den Deploy-Benutzer in
`~/.ssh/authorized_keys` hinterlegt. Die Hostschlüssel sind vor dem Eintragen
unabhängig zu verifizieren; `ssh-keyscan` allein ist keine ausreichende
Authentifizierung des Zielhosts. Für das Environment `production` sollten
zusätzlich erforderliche Reviewer konfiguriert werden.

Der Job `deploy-production` läuft erst nach erfolgreichem Image- und
Manual-Job, arbeitet die Matrix seriell ab und beendet den weiteren Rollout
beim ersten Fehler. Jeder Host führt vor dem Update ein Backup aus. Das
Update verwendet den konkreten Release-Tag und niemals implizit `latest`.

Der Workflow läuft für Release-Tags der CalVer-Übergangszeit (`vYYYY.MINOR.PATCH`) und der SemVer-Ära (`vMAJOR.MINOR.PATCH`). Die Build-Metadaten Version, Commit, Releasedatum und Versionsschema werden als unveränderliche Image-Umgebungsvariablen übergeben; die Laufzeitumgebung wird davon getrennt angezeigt. Die Image-Bereinigung erkennt beide Tag-Ären und wählt niemals numerisch den größten gemischten Tag als neuesten.
Schlägt ein Manual- oder Image-Schritt fehl, bleibt der Release-Tag bestehen,
aber die Veröffentlichung muss nach Fehlerbehebung über den Workflow erneut
ausgeführt werden.

`update` zieht zuerst das neue Image, führt danach die Migrationen in einem
separaten Container aus und aktualisiert anschließend Assets, Octane, Horizon
und Scheduler. Ein Tag-Update ist deshalb der empfohlene Produktionsweg.
Für einen lokalen Notfall-Build stehen `./planer build --ref <tag|commit>` und
`./planer update --build` zur Verfügung; diese Wege sind nicht Teil des
regulären Release-Workflows.

## Datenübertragung und Legacy-Migration

```sh
./planer data push user@ziel:/opt/pfarrplaner
./planer data pull user@quelle:/opt/pfarrplaner --source-down

./planer migrate legacy /var/www/pfarrplaner --prod --dry-run
./planer migrate legacy user@altserver:/var/www/pfarrplaner --dev --dry-run
./planer migrate legacy user@altserver:/var/www/pfarrplaner --prod --dry-run
./planer migrate legacy user@altserver:/var/www/pfarrplaner --prod --confirm
./planer migrate legacy user@altserver:/var/www/pfarrplaner --demo --confirm
```

`./planer dev data pull user@quelle:/opt/pfarrplaner` ersetzt die lokale
Entwicklungsdatenbank vollständig, importiert anschließend den Quelldump und
führt danach die Migrationen des lokalen Branches aus. Damit bleiben keine
lokalen Tabellen zurück, die in der Quelle noch nicht existieren. Der Vorgang
überträgt zusätzlich den Live-MinIO-Bucket; Backup-Buckets bleiben unberührt.
Die lokale `.env` wird nicht übernommen oder verändert. `APP_KEY` und
`DATABASE_KEY` müssen daher bereits zu den verschlüsselten Quelldaten passen.
Die Dev-Anwendung ist während des Imports im Wartungsmodus.

Ein absoluter lokaler Pfad wird direkt gelesen; nur ein Pfad mit `user@host:`
verwendet SSH. Ohne Zieloption verwendet der Import weiterhin die Entwicklungsumgebung
(`--dev`). Für einen produktiven Import muss `--prod` ausdrücklich angegeben
werden; dabei wird `compose.production.yaml` verwendet und `APP_ENV=production`
in der Ziel-`.env` verlangt. `--demo` verwendet dieselbe Produktionsumgebung
und führt nach dem Import zusätzlich `php artisan demo:build` aus. Der
Demo-Import konfiguriert SMTP auf den internen Mailpit-Dienst (`mailpit:1025`),
sendet also keine Nachrichten an externe Empfänger. Die Mailpit-Oberfläche ist
unter dem lokal gebundenen `FORWARD_MAILPIT_PORT` erreichbar. Umgekehrt
verhindert der Import, dass `--dev` eine Zielumgebung mit `APP_ENV=production`
verwendet. `--dev`, `--prod` und `--demo` dürfen nicht gemeinsam angegeben
werden. Für `--demo` setzt der Import `DEMO_MODE=true`; dieser explizite
Schalter erlaubt dem DemoBuilder die produktionsgleiche Compose-Umgebung und
verhindert, dass ein fehlender Demo-Preflight als erfolgreicher Import endet.
Bei `--prod` und `--demo` verwendet der Import automatisch das Produktionsimage
des exakten Release-Tags auf `HEAD`. Alternativ kann mit
`PFARRPLANER_IMAGE=pfarrtools/pfarrplaner:vVERSION` ein Image ausdrücklich
vorgegeben werden. Ein ungetaggter Produktionsstand wird für den Import als
lokales Image `pfarrplaner-app:commit-<kurzer-commit>` gebaut; ein veränderliches
Image `:latest` wird nicht automatisch verwendet.

`--database` und `--user` sind optionale Überschreibungen. Standardmäßig liest der
Legacy-Import `DB_DATABASE`, `DB_USERNAME`, `DB_HOST`, `DB_PORT` und
`DB_PASSWORD` aus der entfernten `.env`; als Fallback werden `MYSQL_DATABASE`,
`MYSQL_USER` und `MYSQL_PASSWORD` unterstützt. Die Datei wird als Daten geparst
und niemals als Shell-Code ausgeführt. Vor dem Import wird die echte
Datenbankverbindung getestet. Auf dem Legacy-Server muss dafür `mariadb-dump`
oder `mysqldump` installiert sein.

Befindet sich die alte Datenbank in Docker, erkennt das Skript automatisch den
ersten laufenden Container mit einem MariaDB-/MySQL-Image und führt den Dump
über `docker exec` und den MariaDB-Unix-Socket darin aus. Der in der
Legacy-`.env` konfigurierte Benutzer
und das dort konfigurierte Passwort bleiben maßgeblich; Container-Umgebungs-
variablen werden nicht automatisch als Ersatz verwendet. Ein Fehler `1045
Access denied` bedeutet daher, dass die `.env` nicht zu den tatsächlich
initialisierten Datenbankzugangsdaten passt oder der Benutzer keinen Zugriff
vom gewählten Container-Netzwerk hat.

Für den Verbindungs- und Exporttest verwendet der Legacy-Import zusätzlich
`--no-tablespaces`. Dadurch fordert `mysqldump` beziehungsweise `mariadb-dump`
keine Tablespace-Metadaten an, für die neuere MySQL-/MariaDB-Server das
weitreichende `PROCESS`-Recht verlangen können. Der Legacy-Datenbankbenutzer
benötigt damit weiterhin nur die für den logischen Datenbankdump erforderlichen
Rechte; die Option wird sowohl beim Dry-Run als auch beim späteren Export
verwendet.

Die kryptografische Identität wird ebenfalls aus der Legacy-`.env` gelesen:
`APP_KEY`, `DATABASE_KEY` und `DATABASE_CIPHER` sind erforderlich. Diese drei
Werte werden nach Erstellung des Legacy-Archivs in die lokale Ziel-`.env`
übernommen, weil sonst Laravel-Cookies und verschlüsselte Datenbankfelder nicht
lesbar wären. Die lokalen Zielwerte für `DB_HOST`, `DB_PORT`, `DB_DATABASE`,
`DB_USERNAME`, `DB_PASSWORD`, `APP_URL` und MinIO bleiben unverändert. Vor der
Änderung wird eine Kopie unter `backups/legacy/target-env-<zeitstempel>.env`
angelegt und bei einem Fehler automatisch zurückgespielt.

`data push/pull` übertragen MariaDB per logischem Dump und den Live-MinIO-
Bucket; Backup-Buckets bleiben unberührt. Der Legacy-Import erstellt SQL-/
Dateiarchive mit SHA-256-Prüfsummen. Daten aus `failed_jobs` sowie den
Telescope-Tabellen werden beim Dump bewusst ausgelassen; die Tabellenstrukturen
bleiben erhalten. Dafür erstellt der Import zuerst einen vollständigen
`--no-data`-Dump und hängt anschließend einen reinen Datendump mit
`--no-create-info`, `--skip-triggers` und je einem `--ignore-table` für diese
Tabellen an. Diese zweistufige Strategie ist mit `mysqldump` und
`mariadb-dump` kompatibel; die MariaDB-spezifische Option
`--ignore-table-data` wird nicht vorausgesetzt. Anschließend importiert der
Prozess MariaDB, führt Migrationen aus,
überträgt `storage/app` und `storage/inbox` nach MinIO. Falls vorhanden, wird
der gesamte Ordner `resources/bible` der Legacy-Installation vor dem Start der
Zielanwendung in das persistente Docker-Volume `bible_resources` übernommen.
Laravel liest die Dateien weiterhin über `resource_path('bible')`; App, Horizon
und Scheduler verwenden dabei dasselbe Volume. Das Produktions-App-Image wird
nicht verändert und nicht neu gebaut. Bereits vorhandene lokale Bibeldateien
werden ergänzt oder überschrieben, aber nicht gelöscht. Die alte Installation
bleibt unverändert.

## Optionaler Maildienst

```sh
docker compose -f compose.production.yaml --profile mail up -d postfix
```

Postfix ist send-only und hat keinen veröffentlichten SMTP-Port. App und
Horizon erreichen den Dienst ausschließlich über das private Mail-Netzwerk auf
Port 587; die Anwendung stellt Mails über Horizon asynchron zu. Die vollständige
Konfiguration für direkte MX-Zustellung, Upstream-Relay, DKIM, Queue-Prüfung,
Volumes, Sicherheit und Rollback steht in [`docs/mail.md`](../mail.md).

## Fehlerbehebung und Rollback

Der Produktions-App-Container prüft den tatsächlich registrierten Endpunkt
`/api/health`. Der Endpunkt benötigt den in `APP_URL` konfigurierten Hostnamen,
weil die Produktionsanwendung Anfragen an fremde Hosts ablehnt. Ein direkter
Test auf dem Server muss deshalb den Host-Header mitsenden:

```sh
./planer exec app sh -lc \
  "curl -i -H 'Host: dev.example.org' http://127.0.0.1:8000/api/health"
```

Wenn der Container gesund ist, veröffentlicht der interne Caddy den in
`APP_PORT` konfigurierten lokalen Port. Ein fehlender `web`-Container oder ein
unhealthy `app`-Container verhindert die Port-Veröffentlichung.

```sh
./planer status
./planer logs app
./planer logs web
./planer logs mariadb
```

Bei Fehlern nicht blind `migrate:fresh` ausführen. Gesundheitsstatus und
Migration prüfen, gegebenenfalls das vorige Image starten und anschließend
das getestete Datenbank-/Objektbackup wiederherstellen.

### Passkey-Registrierungsfehler diagnostizieren

Die Einrichtung meldet getrennt Fehler bei Vorbereitung, Gerät/Browser und Serverprüfung. Mit der angezeigten Diagnose-ID lassen sich die Meldungen `Passkey registration client failure` und `Passkey registration server failure` im Anwendungsprotokoll (`./planer logs app`) zuordnen. Protokolliert werden ausschließlich feste Fehlerkategorien und Browser-/Plattformfamilien, Phase, HTTP-Status und Korrelations-ID. Passkey-Requests werden von der Telescope-Aufzeichnung ausgeschlossen. Ohne gültige Sitzung oder Netzwerk kann die Browserdiagnose nicht ankommen.

Prüfen Sie bei Domainfehlern `APP_URL`, `PASSKEYS_RELYING_PARTY_ID` und `PASSKEYS_ALLOWED_ORIGINS` gegen die öffentliche HTTPS-Adresse, einschließlich Port und Reverse-Proxy-Konfiguration. Bei Gerätefehlern sind Bildschirmsperre, Browser und Passkey-Anbieter zu prüfen. Es gibt keine Einschränkung auf USB-/NFC-Schlüssel; auffindbare Passkeys mit PIN/Biometrie bleiben erforderlich. Die Anmeldung per E-Mail bleibt unverändert verfügbar. Weitere Schritte stehen im [Sicherheitskapitel](../manual/administratorhandbuch/sicherheit.md#fehler-bei-der-passkey-einrichtung-zuordnen).

Diese Diagnoseänderung benötigt keine Migration und keine neue Umgebungsvariable. Vor dem Produktiv-Update gelten weiterhin die Backup-Prüfungen dieses Handbuchs. Ein Rollback auf das zuvor verwendete Anwendungsimage benötigt keine Datenbankrücksetzung; vorhandene Passkeys bleiben erhalten.

## Externe GraphQL-API und OAuth 2.0

Die externen Lesezugriffe laufen über `POST /api/graphql/v1` und die
OAuth-Endpunkte unter `/oauth/...`; sie sind von der internen API getrennt und
erfordern ausschließlich Lesescopes. Die Migration
`2027_01_03_000000_create_graphql_oauth_tables` legt die Tabellen für Clients,
Autorisierungscodes, Tokens und Downloadfreigaben an; die Migration
`2027_01_03_000001_add_family_id_to_oauth_access_tokens` ordnet Access-Tokens
derselben Token-Familie wie ihre Refresh-Tokens zu. Diese Tabellen gehören
zur Datenbanksicherung; Secrets und Tokens werden nur gehasht gespeichert.
Persönliche GraphQL-Lesetokens gelten nur für GraphQL und werden auf
bestehenden API-, Extranet-, CalDAV- und ICS-Pfaden abgelehnt; bestehende
Wildcard- und Legacy-Tokens bleiben dort kompatibel. Eine leere Scope-Auswahl
in der Tokenverwaltung ist unzulässig.
Vor der Übernahme sichern Sie Datenbank und MinIO, prüfen die Wiederherstellung
und halten das vorherige Image bereit. Ein Rückfall erfolgt über die
verifizierte Sicherung und das vorherige Image.

Alle Grenzwerte sind optional über Umgebungsvariablen in `.env` konfigurierbar
(Standardwerte in `src/config/graphql.php` und `src/config/oauth.php`):

- `GRAPHQL_MAX_QUERY_DEPTH`, `GRAPHQL_MAX_QUERY_COMPLEXITY`,
  `GRAPHQL_MAX_ALIASES`, `GRAPHQL_MAX_OPERATIONS`,
  `GRAPHQL_MAX_PAYLOAD_BYTES`, `GRAPHQL_MAX_TOKENS`, `GRAPHQL_MAX_ERRORS`,
  `GRAPHQL_MAX_EXECUTION_SECONDS`, `GRAPHQL_RATE_LIMIT_MAX_COST`,
  `GRAPHQL_RATE_LIMIT_WINDOW_SECONDS`,
  `GRAPHQL_RATE_LIMIT_UNAUTHENTICATED_MAX`,
  `GRAPHQL_RATE_LIMIT_INVALID_REQUEST_MAX`
- `GRAPHQL_INTROSPECTION_ENABLED` (Standard `false`)
- `GRAPHQL_DOWNLOAD_TTL_SECONDS` (Standard `300`),
  `GRAPHQL_DOWNLOAD_REQUIRE_HTTPS` (Standard `true`),
  `GRAPHQL_DOWNLOAD_BEARER_ONLY_ALLOWED` (Standard `false`)
- `OAUTH_ACCESS_TOKEN_TTL_SECONDS` (Standard `900`),
  `OAUTH_REFRESH_TOKEN_TTL_SECONDS` (Standard `2592000`),
  `OAUTH_AUTHORIZATION_CODE_TTL_SECONDS` (Standard `300`)

`GRAPHQL_MAX_PAYLOAD_BYTES` begrenzt sowohl den rohen HTTP-Body vor der
JSON-Dekodierung als auch die JSON-kodierten Variablen; Überschreitungen
werden mit HTTP 413 abgelehnt. `GRAPHQL_MAX_ERRORS` begrenzt die Zahl der
Validierungs- und Koerzierungsfehler einer GraphQL-Anfrage. Die beiden Fehlerschwellen
`GRAPHQL_RATE_LIMIT_UNAUTHENTICATED_MAX` und
`GRAPHQL_RATE_LIMIT_INVALID_REQUEST_MAX` begrenzen fehlgeschlagene
Authentifizierungen und strukturell ungültige Anfragen je Zeitfenster, damit
Auditwarnungen nicht unbegrenzt anwachsen. OAuth-Endpunkte lesen Credentials
und Tokenparameter ausschließlich aus Header beziehungsweise Body;
Query-Parameter werden nicht ausgewertet. Die Download-URLs müssen im
Produktivbetrieb über HTTPS erreichbar sein und dürfen nicht in gemeinsam
genutzten Caches oder Logs landen. Die booleschen Download-Optionen akzeptieren
auch übliche Zeichenketten wie `1`, `0`, `true` und `false`; ungültige Werte
fallen auf den sicheren Standard zurück. Downloadfreigaben werden beim
Widerruf der zugehörigen Tokens, Token-Familien oder Clients sowie bei
Kontowiederherstellung, Zurücksetzen, Sperren, Löschen, Zusammenführen und
Rechteänderungen automatisch widerrufen; eine fehlgeschlagene erneute
Berechtigungsprüfung widerruft die konkrete Freigabe dauerhaft. Eine
Kontosperre widerruft GraphQL-Lesetokens, OAuth-Tokens und -Codes,
persönliche OAuth-Clients sowie Downloadfreigaben; DAV-fähige Wildcard- und
Legacy-Tokens bleiben erhalten. Erfolgs-Audits
entstehen erst nach Integritätsprüfung und Streamvorbereitung. Eine Aktivierung
von Introspection oder reinen Bearer-Downloadlinks ist eine bewusste
Sicherheitsentscheidung und sollte nur temporär erfolgen. Die fachliche
Dokumentation steht im Technischen Handbuch unter
[Externe GraphQL-API v1](../manual/technikhandbuch/graphql-api.md).
