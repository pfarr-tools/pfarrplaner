[//]: # (TOC: 11. Fehlersuche)

# Fehlersuche

Bei Störungen lohnt es sich, zuerst den betroffenen Bereich einzugrenzen: Anwendung, Datenbank, Mail, Queue, Browser-Laufzeit oder Webserver.

## Häufige Fehlerbilder

### Login funktioniert nicht

Prüfen Sie:

- stimmt `APP_URL`?
- stimmen Session- und Cookie-Einstellungen?
- funktioniert die Datenbank?
- ist das Benutzerkonto aktiv?

Ein Fehler **419: Seite abgelaufen** bei der Anmeldung deutet oft auf ein
fehlendes Session-Cookie hin. `SESSION_SECURE_COOKIE` darf nur dann `true`
sein, wenn der Browser die Anwendung über HTTPS aufruft. Ist die Variable leer,
richtet sich das Cookie nach dem Schema von `APP_URL`: lokale HTTP-URLs
verwenden kein `Secure`-Cookie, HTTPS-Adressen schon. Nach Änderungen an
`APP_URL` oder der Einstellung leeren Sie den Konfigurationscache mit
`./planer dev artisan optimize:clear` und laden die Loginseite neu.

### Seiten laden, aber Speichern schlägt fehl

Prüfen Sie:

- Anwendungslog
- Datenbankverbindung
- PHP-Fehler
- fehlende Schreibrechte

### Startseite oder Mitwirkenden-Reiter bleibt im Ladezustand

Die Startseite lädt ihre Reiter und die Schnellauswahl ebenso wie den Reiter
**Mitwirkende** im Gottesdiensteditor über getrennte API-Aufrufe. Seit der
Härtung brechen fehlgeschlagene oder zu langsame Aufrufe nach höchstens 15
Sekunden mit einer sichtbaren Fehlermeldung und einer Schaltfläche **Erneut
laden** ab, statt einen dauerhaften Ladeindikator zu hinterlassen. Andere
Reiter und die übrigen Editorfunktionen bleiben dabei nutzbar.

Prüfen Sie bei einer Meldung im Browser-Netzwerkprotokoll ausschließlich
Zeitpunkt, Pfad, HTTP-Status und Antwortzeit der Aufrufe:

- Startseite: `/api/tab/{tab}`, `/api/tab/{tab}/count` und
  `/api/calendar/quick-pick/{datum}`
- Mitwirkende: `/api/people/select` und `/api/ministries/list`

Häufige Ursachen sind eine abgelaufene Sitzung (HTTP 401), ein fehlendes oder
ungültiges CSRF-Cookie (HTTP 419), ein erreichtes Ratenlimit (HTTP 429),
langsame Datenbankabfragen oder überlastete Octane-Worker (Timeouts) sowie
Serverfehler (HTTP 5xx). Ordnen Sie die beobachtete Uhrzeit (Europe/Berlin)
anonymisiert den Container-Logs (`./planer logs app`, `horizon`, Webserver und
Proxy) sowie bei Bedarf dem GlitchTip-Projekt `pfarrplaner` zu. Notieren Sie
dabei keine Namen, E-Mail-Adressen, Sitzungscookies oder Zugangsdaten in
Fehlerberichten. Prüfen Sie anschließend, ob der betroffene Endpunkt mit einem
frischen Ladeversuch wieder antwortet, und suchen Sie bei wiederkehrenden
Fehlern im Anwendungslog nach der passenden Fehlerreferenz.

---

### CalDAV-Synchronisation schlägt fehl

Prüfen Sie bei CalDAV-Problemen (zum Beispiel Outlook CalDav Synchronizer)
zuerst die Zugangsdaten und den vorgeschalteten Proxy:

- Als Benutzername dient die vollständige E-Mail-Adresse des offiziellen
  Kalenderkontos, als Passwort ein **allgemeines persönliches Wildcard-Token**
  beziehungsweise ein gültiges Legacy-Token. Ein normales Kontopasswort, ein
  abgelaufenes Legacy-Token oder ein ausschließlich für GraphQL bestimmtes
  Lesetoken mit ausgewählten Scopes liefert HTTP 401.
- Die URL muss unter `/dav/` liegen; `/.well-known/caldav` leitet auf `/dav/`
  weiter. Ein reines Kalenderfeed-Token mit `calendar:feed` ist nur für
  `/ical/...` gedacht und wird an `/dav/` mit HTTP 401 abgelehnt; ein
  allgemeines persönliches Wildcard-Token verwenden.
- Der Reverse Proxy muss den `Authorization`-Header weiterreichen und darf für
  `/dav/*` keine eigene zusätzliche Basic-Authentifizierung erzwingen. Ein
  fremder Realm wie `restricted` statt `Pfarrplaner DAV` deutet auf eine solche
  Proxy-Regel hin.
- DAV-Antworten setzen keine Session- oder XSRF-Cookies und werden vollständig
  als Laravel-Responses erzeugt. Ein HTML-Login-/Fehlerpaket oder ein
  `LogicException`-Fehler in einer DAV-Antwort deutet auf ein älteres Image oder
  eine vorgeschaltete Proxy-Regel hin; aktualisieren Sie in diesem Fall das
  Image. Schreibmethoden müssen mit HTTP 405 und `Allow`-Header abgelehnt
  werden. Bei HTTP 403 `valid-sync-token` verwirft der Client seinen alten
  Sync-Token und startet eine Vollsynchronisation. `OPTIONS` meldet
  `DAV: 1, calendar-access, sync-collection`; der Kalender liefert im
  `PROPFIND` ein stabiles `DAV:sync-token`. HTTP 507 mit
  `number-of-matches-within-limits` zeigt eine angeforderte
  `sync-collection`-Begrenzung an; ein Client ohne Begrenzung erhält alle
  Änderungen. HTTP 413 bei `PROPFIND`/`REPORT` deutet auf zu große, zu tiefe
  oder zu komplexe XML-Anfragen hin.
- Für den Funktionstest genügt ein `PROPFIND` mit `Depth: 0` auf `/dav/` und
  auf den eigenen Kalenderpfad: Erwartet wird HTTP 207 mit
  `Content-Type: application/xml`, korrekten `href`-Werten und ohne
  `d:error`. Ein `GET` auf eine `.ics`-URI muss HTTP 200 mit `text/calendar`
  und `BEGIN:VCALENDAR` liefern. Verwenden Sie ausschließlich Testkonten und
  Testtoken und protokollieren Sie keine Zugangsdaten.
- Häufige HTTP 429-Antworten bei der CalDAV-Anmeldung stammen vom
  Ratenlimit für ungültige Basic-Zugangsdaten. Prüfen Sie das verwendete
  allgemeine Wildcard- beziehungsweise Legacy-Token, bevor Sie weitere Versuche
  starten.
- Ein HTTP 408 `Request Timeout` mit leerem Body nach rund 30 Sekunden stammt
  vom Octane-Zeitlimit (`max_execution_time`), nicht vom Proxy. Die
  Kalendereintragserzeugung lädt Teilnehmer- und Riten-Relationen seit dem
  zugehörigen Release gebündelt; prüfen Sie, ob das aktuelle Image läuft. Bei
  sehr großen Kalendern oder langsamer Datenbank kann `OCTANE_MAX_EXECUTION_TIME`
  in `.env` erhöht und der Anwendungsdienst neu erstellt werden.
- Für iCalendar-Abonnements unter `/ical/...` gelten dieselben Tokenregeln:
  Ein widerrufenes Token im Tokenbereich sperrt den Feed sofort. Ein
  wiederholter Abruf mit unverändertem Inhalt liefert mit `If-None-Match` den
  ETag erneut und HTTP 304; ein geänderter Termin oder eine geänderte
  Serienausnahme liefert einen neuen ETag.
- Langlaufende Serien, deren Master vor dem Abrufzeitraum beginnt, werden in
  ICS- und CalDAV-Feeds über `includeRecurring` weiter geladen. Fehlt eine
  Serie dennoch, prüfen Sie, ob die Projektion aktuell ist
  (`php artisan calendar:verify`, bei Bedarf `calendar:repair` oder
  `calendar:rebuild`), und ob ein Serienmaster versehentlich ausgeblendet ist.
- Serienausnahmen werden beim Anlegen, Ändern und Löschen automatisch
  reprojiziert und materialisiert. Unveränderte Geschwistervorkommen behalten
  dabei ihre IDs; die Endpunkte zum Löschen oder Ablösen einzelner Vorkommen
  legen nur die dauerhafte Ausnahme an und löschen keine materialisierten
  Zeilen manuell. Das Upgrade füllt `occurences.recurrence_key` für
  Bestandszeilen nach; nicht rekonstruierbare Altzeilen erhalten
  `legacy-<id>` und werden bei einem passenden Abgleich über ihr
  Zeitintervall übernommen. Erscheint eine abgesagte oder verschobene Ausnahme
  doppelt oder fehlt sie, prüfen Sie mit `calendar:verify` die Projektion und
  mit `calendar:recurrence:refresh` den Materialisierungshorizont; manuelle
  Aufrufe von `projectSource()` sind dafür nicht vorgesehen.
- In `api.events.range` muss `raw.occurence_id` bei Serien einer gültigen
  materialisierten Vorkommens-ID entsprechen. Der Endpunkt materialisiert
  fehlende Vorkommen im angefragten Zeitraum idempotent anhand der stabilen
  Recurrence-ID, auch außerhalb des rollierenden Horizonts. Liefert der
  Endpunkt dennoch `null` oder verliert ein unverändertes Geschwistervorkommen
  seine ID, prüfen Sie mit `calendar:verify` die Projektion und mit
  `calendar:recurrence:refresh` die Materialisierung. Öffentliche Embeds zeigen
  nur öffentliche, nicht ausgeblendete Termine; bei fehlenden Einträgen prüfen
  Sie daher zuerst die Sichtbarkeit und den Zeitraumfilter des Embed-Links.
- Die reproduzierbare Kompatibilitätsmatrix für DAVx⁵, Thunderbird, Apple
  Kalender, KDE/Akonadi, Evolution und Outlook CalDav Synchronizer sowie die
  noch ausstehende manuelle Geräteabnahme stehen im technischen Handbuch unter
  [Kalender-Client-Kompatibilität](https://handbuch.pfarrplaner.de/technikhandbuch/kalender-client-kompatibilitaet/).

### Debug- oder Entwicklerseiten sind erreichbar

Prüfen Sie:

- `APP_DEBUG` steht nicht versehentlich auf `true`
- `BOOST_ENABLED` und `BOOST_BROWSER_LOGS_WATCHER` sind nicht unbeabsichtigt aktiviert
- `IGNITION_ENABLE_RUNNABLE_SOLUTIONS` ist nicht aktiviert
- `TELESCOPE_ENABLED` ist nur für bewusst abgesicherte lokale Sitzungen aktiv
- Dusk-Hilfsrouten sind nur bei `APP_ENV=dusk` und `DUSK_ENABLED=true` zugänglich. Auf normalen Entwicklungs- und Produktionsservern müssen `/_dusk` und `/_dusk/*` HTTP 404 liefern, selbst bei versehentlich aktiviertem Flag. `APP_ENV` auf einem produktiven Server niemals für Browser-Tests umstellen.
- Entwicklungswerkzeuge wie Dusk oder Telescope laufen nicht auf einem öffentlich erreichbaren System

### Mails kommen nicht an

Prüfen Sie:

- Mail-Konfiguration in `.env`
- Status und Logs des optionalen Produktionsdienstes `postfix`
- `./planer exec app php artisan queue:failed` und Horizon
- SMTP-Verbindung beziehungsweise Relay-Zugang
- SPF, DKIM, DMARC
- öffentliche DNS- und PTR/rDNS-Einträge bei direkter MX-Zustellung

Eine ausführliche Prüfreihenfolge und der anwendungsseitige Rollback stehen im
[Mail-Betriebskapitel](mail.md).

### PDF- oder Browser-Ausgaben schlagen fehl

Prüfen Sie:

- Chromium/Chrome installiert?
- Zeigt `BROWSERSHOT_CHROME_PATH` auf die tatsächlich vorhandene Browser-Datei? Im Docker-Image ist der Standardpfad `/usr/bin/chromium`.
- Systembibliotheken vollständig?
- Startet der Browser für den Webserver-Benutzer?
- gibt es genug temporären Speicher?

### Updates brechen ab

Prüfen Sie:

- lokaler Git-Status
- Upstream-Branch
- Composer- oder npm-Abhängigkeiten
- Migrationen
- Dateirechte

## Wichtige Protokollquellen

- Container-Logs mit `./planer logs` beziehungsweise `./planer logs app horizon`
- optionale Laravel-Logs in `src/storage/logs/`, wenn `DAILY_LOGS=true` gesetzt ist; Dateien gehören `www-data` und sind nur für Eigentümer und Gruppe beschreibbar
- Webserver-Logs
- PHP-FPM- oder Prozess-Logs
- Queue- und Scheduler-Logs
- Container-Logs bei Docker

## Gute Reihenfolge bei der Fehlersuche

1. Symptom kurz beschreiben.
2. Reproduzierbarkeit prüfen.
3. Logs derselben Zeitspanne ansehen.
4. zuletzt geänderte Systemteile notieren; bei Docker zusätzlich `./planer status`
   und die relevanten `./planer logs` prüfen.
5. erst dann korrigieren oder zurückrollen.

## Fehlerberichte aus der Anwendung

### Fehlerreferenz und Nutzerhinweise

Bei einem internen Serverfehler zeigt Pfarrplaner eine eigene Fehlerseite mit
der großen Pfarrplaner-Marke und einer Fehlerreferenz an. Diese Referenz sollte
bei einer Supportmeldung mitgeteilt werden. Wenn Sentry konfiguriert ist, ist
sie die Event-ID des Sentry-Eintrags und kann dort direkt zum betroffenen Issue
aufgelöst werden.
Die Fehlerreferenz wird außerdem zusammen mit der ursprünglichen Ausnahme und
ihrem Stacktrace im Anwendungslog protokolliert.

Die Fehlerseite bietet außerdem ein freiwilliges Formular für eine kurze
Beschreibung des Problems. Die Eingabe wird serverseitig an Sentrys
User-Feedback-Schnittstelle übermittelt und der Fehlerreferenz zugeordnet. Der
Sentry-API-Token wird nicht an den Browser übertragen.

Für die Zuordnung werden zusätzlich zur DSN diese Produktionsvariablen benötigt:

```dotenv
SENTRY_FEEDBACK_TOKEN=
SENTRY_ORGANIZATION=
SENTRY_PROJECT=
```

Der Token benötigt nur die Berechtigung zum Schreiben von Projekt-Feedback.
Wenn SENTRY_FEEDBACK_ENDPOINT leer bleibt, verwendet Pfarrplaner automatisch
den Sentry-Host aus SENTRY_LARAVEL_DSN; ein abweichender Wert kann hier mit
dem vollständigen API-Basispfad wie https://sentry.io/api/0 angegeben werden.
Wenn diese Variablen fehlen oder Sentry nicht erreichbar ist, bleibt die
Fehlerreferenz sichtbar; die Anwendung zeigt dann an, dass der Hinweis nicht
automatisch übermittelt werden konnte.

Die Testseite `/__test/500` ist ausschließlich in den Umgebungen `local` und
`testing` verfügbar. Sie kann verwendet werden, um Fehlerseite und Feedback-
Formular nach einem Update zu prüfen.
