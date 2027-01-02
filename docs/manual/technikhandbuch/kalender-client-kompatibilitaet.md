[//]: # (TOC: 8. Kalender-Client-Kompatibilität)

# Kalender-Client-Kompatibilität

Dieses Kapitel beschreibt die reproduzierbare Kompatibilitätsprüfung für
read-only iCalendar-Feeds (`/ical/...`) und den nativen CalDAV-Dienst (`/dav/`).
Es trennt klar zwischen automatisiert geprüften Protokollabläufen und der
verbleibenden manuellen Abnahme mit echten Geräten und Desktop-Clients.

## Automatisierte Protokollprüfung

Die folgenden PHPUnit-Tests führen die jeweiligen HTTP- und
iCalendar-Abläufe gegen die isolierte Testumgebung aus:

```bash
./planer dev test tests/Feature/CalendarClientCompatibilityFeatureTest.php --no-js --no-browser
./planer dev test tests/Feature/CalDavHttpFeatureTest.php --no-js --no-browser
./planer dev test tests/Feature/NativeCalDavFeatureTest.php --no-js --no-browser
./planer dev test tests/Feature/CalendarSerializationFeatureTest.php --no-js --no-browser
./planer dev test tests/Feature/LegacyCalendarFeedMigrationFeatureTest.php --no-js --no-browser
./planer dev test tests/Feature/CalendarFeedResponseServiceFeatureTest.php --no-js --no-browser
./planer dev test tests/Feature/CalendarEmbedMigrationFeatureTest.php --no-js --no-browser
./planer dev test tests/Feature/EventApiFeatureTest.php --no-js --no-browser
./planer dev test tests/Feature/RecurrenceExceptionIntegrationFeatureTest.php --no-js --no-browser
./planer dev test tests/Feature/RecurrenceExceptionApiFeatureTest.php --no-js --no-browser
./planer dev test tests/Feature/RecurrenceMaterializationFeatureTest.php --no-js --no-browser
./planer dev test tests/Feature/RecurrenceKeyMigrationFeatureTest.php --no-js --no-browser
./planer dev test tests/Feature/LegacyRecurrenceExceptionMigrationFeatureTest.php --no-js --no-browser
./planer dev test tests/Feature/LegacyRecurrenceExceptionIntegrationFeatureTest.php --no-js --no-browser
./planer dev test:mariadb tests/Feature/OccurrenceMaterializationConcurrencyFeatureTest.php
./planer dev test tests/Feature/RecurrenceServiceFeatureTest.php --no-js --no-browser
```

Der Konkurrenztest `OccurrenceMaterializationConcurrencyFeatureTest` benötigt
MariaDB und wird daher über `./planer dev test:mariadb` ausgeführt; im
regulären SQLite-Lauf (`./planer dev test`) wird er übersprungen. Er ist
Bestandteil des Standardlaufs von `./planer dev test:mariadb`.

Die automatisierten Tests decken folgende Protokollschritte ab:

| Prüfschritt | Automatisierter Nachweis | Status am 2027-01-01 |
| --- | --- | --- |
| Ersteinrichtung und Discovery (`OPTIONS`, `PROPFIND` Root/Principal/Home, `/.well-known/caldav`) | `CalendarClientCompatibilityFeatureTest`, `CalDavHttpFeatureTest`, `NativeCalDavFeatureTest` | automatisiert geprüft |
| Mehrere Kalender eines Kontos und stabile Collection-Pfade | `CalendarClientCompatibilityFeatureTest`, `CalendarDefinitionFeatureTest`, `CalDavHttpFeatureTest` | automatisiert geprüft |
| Erstsync (`sync-collection` mit leerem Token, `calendar-query`, `calendar-multiget`) | `CalendarClientCompatibilityFeatureTest`, `NativeCalDavFeatureTest` | automatisiert geprüft |
| Änderung mit neuem ETag, neuem Sync-Delta und bedingtem `GET` | `CalendarClientCompatibilityFeatureTest`, `NativeCalDavFeatureTest` | automatisiert geprüft |
| Löschung mit Tombstone (404) und anschließendem `GET` 404 | `CalendarClientCompatibilityFeatureTest`, `CalendarSyncFeatureTest` | automatisiert geprüft |
| Read-only-Schutz (`PUT`, `DELETE`, `PROPPATCH`, `MKCOL`, `MOVE`, `POST` → 405) | `CalendarClientCompatibilityFeatureTest`, `NativeCalDavFeatureTest` | automatisiert geprüft |
| Ungültige Zugangsdaten und Ratenbegrenzung (401/429) | `CalendarClientCompatibilityFeatureTest`, `CalDavHttpFeatureTest`, `NativeCalDavFeatureTest` | automatisiert geprüft |
| Widerruf persönlicher Tokens und Legacy-Rotation | `CalendarClientCompatibilityFeatureTest`, `LegacyApiTokenRotationCalendarFeatureTest`, `CalDavHttpFeatureTest` | automatisiert geprüft |
| ICS-Feed mit `ETag`, `Cache-Control`, `If-None-Match`/304 und stabilen Legacy-UIDs | `CalendarClientCompatibilityFeatureTest`, `LegacyCalendarFeedMigrationFeatureTest`, `CalendarFeedResponseServiceFeatureTest` | automatisiert geprüft |
| Serien und Ausnahmen (`RRULE`, `RDATE`, `EXDATE`, `RECURRENCE-ID`, Ganztag) | `CalendarSerializationFeatureTest`, `CalendarClientCompatibilityFeatureTest` | automatisiert geprüft |
| Langlaufende Serien mit Master vor dem Abrufzeitraum in ICS und CalDAV | `CalendarClientCompatibilityFeatureTest` | automatisiert geprüft |
| Automatische Reprojektion und Materialisierung bei Anlage, Änderung und Löschung von Serienausnahmen ohne manuellen Projektionsaufruf | `RecurrenceExceptionIntegrationFeatureTest`, `RecurrenceExceptionApiFeatureTest`, `RecurrenceMaterializationFeatureTest`, `CalendarClientCompatibilityFeatureTest` | automatisiert geprüft |
| Stabile IDs unveränderter Geschwistervorkommen bei Ausnahme-CRUD über Service, API und UI sowie Bereinigung außerhalb des Horizonts | `RecurrenceMaterializationFeatureTest`, `RecurrenceExceptionApiFeatureTest`, `RecurrenceExceptionIntegrationFeatureTest` | automatisiert geprüft |
| Migration und Backfill der Serienkennung für Bestandszeilen inklusive Rollback und Upgrade | `RecurrenceKeyMigrationFeatureTest`, `MigrationUpgradeFeatureTest` | automatisiert geprüft |
| Rekonstruktion manuell gelöschter Altvorkommen in dauerhafte Absagen inklusive Konfliktschutz, Upgrade, Projektion sowie ICS-/CalDAV-Ausgabe | `LegacyRecurrenceExceptionMigrationFeatureTest`, `LegacyRecurrenceExceptionIntegrationFeatureTest`, `MigrationUpgradeFeatureTest` | automatisiert geprüft |
| Parallele Materialisierung und wiederholte idempotente Läufe | `OccurrenceMaterializationConcurrencyFeatureTest`, `RecurrenceMaterializationFeatureTest` | unter MariaDB automatisiert geprüft |
| Gültige materialisierte `occurence_id` auch außerhalb des rollierenden Horizonts über bedarfsgerechte Materialisierung | `EventApiFeatureTest` | automatisiert geprüft |
| Serien-ETags nach Ausnahmeänderung sowie Duplikatfreiheit bestehender UID-Schemata | `CalendarClientCompatibilityFeatureTest` | automatisiert geprüft |
| Zeitraumfilter auf tatsächliche Zeiten verschobener Serienvorkommen | `RecurrenceServiceFeatureTest` | automatisiert geprüft |
| Konsistenz von ICS, CalDAV, JSON-API und öffentlichem Embed für denselben Einzeltermin | `CalendarClientCompatibilityFeatureTest` | automatisiert geprüft |
| Semantische Serienkonsistenz über ICS, CalDAV, JSON-API und Embed einschließlich `RRULE`, `RDATE`, `EXDATE` und `RECURRENCE-ID` | `CalendarClientCompatibilityFeatureTest`, `CalendarEmbedMigrationFeatureTest` | automatisiert geprüft |
| Materialisierte `occurence_id` für Serien in `api.events.range` | `EventApiFeatureTest` | automatisiert geprüft |
| Objektbezogene Zugriffskontrolle bei direkten UIDs/URIs und Embeds | `CalendarClientCompatibilityFeatureTest`, `CalDavHttpFeatureTest`, `CalendarEmbedMigrationFeatureTest` | automatisiert geprüft |

Die Tests simulieren die HTTP-Protokollsequenzen in Laravel und prüfen die
erzeugten iCalendar-Daten mit `sabre/vobject` semantisch, also anhand der
geparsten Eigenschaften und nicht nur anhand von Zeichenketten. Sie ersetzen
keine echten Client-Bibliotheken, Betriebssystem-Kalender oder
Geräteinteraktionen. Serienausnahmen und Gottesdienständerungen werden in den
Tests bewusst ohne manuellen Projektions- oder Materialisierungsaufruf
angelegt, geändert und gelöscht; die automatische Synchronisation über die
Observer hält Projektion und Materialisierung konsistent.

## Manuelle Client-Kompatibilitätsmatrix

Die folgende Matrix ist für die Abnahme mit echten Clients vorgesehen. Alle
Client-Prüfungen sind in der aktuellen Umgebung **nicht** ausgeführt worden;
sie bleiben ausdrücklich manuelle Geräte- beziehungsweise Clientabnahme.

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
4. Im Profil unter **Sicherheit → Tokens verwalten** ein persönliches Token
   erzeugen. Das Token wird nur einmal angezeigt und in keinem Protokoll
   gespeichert.

### CalDAV (DAVx⁵, Thunderbird, Apple, KDE/Akonadi, Evolution, Outlook)

1. Als CalDAV-Server beziehungsweise URL `https://<host>/dav/` eintragen;
   alternativ `https://<host>/.well-known/caldav` als Discovery-URL verwenden.
2. Als Benutzername die vollständige E-Mail-Adresse des Testkontos und als
   Passwort das persönliche Token eintragen. Kontopasswörter müssen abgelehnt
   werden.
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
  ungültig und führen zu einer Vollsynchronisation.

## Verbleibende manuelle Abnahme

Die praktischen Clienttests mit DAVx⁵, Thunderbird, Apple Kalender (macOS und
iOS), KDE Kontact/Akonadi, GNOME Evolution und Outlook CalDav Synchronizer
wurden in dieser Umgebung nicht durchgeführt. Ebenso wurde kein externer
CalDAVTester-Lauf gegen eine produktionsnahe Instanz protokolliert. Diese
Punkte bleiben offene manuelle Abnahme und dürfen erst nach dokumentierter
Durchführung als erledigt markiert werden.
