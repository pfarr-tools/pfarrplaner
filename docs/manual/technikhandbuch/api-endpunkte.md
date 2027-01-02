[//]: # (TOC: 9. API-Endpunkte)

# API-Endpunkte

Dieses Kapitel beschreibt die aktuell sichtbaren API-Routen aus `routes/api/*.php`. Für neue Integrationen sollten Sie zusätzlich die Controller und nach Möglichkeit die generierte OpenAPI-Spezifikation prüfen.

## Allgemeine Hinweise

- Basispräfix: `/api`
- Antwortformat ist in der Regel JSON.
- Alle `/api`-Endpunkte sind standardmäßig mit `auth:sanctum,api` geschützt.
- Die Anwendung nutzt Sanctum-Sitzungen für Browser und allgemeine persönliche
  Sanctum-Tokens für externe Clients. Bisherige `api_token`-Zugangsdaten bleiben
  für die Migration kompatibel. Persönliche GraphQL-Lesetokens mit
  ausgewählten Scopes werden auf den internen API-, Extranet-, CalDAV- und
  ICS-Pfaden abgelehnt.
- Die einzige dokumentierte öffentliche Ausnahme ist derzeit `/api/health`.
- Nicht jede Route ist bereits vollständig mit OpenAPI-Attributen beschrieben.

## Health

| Methode | Pfad | Schutz | Zweck |
|---|---|---|---|
| `GET` | `/api/health` | öffentlich | einfacher Health-Check für Anwendung und Datenbank |

## CalDAV und iCalendar

CalDAV liegt nicht unter `/api`, sondern unter `/dav/`. Die Endpunkte sind
schreibgeschützt und für die Synchronisation durch Clients wie Outlook CalDav
Synchronizer vorgesehen.

| Methode | Pfad | Schutz | Zweck |
|---|---|---|---|
| `PROPFIND` | `/dav/` | HTTP Basic: E-Mail + allgemeines Sanctum-Token (Wildcard) | DAV-Discovery, `current-user-principal` und `calendar-home-set` |
| `PROPFIND` | `/dav/principals/{email}/` | HTTP Basic: E-Mail + allgemeines Sanctum-Token (Wildcard) | eigener Principal und Kalender-Home |
| `PROPFIND` | `/dav/calendars/{email}/` | HTTP Basic: E-Mail + allgemeines Sanctum-Token (Wildcard) | eigene Kalenderliste |
| `PROPFIND` | `/dav/calendars/{email}/{slug}/` | HTTP Basic: E-Mail + allgemeines Sanctum-Token (Wildcard) | Kalender-Eigenschaften, Depth 0/1 |
| `REPORT` | `/dav/calendars/{email}/{slug}/` | HTTP Basic: E-Mail + allgemeines Sanctum-Token (Wildcard) | `calendar-query`, `calendar-multiget`, `sync-collection` |
| `GET`/`HEAD` | `/dav/calendars/{email}/{slug}/{objekt}.ics` | HTTP Basic: E-Mail + allgemeines Sanctum-Token (Wildcard) | einzelner iCalendar-Termin |
| `OPTIONS` | `/dav/` und Kalenderpfade | HTTP Basic | `Allow`- und `DAV`-Header (`1, calendar-access, sync-collection`) |
| `GET`/`HEAD`/`PROPFIND`/`OPTIONS` | `/.well-known/caldav` | öffentlich | Weiterleitung (301) auf `/dav/` |

Fehlende, falsche, widerrufene oder fremde Zugangsdaten liefern HTTP 401 mit
`WWW-Authenticate: Basic realm="<APP_NAME> DAV"`; fremde oder unbekannte
Kalender liefern 404/403 als DAV-XML. Ungültige DAV-XML-Anfragen antworten mit
400 und einem DAV-Fehler statt HTTP 200. Kalenderdaten sind nur lesbar; Termine
bleiben über die gewohnten iCalendar-UIDs und `.ics`-URIs kompatibel.
Die Erzeugung der Kalendereinträge lädt die benötigten Relationen gebündelt und
vermeidet Teilnehmerabfragen pro Termin. `calendar-query` grenzt die Erzeugung
vorab auf den angefragten Zeitraum ein, `calendar-multiget` und `GET`/`HEAD`
serialisieren nur die angeforderten Objekte, und eine reine Discovery auf dem
Kalender-Home löst keine Objektserialisierung aus. Das Octane-Zeitlimit
(`OCTANE_MAX_EXECUTION_TIME`, Standard 30 Sekunden) beendet überlange
DAV-Anfragen mit HTTP 408.

Der Endpunkt ist vollständig nativ in Laravel implementiert und benötigt kein
SabreDAV. `PROPFIND` und die REPORT-Eigenschaftsauswahl unterstützen explizite
Eigenschaften, `allprop` und `propname`; `PROPFIND` unterstützt Depth 0 und 1,
`Depth: infinity` wird mit `propfind-finite-depth` abgelehnt. Kalender-Collections
liefern `DAV:sync-token` mit einem stabilen URI-förmigen Token und
`DAV:supported-report-set` für `calendar-query`, `calendar-multiget` und
`sync-collection`. `calendar-query` filtert VEVENTs nach Zeitraum und lehnt
nicht unterstützte Komponenten- und Property-Filter mit `supported-filter`
ab. `calendar-multiget` prüft jede HREF einzeln, begrenzt Massenabfragen und
liefert für ungültige, fremde oder unbekannte HREFs sichere 404-Antworten.
`sync-collection` vergleicht persistierte Objekt-Snapshots
(`calendar_dav_sync_snapshots`) und liefert hinzugefügte, geänderte und
gelöschte URIs; Filter- und Rechteänderungen erscheinen als Delta, abgelaufene
oder unbekannte Sync-Tokens antworten mit HTTP 403 und `valid-sync-token`, damit
Clients eine Vollsynchronisation starten. Die optionale Ergebnisbegrenzung
`DAV:limit` wird bei Überschreitung mit HTTP 507 und
`number-of-matches-within-limits` beantwortet. `GET`/`HEAD` unterstützen
`ETag`, `Last-Modified`, `If-None-Match` und `If-Modified-Since`; alle
authentifizierten DAV-Antworten tragen `Cache-Control: private, no-cache,
must-revalidate`. Schreibmethoden liefern HTTP 405 mit `Allow`-Header; der
XML-Parser akzeptiert weder DTDs noch Entitäten und begrenzt Request-Größe
(`caldav.max_xml_bytes`), Elementanzahl (`caldav.max_xml_nodes`) und Tiefe
(`caldav.max_xml_depth`). Ungültige Anmeldeversuche sind pro Konto/IP
ratenbegrenzt; Kalenderfeed-Tokens mit `calendar:feed` werden an `/dav/`
abgelehnt.

iCalendar-Feeds bleiben unter `/ical/...` und authentifizieren über den Token
im Link. Sie liefern `text/calendar; charset=utf-8`, einen deterministischen
`ETag`, `Cache-Control: private, no-cache, must-revalidate` und beantworten
Conditional GET mit `If-None-Match` durch HTTP 304. Widerrufene persönliche
Tokens und abgelaufene Legacy-Tokens werden abgelehnt; Feed-Tokens mit
`calendar:feed` sind von der allgemeinen JSON-API ausgeschlossen. Details zur
Authentifizierung stehen im Kapitel
[API-Authentifizierung](api-authentifizierung.md); die reproduzierbare
Client-Matrix und die verbleibende manuelle Geräteabnahme stehen in
[Kalender-Client-Kompatibilität](kalender-client-kompatibilitaet.md).

## Kalender und Veranstaltungen

| Methode | Pfad | Schutz | Zweck |
|---|---|---|---|
| `GET` | `/api/cal/city/{city}/{date}` | `auth:sanctum,api` | Kalenderdaten für Gemeinde und Monat |
| `GET` | `/api/quick-pick/{date}` | `auth:sanctum,api` | Schnellansicht für ein Datum |
| `GET` | `/api/kalender/monat/{date}` | `auth:sanctum,api` | Monatsansicht |
| `GET` | `/api/kalender/gottesdienst/{service}` | `auth:sanctum,api` | Details zu einem Gottesdienst im Kalenderkontext |
| `GET` | `/api/kalender/eintraege` | `auth:sanctum,api` | autorisierte Kalendereinträge für einen Zeitraum (maximal 366 Tage) mit Typ-, Quell-, Gemeinde-, Personen- und Tag-Filtern |
| `GET` | `/api/veranstaltungen/{calendar}/{start}/{end}` | `auth:sanctum,api` | Veranstaltungen und Serienvorkommen in einem Bereich; `raw.occurence_id` ist die materialisierte Vorkommens-ID |

`api.events.range` verwendet dieselbe zentrale Abfrage- und
Serienauflösung wie ICS-, CalDAV- und Embed-Ausgaben. Für jedes expandierte
Vorkommen wird eine materialisierte `occurences`-Zeile anhand der stabilen
Recurrence-ID zugeordnet; fehlt die Zeile für den angefragten Zeitraum – etwa
außerhalb des rollierenden Materialisierungshorizonts –, legt der Endpunkt sie
bedarfsgerecht an. Daher liefert `raw.occurence_id` auch bei Serien und
außerhalb des Horizonts eine gültige Vorkommens-ID und bleibt für unveränderte
Geschwistervorkommen bei Ausnahmeänderungen stabil. Die Zeilen werden beim
Anlegen, Verschieben, Überschreiben und Löschen von Serienausnahmen automatisch
reprojiziert und materialisiert; auch außerhalb des rollierenden Horizonts
bedarfsgerecht angelegte Vorkommen werden dabei bereinigt, wenn sie durch eine
Ausnahme entfallen, und behalten bei Verschiebungen ihre IDs. Parallele
Materialisierungen werden je Gottesdienst transaktional serialisiert und über
konfliktbehandelte Inserts abgesichert (`EventApiFeatureTest`,
`RecurrenceExceptionApiFeatureTest`, `RecurrenceMaterializationFeatureTest`,
`OccurrenceMaterializationConcurrencyFeatureTest`,
`RecurrenceKeyMigrationFeatureTest`).

## Gottesdienste

| Methode | Pfad | Schutz | Zweck |
|---|---|---|---|
| `GET` | `/api/servicesByDayAndCity/{day}/{city}` | `auth:sanctum,api` | Gottesdienste eines Tages und einer Gemeinde |
| `GET` | `/api/user/{user}/services` | `auth:sanctum,api` | Gottesdienste einer Person |
| `GET` | `/api/service/{service}` | `auth:sanctum,api` | Detailansicht eines Gottesdiensts |
| `PATCH` | `/api/service/{service}` | `auth:sanctum,api` | Gottesdienst aktualisieren |
| `DELETE` | `/api/service/{service:slug}` | `auth:sanctum,api` | Gottesdienst löschen |
| `POST` | `/api/service/{service}/assign` | `auth:sanctum,api` | Personen oder Dienste zuordnen |
| `POST` | `/api/service/{service}/recurrence-preview` | `auth:sanctum,api` | Serienexpansion mit Ferien-/Feiertagsregeln und Abdeckungswarnungen prüfen |
| `GET` | `/api/service/{service}/recurrence-exceptions` | `auth:sanctum,api` | dauerhafte Serienausnahmen auflisten |
| `POST` | `/api/service/{service}/recurrence-exceptions` | `auth:sanctum,api` | Absage, Verschiebung, Überschreibung oder Zusatztermin speichern |
| `DELETE` | `/api/service/{service}/recurrence-exceptions/{exception}` | `auth:sanctum,api` | einzelne Serienausnahme entfernen; Projektion und Materialisierung werden automatisch aktualisiert, unveränderte Geschwistervorkommen behalten ihre IDs |
| `GET` | `/api/gottesdienste/{date}/{cities}` | `auth:sanctum,api` | Monatsabfrage für mehrere Gemeinden |

## Liturgie und Texte

| Methode | Pfad | Schutz | Zweck |
|---|---|---|---|
| `POST` | `/api/liturgy/tree/save/{service}` | `auth:sanctum,api` | Sortierung des Liturgiebaums speichern |
| `POST` | `/api/liturgy/service/{service}/import/{source}` | `auth:sanctum,api` | Liturgie aus Quelle importieren |
| `POST` | `/api/liturgy/service/{service}/blocks` | `auth:sanctum,api` | Liturgieblock anlegen |
| `PATCH` | `/api/liturgy/block/{block}` | `auth:sanctum,api` | Liturgieblock ändern |
| `DELETE` | `/api/liturgy/block/{block}` | `auth:sanctum,api` | Liturgieblock löschen |
| `POST` | `/api/liturgy/block/{block}/items` | `auth:sanctum,api` | Liturgieelement anlegen |
| `PATCH` | `/api/liturgy/item/{item}` | `auth:sanctum,api` | Liturgieelement ändern |
| `DELETE` | `/api/liturgy/item/{item}` | `auth:sanctum,api` | Liturgieelement löschen |
| `POST` | `/api/liturgy/item/{item}/assign` | `auth:sanctum,api` | Verantwortliche für Element setzen |
| `GET` | `/api/liturgy/texts/list` | `auth:sanctum,api` | Liste liturgischer Texte |
| `POST` | `/api/liturgy/text/import` | `auth:sanctum,api` | Text aus Word importieren |
| `GET` | `/api/liturgy/sources/{serviceId}` | `auth:sanctum,api` | Importquellen für Liturgie |
| `GET` | `/api/texte/liste` | `auth:sanctum,api` | Liste liturgischer Texte |

## Lieder und Gesangbücher

| Methode | Pfad | Schutz | Zweck |
|---|---|---|---|
| `GET` | `/api/liturgy/songs` | `auth:sanctum,api` | Liedliste |
| `GET` | `/api/liturgy/songselect` | `auth:sanctum,api` | reduzierte Liedauswahl |
| `GET` | `/api/liturgy/songs/songbooks` | `auth:sanctum,api` | zugehörige Gesangbücher |
| `PATCH` | `/api/liturgy/songs/{song}` | `auth:sanctum,api` | Lied ändern |
| `GET` | `/api/liturgie/lied/{song}/noten/{verses?}/{lineNumber?}` | `auth:sanctum,api` | Noten-/Musikdarstellung |
| `GET` | `/api/liturgy/song/{songReferenceId}` | `auth:sanctum,api` | einzelnes Lied |
| `POST` | `/api/liturgy/songs` | `auth:sanctum,api` | Lied anlegen |
| `GET` | `/api/songbooks/colors` | `auth:sanctum,api` | Farbzuordnung für Gesangbücher |

## Personen, Teams und Gemeinden

| Methode | Pfad | Schutz | Zweck |
|---|---|---|---|
| `GET` | `/api/people/select` | `auth:sanctum,api` | Personenauswahl |
| `POST` | `/api/people/search/{searchString}` | `auth:sanctum,api` | Personensuche |
| `POST` | `/api/people/email` | `auth:sanctum,api` | Prüfen, ob eine E-Mailadresse bereits einer Person gehört |
| `POST` | `/api/people/activate/{user}/{city}` | `auth:sanctum,api` | Person für Gemeinde aktivieren |
| `GET` | `/api/teams/by-city/{city}` | `auth:sanctum,api` | Teams einer Gemeinde |
| `GET` | `/api/city/{city}/konfiapp-types` | `auth:sanctum,api` | KonfiApp-Typen einer Gemeinde |

## Urlaub, Pools und Vertretung

| Methode | Pfad | Schutz | Zweck |
|---|---|---|---|
| `POST` | `/api/absence/{absence}/set-checked` | `auth:sanctum,api` | Abwesenheit als geprüft markieren |
| `POST` | `/api/absence/{absence}/set-approved` | `auth:sanctum,api` | Abwesenheit genehmigen |
| `DELETE` | `/api/absence/{absence}` | `auth:sanctum,api` | Abwesenheit löschen |
| `GET` | `/api/pools/{pool}/poolmasters/{date}` | `auth:sanctum,api` | zuständige Poolmaster für Datum |
| `GET` | `/api/pools/mastered/{user}/{date}` | `auth:sanctum,api` | von Person betreute Pools |
| `GET` | `/api/absences/{absence}/poolmasters/period` | `auth:sanctum,api` und `update`-Berechtigung für die Abwesenheit | Poolmaster-Einsätze der betroffenen Person im Zeitraum |
| `GET` | `/api/funeral-availability/cities/{city}/pools` | `auth:sanctum,api` | aktive eigene Poolmaster-Dienste für die Gemeinde |
| `GET` | `/api/funeral-availability/pools/{poolmaster}/cities/{city}/{date}` | `auth:sanctum,api` | Verfügbarkeit der Poolmitglieder für einen Tag |
| `GET` | `/api/funeral-availability/pools/{poolmaster}/cities/{city}/pastors/{pastor}/context` | `auth:sanctum,api` | Anwesenheitsstatus und Kontaktdaten der zuständigen Person |
| `GET` | `/api/funeral-availability/pools/{poolmaster}/cities/{city}/pastors/{pastor}/after-duty` | `auth:sanctum,api` | Verfügbarkeitskalender nach Dienstende |

### Poolmaster-Einsätze im Abwesenheitszeitraum

`GET /api/absences/{absence}/poolmasters/period` erwartet die Abwesenheitskennung im Pfad sowie die inklusive Kalenderperiode als Query-Parameter:

| Parameter | Typ | Bedeutung |
|---|---|---|
| `from` | `YYYY-MM-DD` | Erster angezeigter Kalendertag in `Europe/Berlin` |
| `to` | `YYYY-MM-DD` | Letzter angezeigter Kalendertag in `Europe/Berlin`; muss gleich oder nach `from` liegen |

Der aufrufende Benutzer muss die zugehörige Abwesenheit bearbeiten dürfen. Die Antwort enthält nur Poolmaster-Einsätze für Pools, denen die betroffene Person angehört. Es werden Einsätze zurückgegeben, die den Abfragezeitraum ganz oder teilweise überschneiden; `start` und `end` enthalten jeweils den vollständigen gespeicherten Einsatzzeitraum.

```json
{
  "poolmasters": [
    {
      "id": 42,
      "pool_id": 7,
      "user_id": 12,
      "name": "Mara Beispiel",
      "start": "2026-06-10",
      "end": "2026-06-15"
    }
  ]
}
```

## Berichte, Tabs und Hilfsdienste

| Methode | Pfad | Schutz | Zweck |
|---|---|---|---|
| `MATCH GET,POST` | `/api/report/{report}/{step}` | `auth:sanctum,api` | Reportschritte |
| `GET` | `/api/tab/{tab}` | `auth:sanctum,api` | Tab-Inhalt |
| `GET` | `/api/tab/{tab}/count` | `auth:sanctum,api` | Zähler für Tab |
| `GET` | `/api/inbox` | `auth:sanctum,api` | Upload- oder Posteingangsübersicht |
| `GET` | `/api/ministries/list` | `auth:sanctum,api` | Dienstekatalog |
| `GET` | `/api/pixabay/query/{query}/{page?}` | `auth:sanctum,api` | Pixabay-Suche |
| `GET` | `/api/rites/find/{query}` | `auth:sanctum,api` | Suche in Kasualien |
| `DELETE` | `/api/occurence/{occurence}` | `auth:sanctum,api` | einzelnes Vorkommen löschen |


## Externe GraphQL-API und OAuth 2.0

Die interne JSON-API bleibt unverändert. Für neue externe Lesezugriffe steht
eine getrennte, versionierte GraphQL-Schnittstelle bereit; eine zusätzliche
allgemeine REST-API wird nicht eingeführt.

| Methode | Pfad | Schutz | Zweck |
|---|---|---|---|
| `POST` | `/api/graphql/v1` | Bearer mit Lesescope | autorisierte GraphQL-Leseabfragen (v1) |
| `GET` | `/api/graphql/v1/downloads/{token}` | opaker signierter Link; bei vertraulichen Dateien zusätzlich Bearer mit `documents:read` | private Datei streamen |
| `GET`/`POST` | `/oauth/authorize` | Web-Sitzung | OAuth-Zustimmung für Authorization Code mit PKCE |
| `POST` | `/oauth/token` | Client-Authentifizierung und PKCE; nur Header/Body, keine Query-Credentials | Authorization Code, Refresh und Client Credentials, transaktionale Einlösung |
| `POST` | `/oauth/revoke` | Client-Authentifizierung; nur Header/Body | OAuth-Token oder Token-Familie widerrufen |
| `POST` | `/oauth/introspect` | Client-Authentifizierung; nur Header/Body | tatsächlichen Tokenstatus prüfen |
| `GET`/`POST` | `/user/integrations` (und Unterrouten) | Web-Sitzung | eigene OAuth-Clients und Grants verwalten; organisationsbezogene Integrationen nur mit Adminrechten |

Die GraphQL-API kennt bewusst keine Mutations, Subscriptions oder
Schreibscopes. Details und Beispiele stehen in
[Externe GraphQL-API v1](graphql-api.md).

## Anmerkungen zur Pflege

- Öffentliche API-Routen dürfen nur mit ausdrücklicher fachlicher Begründung angelegt werden. Standard ist immer `auth:sanctum,api`.
- Die Route-Definitionen allein beschreiben noch nicht alle Validierungsdetails. Für Payloads und Seiteneffekte sind die jeweiligen Controller und Requests maßgeblich.
