[//]: # (TOC: 8. Kalender-Client-Kompatibilität)

# Kalender-Client-Kompatibilität

Dieses Kapitel beschreibt die reproduzierbare Kompatibilitäts- und
Protokollprüfung für read-only iCalendar-Feeds (`/ical/...`) und den nativen
CalDAV-Dienst (`/dav/`). Es trennt klar zwischen automatisiert geprüften
Protokollabläufen und der verbleibenden manuellen Abnahme mit echten Geräten
und Desktop-Clients. Automatisierte HTTP- und iCalendar-Tests ersetzen keine
praktischen Clienttests.

## Automatisierte Protokollprüfung

Die folgenden PHPUnit-Tests führen die jeweiligen HTTP-, Sicherheits-,
Synchronisations- und iCalendar-Abläufe gegen die isolierte Testumgebung aus.
Die Optionen stehen vor dem Testpfad, wie es der Entwicklungsbefehl erwartet:

```bash
./planer dev test --no-browser --no-js tests/Feature/CalDavAuthenticationFeatureTest.php
./planer dev test --no-browser --no-js tests/Feature/CalDavHttpFeatureTest.php
./planer dev test --no-browser --no-js tests/Feature/CalDavProtocolComplianceFeatureTest.php
./planer dev test --no-browser --no-js tests/Feature/NativeCalDavFeatureTest.php
./planer dev test --no-browser --no-js tests/Feature/CalendarClientCompatibilityFeatureTest.php
./planer dev test --no-browser --no-js tests/Feature/CalendarSerializationFeatureTest.php
./planer dev test --no-browser --no-js tests/Feature/CalendarSyncFeatureTest.php
./planer dev test --no-browser --no-js tests/Feature/LegacyApiTokenRotationCalendarFeatureTest.php
./planer dev test --no-browser --no-js tests/Feature/LegacyCalendarFeedMigrationFeatureTest.php
./planer dev test --no-browser --no-js tests/Feature/CalendarFeedResponseServiceFeatureTest.php
./planer dev test --no-browser --no-js tests/Feature/CalendarEmbedMigrationFeatureTest.php
./planer dev test --no-browser --no-js tests/Feature/EventApiFeatureTest.php
./planer dev test --no-browser --no-js tests/Feature/RecurrenceExceptionIntegrationFeatureTest.php
./planer dev test --no-browser --no-js tests/Feature/RecurrenceExceptionApiFeatureTest.php
./planer dev test --no-browser --no-js tests/Feature/RecurrenceMaterializationFeatureTest.php
./planer dev test --no-browser --no-js tests/Feature/RecurrenceKeyMigrationFeatureTest.php
./planer dev test --no-browser --no-js tests/Feature/LegacyRecurrenceExceptionMigrationFeatureTest.php
./planer dev test --no-browser --no-js tests/Feature/LegacyRecurrenceExceptionIntegrationFeatureTest.php
./planer dev test --no-browser --no-js tests/Feature/RecurrenceServiceFeatureTest.php
./planer dev test --no-browser --no-js tests/Architecture/CalendarModuleBoundaryTest.php
./planer dev test:mariadb tests/Feature/OccurrenceMaterializationConcurrencyFeatureTest.php
```

Der Konkurrenztest `OccurrenceMaterializationConcurrencyFeatureTest` benötigt
MariaDB und wird daher über `./planer dev test:mariadb` ausgeführt; im
regulären SQLite-Lauf (`./planer dev test`) wird er übersprungen. Er ist
Bestandteil des Standardlaufs von `./planer dev test:mariadb`.

Die automatisierten Tests decken folgende Protokollschritte ab. Der Stand
wurde am 2027-01-02 mit den oben genannten Befehlen und dem vollständigen
PHPUnit-Lauf frisch überprüft:

| Prüfschritt | Automatisierter Nachweis | Status am 2027-01-02 |
| --- | --- | --- |
| Ersteinrichtung und Discovery (`OPTIONS`, `PROPFIND` Root/Principal/Home, `/.well-known/caldav` für GET, HEAD und PROPFIND) | `CalDavProtocolComplianceFeatureTest`, `CalendarClientCompatibilityFeatureTest`, `CalDavHttpFeatureTest`, `NativeCalDavFeatureTest` | automatisiert bestanden |
| Angekündigte Fähigkeiten und ressourcenspezifische `Allow`-Header ohne Schreib-, Locking- oder Scheduling-Funktionen (`DAV: 1, calendar-access, sync-collection`) | `CalDavProtocolComplianceFeatureTest`, `NativeCalDavFeatureTest`, `CalDavHttpFeatureTest` | automatisiert bestanden |
| Mehrere Kalender eines Kontos, stabile Collection-Pfade und keine Duplikate nach Titeländerungen | `CalDavProtocolComplianceFeatureTest`, `CalendarClientCompatibilityFeatureTest`, `CalendarDefinitionFeatureTest`, `CalDavHttpFeatureTest` | automatisiert bestanden |
| `PROPFIND` mit expliziten Eigenschaften, `allprop`, `propname`, unbekannten Eigenschaften, Namespaces und XML-Escaping | `CalDavProtocolComplianceFeatureTest`, `NativeCalDavFeatureTest`, `CalDavHttpFeatureTest` | automatisiert bestanden |
| `PROPFIND`-Depth 0/1, Ablehnung von `Depth: infinity` und ungültiger Werte | `CalDavProtocolComplianceFeatureTest`, `CalDavHttpFeatureTest` | automatisiert bestanden |
| `DAV:sync-token`-Eigenschaft, `supported-report-set`, stabile Collection-Zustände und Nutzung in `sync-collection` | `CalDavProtocolComplianceFeatureTest`, `CalendarClientCompatibilityFeatureTest` | automatisiert bestanden |
| Erstsync (`sync-collection` mit leerem Token, `calendar-query`, `calendar-multiget`) | `CalDavProtocolComplianceFeatureTest`, `CalendarClientCompatibilityFeatureTest`, `NativeCalDavFeatureTest` | automatisiert bestanden |
| `calendar-query` mit Zeitraumfilter inklusive Ganztag, Serien, verschobener Ausnahmen und Zeitzonen; Ablehnung nicht unterstützter Filter | `CalDavProtocolComplianceFeatureTest`, `NativeCalDavFeatureTest`, `CalendarClientCompatibilityFeatureTest` | automatisiert bestanden |
| Änderung mit neuem ETag, neuem Sync-Delta und bedingtem `GET`/`HEAD` (`If-None-Match`, `If-Modified-Since`, Wildcard, Präzedenz) | `CalDavProtocolComplianceFeatureTest`, `CalendarClientCompatibilityFeatureTest`, `NativeCalDavFeatureTest` | automatisiert bestanden |
| Löschung mit Tombstone (404), erneutem `GET` 404 und nicht wiederholtem Tombstone | `CalDavProtocolComplianceFeatureTest`, `CalendarClientCompatibilityFeatureTest`, `CalendarSyncFeatureTest` | automatisiert bestanden |
| Sync-Tokens: Kalender-/Kontobindung, Ablauf, alte Sabre-Tokens, Filter- und Rechteänderungen, Ergebnisbegrenzung | `CalDavProtocolComplianceFeatureTest`, `CalendarSyncFeatureTest` | automatisiert bestanden |
| `calendar-multiget`: gebündelte Auflösung, fremde/ungültige HREFs, Pfadtraversierung, URL-Dekodierung, Grenzen und ETag-/Datenkonsistenz | `CalDavProtocolComplianceFeatureTest`, `NativeCalDavFeatureTest` | automatisiert bestanden |
| Read-only-Schutz (`PUT`, `DELETE`, `PROPPATCH`, `MKCOL`, `COPY`, `MOVE`, `LOCK`, `UNLOCK`, `POST`, `PATCH` → 405) | `CalDavProtocolComplianceFeatureTest`, `CalendarClientCompatibilityFeatureTest`, `NativeCalDavFeatureTest` | automatisiert bestanden |
| Authentifizierung mit allgemeinen persönlichen Sanctum- (Wildcard) und gültigen Legacy-Tokens; Ablehnung von Kontopasswörtern, GraphQL-Lesetokens, Feed-Tokens, fremden, widerrufenen, gesperrten/entfernten oder nicht offiziellen Konten; `WWW-Authenticate` | `CalDavAuthenticationFeatureTest`, `CalDavProtocolComplianceFeatureTest`, `CalDavHttpFeatureTest`, `LegacyApiTokenRotationCalendarFeatureTest`, `GraphqlAuthenticationFeatureTest` | automatisiert bestanden |
| Ratenbegrenzung bei ungültigen Basic-Zugangsdaten (401/429, `Retry-After`, keine Session-Cookies) | `CalDavProtocolComplianceFeatureTest`, `NativeCalDavFeatureTest`, `CalDavAuthenticationFeatureTest` | automatisiert bestanden |
| Widerruf persönlicher Tokens und Legacy-Rotation | `CalendarClientCompatibilityFeatureTest`, `LegacyApiTokenRotationCalendarFeatureTest`, `CalDavAuthenticationFeatureTest`, `CalDavHttpFeatureTest` | automatisiert bestanden |
| ICS-Feed mit `ETag`, `Cache-Control`, `If-None-Match`/304 und stabilen Legacy-UIDs | `CalendarClientCompatibilityFeatureTest`, `LegacyCalendarFeedMigrationFeatureTest`, `CalendarFeedResponseServiceFeatureTest` | automatisiert bestanden |
| Serien und Ausnahmen (`RRULE`, `RDATE`, `EXDATE`, `RECURRENCE-ID`, Ganztag) | `CalendarSerializationFeatureTest`, `CalendarClientCompatibilityFeatureTest` | automatisiert bestanden |
| Langlaufende Serien mit Master vor dem Abrufzeitraum in ICS und CalDAV | `CalendarClientCompatibilityFeatureTest` | automatisiert bestanden |
| Automatische Reprojektion und Materialisierung bei Anlage, Änderung und Löschung von Serienausnahmen ohne manuellen Projektionsaufruf | `RecurrenceExceptionIntegrationFeatureTest`, `RecurrenceExceptionApiFeatureTest`, `RecurrenceMaterializationFeatureTest`, `CalendarClientCompatibilityFeatureTest` | automatisiert bestanden |
| Stabile IDs unveränderter Geschwistervorkommen bei Ausnahme-CRUD über Service, API und UI sowie Bereinigung außerhalb des Horizonts | `RecurrenceMaterializationFeatureTest`, `RecurrenceExceptionApiFeatureTest`, `RecurrenceExceptionIntegrationFeatureTest` | automatisiert bestanden |
| Migration und Backfill der Serienkennung für Bestandszeilen inklusive Rollback und Upgrade | `RecurrenceKeyMigrationFeatureTest`, `MigrationUpgradeFeatureTest` | automatisiert bestanden |
| Rekonstruktion manuell gelöschter Altvorkommen in dauerhafte Absagen inklusive Konfliktschutz, Upgrade, Projektion sowie ICS-/CalDAV-Ausgabe | `LegacyRecurrenceExceptionMigrationFeatureTest`, `LegacyRecurrenceExceptionIntegrationFeatureTest`, `MigrationUpgradeFeatureTest` | automatisiert bestanden |
| Parallele Materialisierung und wiederholte idempotente Läufe | `OccurrenceMaterializationConcurrencyFeatureTest`, `RecurrenceMaterializationFeatureTest` | unter MariaDB automatisiert bestanden |
| Gültige materialisierte `occurence_id` auch außerhalb des rollierenden Horizonts über bedarfsgerechte Materialisierung | `EventApiFeatureTest` | automatisiert bestanden |
| Serien-ETags nach Ausnahmeänderung sowie Duplikatfreiheit bestehender UID-Schemata | `CalendarClientCompatibilityFeatureTest` | automatisiert bestanden |
| Zeitraumfilter auf tatsächliche Zeiten verschobener Serienvorkommen | `RecurrenceServiceFeatureTest`, `CalDavProtocolComplianceFeatureTest` | automatisiert bestanden |
| Konsistenz von ICS, CalDAV, JSON-API und öffentlichem Embed für denselben Einzeltermin | `CalendarClientCompatibilityFeatureTest` | automatisiert bestanden |
| Semantische Serienkonsistenz über ICS, CalDAV, JSON-API und Embed einschließlich `RRULE`, `RDATE`, `EXDATE` und `RECURRENCE-ID` | `CalendarClientCompatibilityFeatureTest`, `CalendarEmbedMigrationFeatureTest` | automatisiert bestanden |
| Materialisierte `occurence_id` für Serien in `api.events.range` | `EventApiFeatureTest` | automatisiert bestanden |
| Objektbezogene Zugriffskontrolle bei direkten UIDs/URIs, fremden Kalendern, Principal-Pfaden und Embeds | `CalDavProtocolComplianceFeatureTest`, `CalendarClientCompatibilityFeatureTest`, `CalDavHttpFeatureTest`, `CalendarEmbedMigrationFeatureTest` | automatisiert bestanden |
| XML-Schutz gegen DTD/XXE/Entity-Expansion, Größen-, Element- und Tiefenbegrenzung, keine HTML-Fehlerseiten und keine Stacktraces | `CalDavProtocolComplianceFeatureTest`, `NativeCalDavFeatureTest`, `CalDavHttpFeatureTest` | automatisiert bestanden |
| XML-/iCalendar-/Cache-Konsistenz: `Cache-Control: private, no-cache, must-revalidate`, stabile ETags und identische Daten über GET, HEAD, `calendar-query` und `calendar-multiget` | `CalDavProtocolComplianceFeatureTest`, `CalendarClientCompatibilityFeatureTest` | automatisiert bestanden |
| Performante Verarbeitung: gebündelte Relationen, Zeitraumvorfilterung ohne vollständige Serialisierung, gezielte Objektauflösung und keine Collection-Serialisierung bei reiner Discovery | `CalDavProtocolComplianceFeatureTest`, `CalDavHttpFeatureTest` | automatisiert bestanden |
| Legacy-Kompatibilität: Titel-Slug ohne Duplikate, alte `.ics`-URIs, `App-Models-*`-UIDs und alte Sync-Tokens mit `valid-sync-token`-Vollsynchronisation | `CalDavProtocolComplianceFeatureTest`, `CalendarClientCompatibilityFeatureTest` | automatisiert bestanden |
| Ablösung von `sabre/dav`: keine Abhängigkeit und kein `Sabre\DAV`-Import, `sabre/vobject` bleibt direkte Abhängigkeit; kein direkter SAPI-Zugriff, keine Superglobalen in den DAV-Pfaden | `CalDavProtocolComplianceFeatureTest` | automatisiert bestanden |

Die Tests simulieren die HTTP-Protokollsequenzen in Laravel und prüfen die
erzeugten iCalendar-Daten mit `sabre/vobject` semantisch, also anhand der
geparsten Eigenschaften und nicht nur anhand von Zeichenketten. Sie ersetzen
keine echten Client-Bibliotheken, Betriebssystem-Kalender oder
Geräteinteraktionen. Serienausnahmen und Gottesdienständerungen werden in den
Tests bewusst ohne manuellen Projektions- oder Materialisierungsaufruf
angelegt, geändert und gelöscht; die automatische Synchronisation über die
Observer hält Projektion und Materialisierung konsistent.

## CalDAVTester-Evaluierung und Protokolltestlauf

CalDAVTester (`https://github.com/apple/ccs-caldavtester`, geprüfter Stand
`bed21e5924275552c1561febc8203a9f194cf737`) wurde am 2027-01-02 für die
Protokollprüfung evaluiert. Das Projekt ist archiviert und ein Python-2.7-
Werkzeug; es benötigt zusätzlich `ccs-pycalendar`
(`https://github.com/apple/ccs-pycalendar`, geprüfter Stand
`a12dd4e1ce8822b022d4abf2cfe6cc93902ff03f`). Für den Lauf wurde es in einem
isolierten `python:2.7-slim`-Container mit eingebundenem Quellstand und ohne
Verbindung zu Produktionsdaten ausgeführt.

Die vollständigen mitgelieferten Validation-/QuickLook-Suiten sind für den
Pfarrplaner nur eingeschränkt geeignet: Sie setzen überwiegend schreibende
WebDAV-/CalDAV-Funktionen (`PUT`, `DELETE`, `MKCALENDAR`, `COPY`, `MOVE`),
Scheduling, ACL-, Sharing-, Dropbox-, Freebusy- und VTODO-/VJOURNAL-
Erweiterungen voraus, die der schreibgeschützte Pfarrplaner-Dienst bewusst
nicht anbietet. Ein vollständiger Upstream-Lauf wäre daher kein sinnvoller
Konformitätsnachweis für diese Teilmenge. CalDAVTester bleibt außerhalb der
automatischen Qualitätsgates.

Stattdessen liegt eine eigene, auf den Read-only-Umfang zugeschnittene
CalDAVTester-Suite unter `src/tests/Protocol/CalDAVTester/` bereit. Sie wurde
am 2027-01-02 gegen eine isolierte temporäre Pfarrplaner-Instanz mit
SQLite-Datenbank, einem offiziellen Testkonto, einer Kalenderverbindung und
einem VEVENT ausgeführt. Alle 11 Testfälle bestanden (`PASSED
(ok=11, ignored=0)`); geprüft wurden:

- `OPTIONS` auf `/dav/` mit `DAV: 1, calendar-access, sync-collection`, ohne
  Session-Cookies und ohne Schreibmethoden,
- anonyme Ablehnung mit HTTP 401 und `WWW-Authenticate`,
- `GET` und `PROPFIND` auf `/.well-known/caldav` mit Weiterleitung auf `/dav/`,
- `PROPFIND` auf Root, Principal, Calendar-Home und Kalender inklusive
  `supported-report-set` und `DAV:sync-token`,
- `calendar-query` mit Zeitraumfilter und `calendar-multiget` mit gültigem und
  unbekanntem HREF,
- `GET` und `HEAD` mit ETag, `Content-Type` und identischer iCalendar-Ausgabe,
- `sync-collection` mit Initialsync und anschließender Synchronisation mit dem
  zuvor per `PROPFIND` ermittelten `sync-token`,
- ablehnende 405-Antworten für `PUT`, `DELETE` und `PROPPATCH`,
- `Depth: infinity` mit `propfind-finite-depth`, fremder Kalender mit 404 und
  DTD/XXE mit 400.

Die genaue Aufrufsequenz und die Anpassung der Testkonto-Substitutionen stehen
in `src/tests/Protocol/CalDAVTester/README.md`. Der Lauf belegt die
Protokollkonformität der implementierten Read-only-Teilmenge, nicht die
Kompatibilität mit realen Client-Anwendungen und nicht die nicht
implementierten Upstream-Funktionen.

## Manuelle Client-Kompatibilitätsmatrix

Die folgende Matrix ist für die Abnahme mit echten Clients vorgesehen. Alle
Client-Prüfungen sind in der aktuellen Umgebung am 2027-01-02 **nicht**
ausgeführt worden; sie bleiben ausdrücklich manuelle Geräte- beziehungsweise
Clientabnahme. Die automatisierten Protokolltests oben ersetzen diese Abnahme
nicht.

| Client / Plattform | Ersteinrichtung und Discovery | Mehrfachkalender | Erstsync | Änderung | Löschung | Read-only | Ungültige Zugangsdaten | Bestehende Abonnements/Migration |
| --- | --- | --- | --- | --- | --- | --- | --- | --- |
| DAVx⁵ (Android) | offen, manuell | offen, manuell | offen, manuell | offen, manuell | offen, manuell | offen, manuell | offen, manuell | offen, manuell |
| Thunderbird (Linux/Windows/macOS) | offen, manuell | offen, manuell | offen, manuell | offen, manuell | offen, manuell | offen, manuell | offen, manuell | offen, manuell |
| Apple Kalender (macOS) | offen, manuell | offen, manuell | offen, manuell | offen, manuell | offen, manuell | offen, manuell | offen, manuell | offen, manuell |
| Apple Kalender (iOS/iPadOS) | offen, manuell | offen, manuell | offen, manuell | offen, manuell | offen, manuell | offen, manuell | offen, manuell | offen, manuell |
| KDE Kontact / Akonadi (Linux) | offen, manuell | offen, manuell | offen, manuell | offen, manuell | offen, manuell | offen, manuell | offen, manuell | offen, manuell |
| GNOME Evolution (Linux) | offen, manuell | offen, manuell | offen, manuell | offen, manuell | offen, manuell | offen, manuell | offen, manuell | offen, manuell |
| Outlook CalDav Synchronizer (Windows) | offen, manuell | offen, manuell | offen, manuell | offen, manuell | offen, manuell | offen, manuell | offen, manuell | offen, manuell |

Zusätzlich sind reine ICS-Abonnenten (Kalender-Apps, die ausschließlich eine
ICS-URL abonnieren) manuell zu prüfen. Für sie gelten dieselben Spalten mit
Ausnahme von Discovery und Mehrfachkalender innerhalb eines DAV-Kontos.
Outlook ohne CalDAV-kompatiblen Connector, insbesondere ohne Outlook CalDav
Synchronizer, ist nicht Bestandteil der Kompatibilitätsanforderungen.

## Reproduzierbare Testanleitung

### Testkonto und Voraussetzungen

1. Ein Testkonto mit `is_official_user` und Zugriff auf mindestens zwei
   Kirchengemeinden anlegen. Keine Produktionsdaten oder persönlichen Daten
   verwenden.
2. Für das Testkonto zwei Kalenderverbindungen mit unterschiedlichen Titeln
   und Gemeinden anlegen; optional `hidden`- und `vacations`-Filter aktivieren.
3. Mindestens einen öffentlichen Gottesdienst, eine Serie mit
   `RRULE`-Ausnahmen (Absage, Verschiebung, Überschreibung, Zusatztermin), einen
   ausgeblendeten Gottesdienst und eine Abwesenheit mit Vertretung anlegen.
4. In der Tokenverwaltung ausdrücklich den Verwendungszweck **Allgemeines
   API-Token (Wildcard)** wählen oder ein gültiges Legacy-Token verwenden. Ein
   ausschließlich für die externe GraphQL-API bestimmtes Lesetoken mit
   ausgewählten Scopes wird für CalDAV abgelehnt. Das Token wird nur einmal
   angezeigt und in keinem Protokoll gespeichert.

### CalDAV (DAVx⁵, Thunderbird, Apple, KDE/Akonadi, Evolution, Outlook)

1. Als CalDAV-Server beziehungsweise URL `https://<host>/dav/` eintragen;
   alternativ `https://<host>/.well-known/caldav` als Discovery-URL verwenden.
2. Als Benutzername die vollständige E-Mail-Adresse des Testkontos und als
   Passwort das allgemeine persönliche Sanctum-Token (Wildcard) oder ein
   gültiges Legacy-Token eintragen. Ein GraphQL-Lesetoken mit ausgewählten
   Scopes und Kontopasswörter müssen abgelehnt werden.
3. Discovery abschließen lassen. Erwartet werden genau die Kalender des
   Testkontos; fremde Kalender oder Objekte dürfen nicht erscheinen.
4. Mehrere Kalender auswählen und prüfen, dass jeder Kalender nur seine
   gefilterten Termine enthält.
5. Erstsync abwarten. Erwartet werden alle zutreffenden VEVENTs inklusive
   Ganztagsterminen, Serienregeln und Ausnahmen.
6. Titel, Beschreibung und Ort eines Termins auf dem Server ändern und einen
   erneuten Abruf auslösen. Erwartet werden genau eine Änderung, keine
   Duplikate und kein neuer Kalender.
7. Einen Termin löschen und synchronisieren. Erwartet wird die Entfernung aus
   dem Client; Serienausnahmen dürfen nicht als eigenständige Duplikate
   erscheinen.
8. Im Client eine Bearbeitung oder Löschung versuchen. Erwartet wird eine
   ablehnende Meldung; serverseitig müssen Schreibmethoden HTTP 405 liefern.
9. Mit einem falschen oder widerrufenen Token neu anmelden. Erwartet wird
   HTTP 401; ein neues gültiges Token muss anschließend wieder funktionieren.
10. Bei einem bereits konfigurierten Client die bestehende Verbindung nach
    einem Update erneut synchronisieren und kontrollieren, dass keine doppelten
    Kalender oder Termine entstehen und die bisherigen UIDs und URIs erhalten
    bleiben.

### ICS-Abonnements

1. Unter **Kalender verbinden** einen Kalender auswählen, ein Feed-Token
   erzeugen und die angezeigte ICS-URL abonnieren.
2. Prüfen, dass öffentliche Termine erscheinen und ausgeblendete Termine ohne
   `includeHidden` nicht erscheinen. Die URL und der Abonnementname bleiben
   unverändert.
3. Einen Termin ändern und neu abrufen. Der Abonnent darf keine doppelten
   Einträge anlegen; ETag/`If-None-Match` und HTTP 304 können im Client oder
   mit `curl -I` beziehungsweise `curl -H 'If-None-Match: …'` nachvollzogen
   werden.
4. Das Feed-Token im Tokenbereich widerrufen und erneut abrufen. Erwartet wird
   ein abgelehnter Zugriff (401/403) ohne weitere Kalenderdaten.
5. Bestehende Abonnements aus der Vorgängerversion mit ihren bisherigen Links
   und UIDs weiterverwenden. Erwartet werden keine Duplikate; bestehende
   Kalendereinträge behalten ihre UIDs und `.ics`-URIs.

### Migrationsprüfung

Vor und nach einem Update mit bereits vorhandenen Abonnements prüfen:

- Die vorhandene ICS-URL bleibt gültig und liefert weiterhin `VCALENDAR` mit
  den bisherigen UID-Schemata (`{id}@{host}` für Gottesdienste,
  `{id}@absences.{host}` für Abwesenheiten).
- CalDAV-Objekte behalten ihre bisherigen URIs (`App-Models-*-*.ics`) und
  UIDs (`App-Models-*--*@<host>`).
- Wiederholte Synchronisation erzeugt keine doppelten Termine.
- Gelöschte Termine verschwinden beziehungsweise werden im CalDAV-Delta als
  Tombstone gemeldet; Sync-Token werden bei Filter- oder Rechteänderungen
  ungültig und führen zu einer Vollsynchronisation. Ein alter Sabre-Sync-Token
  wird mit HTTP 403 und `valid-sync-token` beantwortet.
- Ein bearbeiteter Kalendertitel erzeugt in der Discovery keinen zweiten
  Kalender; die bestehende Collection-URI bleibt stabil.

## Verbleibende manuelle Abnahme

Die praktischen Clienttests mit DAVx⁵, Thunderbird, Apple Kalender (macOS und
iOS), KDE Kontact/Akonadi, GNOME Evolution und Outlook CalDav Synchronizer
wurden in dieser Umgebung nicht durchgeführt. Der CalDAVTester-Lauf deckt nur
die oben beschriebene Read-only-Teilmenge gegen eine temporäre Testinstanz ab;
die vollständigen Upstream-Suiten wurden wegen ihrer schreibenden,
scheduling-, ACL- und Sharing-Anforderungen nicht ausgeführt. Die praktischen
Clienttests bleiben offene manuelle externe Abnahme und dürfen erst nach
dokumentierter Durchführung als erledigt markiert werden.
