[//]: # (TOC: 3. Architektur und Domänen)

# Architektur und Domänen

## Stack-Struktur

Der technische Rahmen besteht aus zwei Compose-Varianten:

- `compose.yaml` bindet den Laravel-Quellbaum für Entwicklung, Vite, Tests und den Manual-Container ein.
- `compose.production.yaml` verwendet ein versioniertes Anwendungsimage, Octane/Swoole, einen Asset-Snapshot und getrennte interne Netzwerke.

In beiden Varianten sind MariaDB, Redis, MinIO, Horizon und der Scheduler zentrale Abhängigkeiten. Caddy nimmt HTTP entgegen; Soketi ergänzt die WebSocket-Kommunikation. Serviceänderungen werden als schlanke Invalidierungen auf privaten Gemeinde-Kanälen übertragen. Der Browser lädt die betroffene Service-Repräsentation anschließend einzeln über die autorisierte API; nicht registrierte Ansichten verwenden einen Inertia-Fallback. Liturgische Jahreskalender werden bei fehlendem `liturgy/<yyyy>.json` beim ersten Zugriff automatisch von der Kirchenjahr-API geladen und im konfigurierten Storage abgelegt. Das [Installationskapitel](installation-docker.md) beschreibt den vollständigen Startablauf.

## Backend-Struktur

Das Projekt folgt im Kern einer Laravel-Struktur, nutzt aber mehrere projektweite Konventionen:

- Modelle liegen domänenorientiert unter `app/Models/`
- Web- und API-Controller sind getrennt
- Geschäftslogik wandert häufig in `app/Actions/`
- Modelle registrieren ihre Routen selbst über `registerRoutes()` und `registerApiRoutes()`

## Module und Abhängigkeiten

Die Verzeichnisse unter `app/` bilden keine durchgängig getrennten Laravel-Module.
Ein Teil benennt fachliche Bereiche, ein anderer Teil technische Aufgaben oder
Ausgabeformate. Die Zuordnung beschreibt die heutige Organisation des Codes:

| Codebereich | Aufgabe im aktuellen Aufbau | Typische Abhängigkeiten |
| --- | --- | --- |
| `routes/`, `Http/` | Web- und API-Einstiegspunkte, Validierung, Autorisierung und Antworten | Actions, Models, Services, Reports |
| `Actions/` | Anwendungsfälle und Schreibabläufe | Contracts, Models, Events, Rules |
| `Models/` | Eloquent-Persistenz, Beziehungen und daran gebundene Fachlogik | andere Models, Traits, Services und einzelne Integrationen |
| `Services/` | Gemeinsam verwendete Anwendungs- und Infrastrukturabläufe | Models; einzelne Services nutzen außerdem HTTP-Requests oder HTTP-Resources |
| `Integrations/`, `Calendars/`, `CalDAV/`, `DAV/`, `Imports/` | Externe Systeme, Kalenderprotokolle und Datenübernahme | Models, Services, Events |
| `Reports/`, `Liturgy/`, `Documents/`, `FileFormats/` | Berichte, liturgische Verarbeitung und Dateiausgaben | Models, Services und untereinander verwendete Ausgabehelfer |
| `UI/`, `HomeScreen/`, `HomeScreens/`, `Inputs/` | Menüs, Startseiten und spezialisierte Eingabeabläufe | Models, Services und teilweise Controller |
| `Events/`, `Listeners/`, `Observers/`, `Jobs/`, `Console/` | Reaktionen auf Änderungen, Hintergrundarbeit und Befehle | Models, Services, Events |

Ein typischer Schreibablauf beginnt an einer Route und einem Controller. Der
Controller prüft Zugriff und Eingaben und delegiert die Änderung an eine Action
oder einen Service. Diese arbeiten überwiegend mit Eloquent-Modellen. Eine
Antwort wird anschließend als Inertia-, API-, Report- oder Dokumentausgabe
erstellt.

Der Code hat dabei bereits mehrere Querschnittsverbindungen. Zum Beispiel
verwendet `Models/Service` neben Beziehungen und Hilfstraits auch
`LiturgyService`, `MinistryService`, die KonfiApp-Integration und DAV-Klassen.
Der `CalendarService` nimmt einen HTTP-Request entgegen und erzeugt
Kalender-Resources. `UI/Modules/PapierkorbModule` ruft eine Zugriffsmethode
des `PapierkorbController` auf. Diese Beispiele zeigen, dass Modelle und
Services keine rein fachlichen, von Laravel und der Ausgabe getrennten
Schichten sind.

### Geltende Architekturgrenzen

Für neue Änderungen sind folgende Grenzen verbindlich:

- Request-Validierung, HTTP-Status und Inertia- oder API-Resources bleiben an
  den HTTP-Einstiegspunkten. Actions und Models erhalten geprüfte Werte oder
  fachliche Objekte statt Controller und Request-Objekte.
- Models sollen keine Controller, Views, Reports oder Dokumente aufrufen.
  Direkte Integrationsaufrufe aus bestehenden Modellen sind bekannte
  Querschnittsverbindungen; neue Aufrufe sollen über Services oder
  Integrationsklassen laufen.
- Actions und Services kapseln Anwendungsabläufe. Sie sollen keine
  Controller-Implementierungen importieren.
- Fachliche Unterbereiche wie Kasualien, Abwesenheiten, Liturgie und Sitzplätze
  dürfen gemeinsame Models verwenden. Eigenständige, einander aufrufende
  Feature-Module sind damit noch nicht festgelegt.

Die erlaubte Abhängigkeitsrichtung ist damit:

| Von | Zu |
| --- | --- |
| `routes/`, `Http/` | `Actions/`, `Services/`, `Models/`, `Reports/`, `Documents/` |
| `Actions/`, `Services/` | `Contracts/`, `Models/`, `Events/`, `Integrations/` |
| `Models/` | andere Models, Traits, `Services/`, `Integrations/` |
| `Events/`, `Listeners/`, `Jobs/`, `Console/` | `Models/`, `Services/` |

### Explizite Modulregistrierung

Die CRUD-Modelle werden weder durch Scannen von `app/Models` noch durch
Ableitung aus Modell-, Controller- oder Klassennamen registriert. Die
verbindliche Liste steht in
[`config/model_modules.php`](../../../src/config/model_modules.php). Jeder
Moduleintrag deklariert vollständig und ohne Fallback:

- Modell, Web-/API-Controller, Verträge, Aktionen und Ereignisklassen,
- sämtliche Web- und API-Routen mit Routenname, HTTP-Methoden, URI und
  Controlleraktion,
- Inertia-Seiten für Index und Editor,
- Verwaltungsnavigation mit Titel, Gruppe, Icon, Zielroute und Berechtigung,
- Singular-, Plural-, Prop- und Routenschlüssel,
- Beziehungen für Index und Editor,
- Validierungsregeln,
- das Verhalten des leeren Editor-Modells (Standardwerte, leere Beziehungen
  und Namensfeld).

`App\Architecture\ModuleRegistry` validiert diese Deklarationen, bindet die
Verträge, registriert die Routen und liefert alle Metadaten an Controller,
Aktionen und `AdminModule`. Die frühere Basisklasse `App\Models\AbstractModel`
mit statischen Konventionsmethoden und -eigenschaften ist vollständig
entfernt. Die Modelle erben direkt von `Illuminate\Database\Eloquent\Model` und
verwenden nur noch ausdrücklich gewählte, kleine Traits (`HasFactory`,
`HasAttributeLabels` und bei Bedarf `HasNameLabel`) sowie eigene fachliche
Methoden und Accessoren.

`ModuleRegistryTest` erzwingt die Vollständigkeit aller Einträge, die
Übereinstimmung der deklarierten Routen mit den tatsächlich registrierten
Routen, die Abwesenheit der früheren Konventions-API und das Verhalten der
explizit konfigurierten leeren Editor-Modelle. Neue Module werden
ausschließlich in `config/model_modules.php` ergänzt; der Test schlägt bei
nicht registrierten oder unvollständigen Modulen fehl. `AutoModelsProvider`,
`RouteServiceProvider`, `routes/web.php` und `AdminModule` konsultieren
ausschließlich die Registrierung.

### Modulgrenzen und Kalender-Referenzstruktur

Der Kalender wird als Referenzmodul mit expliziten, typisierten Verträgen
aufgebaut. Die öffentlichen Bausteine liegen unter `app/Calendar`:

| Bereich | Verantwortung | Erlaubte Abhängigkeiten |
| --- | --- | --- |
| `Calendar/Contracts` | öffentliche Schnittstellen für Projektion, Abfrage und Zugriff | `Calendar/Data`, `Calendar/Enums` |
| `Calendar/Data` | frameworkfreie, migrationsfähige Wertobjekte | PHP, Carbon, `Calendar/Enums` |
| `Calendar/Enums` | fachliche Status- und Sichtbarkeitswerte | PHP |
| `Calendar/Projectors` | Übersetzung fachlicher Modelle in `CalendarEntryData` | Models, Contracts, Data, Enums |
| `Calendar/Services` | Projektion, Abfrage, Zugriff, Synchronisation | Contracts, Data, Models, Support |
| `Calendar/Support` | stabile Quellaliasse und Hilfsfunktionen | Models (nur Alias-Mapping) |

Das Modul `app/Calendar` darf nicht von HTTP-Controllern, Reports, Dokumenten,
UI-Modulen, Startseiten oder Console-Kommandos abhängen; Data- und Enums-Schicht
bleiben frei von Eloquent-, Datenbank- und CalDAV-Bibliotheken. Diese Regeln
werden von `CalendarModuleBoundaryTest` automatisiert geprüft. Neue Module
müssen ihre öffentlichen Verträge und Abhängigkeiten genauso explizit
deklarieren; gemeinsame Infrastruktur bleibt in `Support`, `Architecture` und
den vorhandenen Laravel-Providern. Die Umstellung ist keine bloße
Dateiverschiebung: bestehende Modelle behalten ihre Datenhoheit und werden
über Projectors in das Read Model übersetzt.

### Idempotente Projektion und Konsistenzprüfung

`CalendarProjectionService` gleicht registrierte Projectors (Konfiguration
`calendar.projectors`) mit `calendar_entries` ab. Pro Quelldatensatz und
Quellschlüssel werden fehlende Einträge angelegt, ausschließlich bei geändertem
`content_hash` aktualisiert (Revision +1, stabile UUID) und nicht mehr
gelieferte Einträge entfernt. Ein zweiter Lauf mit identischen Daten verändert
nichts. Schreibvorgänge laufen transaktional mit Zeilensperre; Fehler werden
nicht verschluckt.

Die Artisan-Befehle `calendar:rebuild`, `calendar:verify` und `calendar:repair`
unterstützen optional `--type` und `--source` (mit `--type`). `verify` schreibt
nicht und endet bei Drift mit Fehlerstatus; `repair` und `rebuild` stellen den
Sollzustand wieder her. Tests in
`tests/Feature/CalendarProjectionServiceFeatureTest.php` decken
Idempotenz, Revision/UUID-Erhalt, Änderungen, Löschungen, Drift und selektiven
Rebuild ab.

### Webkalender auf der zentralen Abfrageschicht

Der interne Webkalender (`CalController`, `Api\CalendarController` und
`CalendarService::buildMonthPayload`) liest Monats-, Tages-, Gemeinde- und
Schnellauswahldaten über `App\Services\CalendarWebQueryService`. Der Dienst
projiziert die relevanten Quellen in das Read Model und fragt autorisierte
Einträge über `CalendarQueryService` mit dem Zugriffskontext des Benutzers ab.
Das umfasst neben der Monatsübersicht auch die Einzelansicht
(`calendar.day`), die Tages-JSON-Route (`cal.day`), `api.calendar.byCityAndMonth`,
`api.calendar.quick-pick`, `api.services.byDayAndCity` und
`api.services.calendar.month`. Die bestehenden Tages- und Kartenstrukturen
(`liturgy`, `absences`, `services` je Gemeinde) bleiben unverändert;
Gottesdienst- und Abwesenheitsmodelle werden anschließend gebündelt geladen,
sodass keine N+1-Abfragen pro Termin entstehen. Gemeindeberechtigungen und
Sichtbarkeitswechsel wirken sofort, weil der Zugriffskontext pro Anfrage neu
aufgebaut wird.

`App\Observers\CalendarProjectionObserver` hält die Projektionen bei
Änderungen an `Service`, `Absence`, `Baptism`, `Funeral` und `Wedding` aktuell;
die automatische Projektion kann für Wartungs- oder Vergleichsläufe über
`CALENDAR_AUTO_PROJECT=false` deaktiviert werden. Der alte direkte
Abfrage-Code wurde aus `CalendarService`, `CalController`, `Api\CalendarController`
und `Api\ServiceController` entfernt; der ungenutzte Legacy-Controller
`CalendarController` sowie die verwaiste Route `cal.city` wurden gelöscht.
Auch das veraltete `Day`-Modell und `day_id` wurden vollständig entfernt:
Datum und Uhrzeit eines Gottesdienstes liegen ausschließlich in
`services.date`/`services.time`; Tagesansichten und Tages-APIs arbeiten mit
Datumszeichenketten.
Tests in `tests/Feature/CalendarWebQueryFeatureTest.php` decken Gemeinde- und
Berechtigungswechsel, private Abwesenheiten, Monatsgrenzen/Zeitzonen, die
Tages- und Schnellauswahlrouten sowie die konstante Abfragezahl ab.

Terminserien werden über `RecurrenceMaterializationService` innerhalb des
rollierenden Horizonts (`calendar.recurrence_horizon_months`,
`calendar.recurrence_past_months`, `calendar.recurrence_max_occurrences`)
materialisiert. Jede von der Anwendung materialisierte Zeile trägt in
`occurences.recurrence_key` die stabile Recurrence-ID der Serie bzw. bei
Zusatzterminen `add-<id>`. Die Migration `2027_01_01_000000_add_recurrence_key_to_occurences_table`
ergänzt die Spalte, füllt alle Bestandszeilen über
`RecurrenceKeyBackfillService` deterministisch nach und setzt anschließend den
Unique-Index auf `(service_id, recurrence_key)`. Vorhandene Kennungen bleiben
erhalten; verschobene und zusätzliche Ausnahmen werden über ihre Zielzeiten
und die Serienexpansion zugeordnet. Nicht rekonstruierbare Altzeilen oder
Kollisionen erhalten die eindeutige Ersatzkennung `legacy-<id>`, sodass ihre
Datensatz-IDs erhalten bleiben und der Unique-Index den gesamten Altbestand
schützt. Die Spalte bleibt für Übergangsbestände technisch nullable, wird von
der Anwendung aber immer gesetzt; Altzeilen mit `NULL` oder `legacy-*` werden
bei einem regulären Abgleich über ihr Zeitintervall übernommen.

Die Migration `2027_01_02_000000_backfill_legacy_recurrence_exceptions`
überführt vor der Serienmigration manuell gelöschte Einzelvorkommen über
`LegacyRecurrenceExceptionBackfillService` in dauerhafte Absagen
(`kind = cancel`) in `service_recurrence_exceptions`. Sie läuft beim Upgrade
automatisch mit und kann über
`calendar:recurrence:backfill-legacy [--dry-run]` wiederholt oder geprüft
werden. Die Rekonstruktion vergleicht die historisch erwartete reine
Serienregel (`RecurrenceService::expandRule`, Europe/Berlin, DST, Dauer,
Ganztag, `COUNT`/`UNTIL` sowie bei unbefristeten Regeln der alte Horizont
1. Januar des Updatejahres plus fünf Jahre mit höchstens 5000 Vorkommen) mit
den vorhandenen `occurences`-Zeilen und bestehenden Ausnahmen. Fehlende
Vorkommen werden nur innerhalb einer belastbaren Serie ergänzt; führende
Lücken werden nur bei Serienbeginn innerhalb des rollierenden
Vergangenheitsfensters oder bei nachweislich älterem Zeilenbestand
rekonstruiert, nachlaufende Lücken nur bis zur aktuellen rollierenden
Obergrenze. Mehrteilige Serien mit Ferien-/Feiertagsausschluss, ungültigen
Zeilen, ohne verbleibende Vergleichszeilen oder mit weniger als zwei
vorhandenen Vorkommen werden übersprungen; einzelne Dienste ohne Wiederholung
(`rrule = ''`) beziehungsweise Serien mit genau einem erwarteten Vorkommen
werden bei fehlenden Vorkommenszeilen und ohne bestehende Ausnahme dagegen als
Absage (`cancel`) rekonstruiert. Bestehende Ausnahmen werden weder
überschrieben noch dupliziert, und `occurences`- sowie `services`-Daten
bleiben unverändert.
Nicht rekonstruierbar sind damit insbesondere manuelle Löschungen außerhalb
des damaligen Horizonts, bereits durch frühere Serien-Updates überschriebene
Ausschlüsse sowie Lücken, die nicht eindeutig von einem neuen
Ferienausschluss oder einem Horizontwechsel unterscheidbar sind. Die
Rekonstruktion ist idempotent und vorwärtsgerichtet; ein automatischer
Rollback lehnt die Migration ab, ein Rückfall erfolgt über das verifizierte
Datenbankbackup und das vorherige Image.

Der Abgleich ist idempotent, transaktional und je Gottesdienst über eine
Zeilensperre serialisiert; das Anlegen fehlender Vorkommen erfolgt als
konfliktbehandelter Insert/Upsert. Bestehende Vorkommen werden anhand ihrer
Kennung oder ihres Zeitintervalls wiederverwendet und nur bei geänderten Zeiten
aktualisiert; unveränderte Geschwistervorkommen behalten deshalb bei Anlage,
Verschiebung, Überschreibung oder Löschung einer einzelnen Ausnahme ihre IDs.
Der Abgleich erweitert sein Zeitfenster auf vorhandene Vorkommen und bereinigt
auch außerhalb des rollierenden Horizonts materialisierte Zeilen, wenn sie
durch eine Absage, Verschiebung oder gelöschte Ausnahme entfallen sind. Der
beobachtete Wechsel gilt für Anlage, Änderung und Wiederherstellung;
`calendar:recurrence:refresh` verlängert den Horizont idempotent. Dauerhafte
Serienausnahmen (`ServiceRecurrenceException`) werden bei Anlage, Änderung,
Wiederherstellung und Löschung automatisch über `CalendarProjectionObserver`
reprojiziert und materialisiert, ohne dass ein Aufrufer `projectSource()` oder
`sync()` von Hand anstoßen muss. Die Web- und API-Endpunkte zum Löschen oder
Ablösen einzelner Vorkommen legen ausschließlich die dauerhafte Ausnahme an
und überlassen Reprojektion und Materialisierung dem Observer; bei
verschobenen oder überschriebenen Vorkommen wird die Absage über die
ursprüngliche Recurrence-ID aus `recurrence_key` gebildet, mit
Ausnahmezuteilung als Rückfall für ältere Zeilen. Ferien- und
Feiertagsdaten werden über `HolidayDataImportService` und
`calendar:holidays:import` versioniert lokal importiert; anschließend werden
Serienvorkommen und Projektionen erneuert. Unsichere Serien mit
Ferienregeln erhalten im Export einen endlichen `UNTIL`-Horizont, und
konkrete Ferienausschlüsse fließen als `EXDATE` in das Read Model ein.
Ein nicht wiederkehrender Dienst mit dauerhafter Absage für seinen einzigen
Termin wird nicht als aktiver Haupt-Eintrag projiziert und erscheint damit
auch nicht als aktives VEVENT in ICS oder CalDAV; wird die Absage entfernt,
erzeugt die Reprojektion den Eintrag erneut. `EXDATE`- und `RDATE`-Angaben
werden ausschließlich zusammen mit einer `RRULE` serialisiert.
Tests in `tests/Feature/RecurrenceMaterializationFeatureTest.php`,
`tests/Feature/RecurrenceExceptionApiFeatureTest.php`,
`tests/Feature/RecurrenceExceptionIntegrationFeatureTest.php`,
`tests/Feature/RecurrenceKeyMigrationFeatureTest.php`,
`tests/Feature/LegacyRecurrenceExceptionMigrationFeatureTest.php`,
`tests/Feature/LegacyRecurrenceExceptionIntegrationFeatureTest.php`,
`tests/Feature/MigrationUpgradeFeatureTest.php`,
`tests/Feature/OccurrenceMaterializationConcurrencyFeatureTest.php` und
`tests/Feature/HolidayImportAndProjectionFeatureTest.php` decken Ausnahmen,
stabile Geschwister-IDs, automatische Reprojektion, UI-/API-Folgeaufrufe,
Alt-Ausschluss-Rekonstruktion, Backfill und Rollback,
MariaDB-Nebenläufigkeit, Horizont, Idempotenz und Ferienkorrekturen ab;
`./planer dev migration:test` führt die Migrationstests mit aus.

### Änderungshistorie und inkrementelle Synchronisation

Jede Projektion schreibt append-only Einträge in `calendar_entry_changes`
(`created`, `updated`, `deleted` inklusive Tombstones und geänderter
Attributnamen). `CalendarSyncService` gibt kalenderspezifische Tokens
(`calendar_sync_tokens`) mit monotoner Sequenz, Filter-Hash, Zugriffs-Hash und
Ablaufdatum aus. Änderungen seit einem Token werden in einer Transaktion bis
zu einer festen Sequenz gelesen; gelöschte Einträge, aus dem Filter gefallene
Einträge und nicht mehr sichtbare Einträge erscheinen als entfernte UUIDs.
Token-Invalidierung, abgelaufene Tokens, Filter-/Rechteänderungen oder
unbekannte Tokens verlangen eine dokumentierte Vollsynchronisation
(`fullResyncRequired`). `calendar:sync:prune` bereinigt Historie und Tokens
täglich; anschließend werden zu alte Tokens zuverlässig als ungültig erkannt.
Tests in `tests/Feature/CalendarSyncFeatureTest.php` decken Historie,
Tombstones, inkrementelle Deltas, Filter-/Rechtewechsel und Pruning ab.

### iCalendar-Serialisierung und Exportadapter

`App\Calendar\Serialization\ICalendarSerializer` erzeugt mit `sabre/vobject`
deterministische VEVENTs: stabile UIDs (Modell-UUID bzw. Quellschlüssel),
UTC-Zeitstempel für Zeittermine, exklusive `DTEND`-Daten bei Ganztagsterminen,
`CREATED`/`DTSTAMP`/`LAST-MODIFIED`, `SEQUENCE` aus der Revision sowie
`STATUS`, `TRANSP` und Kategorien. Die gleiche Eingabe liefert identische
Ausgabe und damit einen stabilen `ETag` (`ICalendarSerializer::etag`).
`ICalendarSerializer` unterstützt zusätzlich Serienmetadaten: `RRULE`,
`RDATE`, `EXDATE`, stabile Serien-UIDs über `series_uuid` sowie
`RECURRENCE-ID` für verschobene oder überschriebene Ausnahmen. Der
`ServiceProjector` übernimmt `rrule` und dauerhafte Ausnahmen in die
Projektion. `IcsFeedService` bündelt autorisierte Einträge zu einem
read-only ICS-Feed mit deterministischem ETag; `CalendarFeedResponseService`
ergänzt Cache-Control und Conditional-GET (`If-None-Match`/304).
`CalendarFeedService` verbindet Projektion, `CalendarQueryService` und
`CalendarAccessService` für die Legacy-Endpunkte unter `/ical/...`
(`ical.private`, `ical.byLocation`, `ical.absences`, `ical.export` und die
CalendarLinks). Die alten ICS-Blade-Templates wurden entfernt; bestehende
Abonnements behalten ihre bisherigen UID-Schemata (`{id}@{host}` bzw.
`{id}@absences.{host}`) über `ICalendarSerializer::serializeModelsWithUids`.
Zusatztermine einer Serie erhalten für Abonnements eine eigene, kollisionsfreie
UID; Serienausnahmen übernehmen dieselbe Serien-UID mit `RECURRENCE-ID` und
tragen selbst keine `RRULE`/`EXDATE`-Eigenschaften. Ganztägige Serien verwenden
durchgehend `VALUE=DATE` für `EXDATE`, `RDATE`, `RECURRENCE-ID` und `UNTIL`.
ICS- und CalDAV-Abfragen laden Serienmaster auch dann, wenn deren Beginn vor
dem eigentlichen Abrufzeitraum liegt (`CalendarQuery::includeRecurring`), damit
langlaufende Serien in Feeds und Kalenderverbindungen nicht ab dem zwölften
Monat verschwinden. Änderungen an Serienausnahmen erzeugen automatisch neue
Revisionen und damit neue ETags für den Feed, das Serienobjekt und
gegebenenfalls die Ausnahme; das Löschen einer Ausnahme stellt den vorherigen
Inhalt ohne Duplikate wieder her. Zusätzliche Testfälle in
`CalendarSerializationFeatureTest` und `CalendarClientCompatibilityFeatureTest`
prüfen diese Regeln, Legacy-UIDs, ETag-Stabilität, Conditional GET,
Token-Widerruf, langlaufende Serien und die semantische Transportkonsistenz
über ICS, CalDAV, JSON-API, Embed und Serienausnahmen inklusive `RDATE`
und `RECURRENCE-ID`. Die reproduzierbare Client-Matrix und die verbleibende
manuelle Geräteabnahme stehen in
[Kalender-Client-Kompatibilität](kalender-client-kompatibilitaet.md).

### Einheitliche Ausgabeschicht für Embeds, Berichte und JSON

`CalendarEventQueryService` bündelt die autorisierte Quellauswahl für alle
weiteren Kalenderausgaben. Er projiziert die benötigten Quellen, fragt die
zulässigen Einträge über `CalendarQueryService` und `CalendarAccessService` ab
und lädt erst danach die fachlichen Modelle für die bestehenden Ausgabeformate.
Serienvorkommen werden über `RecurrenceService` inklusive dauerhafter Ausnahmen
und Ferienregeln aufgelöst; `CalendarQuery` unterstützt dafür neben Zeitraum,
Gemeinden, Personen, Tags und Sichtbarkeit auch Orts-, Quell-ID- und
Serien-Master-Filter. Öffentliche Embeds nutzen den Gastkontext und damit nur
`PUBLIC`-Einträge; explizit für Abwesenheitsleser freigegebene Konten werden
über `viewableAbsenceUserIds` im Zugriffskontext nur für die jeweilige
Abwesenheitsquelle autorisiert.

Die Kalenderausgaben lesen über diese gemeinsame Schicht: `EmbedController`,
`EmbedWebBuilderReport`, `EmbedEventsTableReport`, `EmbedStreamingReport`,
`EmbedRegistrationReport`, `BillBoardReport`, `Announcements`/
`AnnouncementsReport`, `NewsletterReport`, `OfferingPlanReport`,
`EventListReport`, `Api\EventController`, der öffentliche Dienstplan- und
Dienstplan-Link, `BekanntgabenReplacer`, `TermineReplacer`,
`KasualienReplacer`, `StoryDisplayService`, der Podcast-Feed, die
QR-/Opfer-Ansichten, `StreamingTroubleshooterController`,
`Extranet\ServiceController`, `RegulatoryReportMail` sowie die Berichte (unter
anderem `PersonReport`, `ServiceExcelTableReport`, `ChildrensChurchReport`,
`EKDStatsReport`, `RitesReport`, `MinistryRequestReport`,
`SingleMinistryReport`, `BulletinReport`, `FuneralsRelativesReport`,
`ServicesBy*CSVReport`, `RegulatoryReport` und die
Kasualien-/Formularberichte). `ServiceProjector` projiziert dabei auch
Nicht-Gottesdienst-Termine (`event_class != service`), damit etwa einmalige
Veranstaltungen in `Announcements` und `EmbedWebBuilder` erhalten bleiben.
Die Kasualienlisten in `Announcements` ergänzen die zentral geladenen
Gottesdienste weiterhin über die Riten-Beziehungen (`Baptism`, `Wedding`,
`Funeral`); diese Riten sind keine eigenen Kalendertermine. Der
Serienfilter `excludeRegularWeekly` erkennt wöchentliche Regeln mit oder ohne
explizites `INTERVAL=1` (etwa `FREQ=WEEKLY;COUNT=2`) und blendet nur diese
regelmäßigen Wiederholungen aus, nicht einmalige Veranstaltungen.
Die bisherigen Routen, Filter, Ausgabeformate und Berechtigungsgrenzen bleiben
erhalten; ausgeblendete Termine werden in öffentlichen Embeds zuverlässig
ausgeschlossen, und signierte öffentliche Dienstanfrage-Links laden nur
öffentlich sichtbare Gottesdienste.

Bewusste Nicht-Kalender-Ausnahmen sind Schreibpfade sowie interne
Verwaltungs-, Planungs- und Arbeitslisten, die keine Kalenderdarstellung
exportieren: dazu gehören insbesondere die gezielte Speicherung von
Opferangaben über `CityController::savePublicOffering`, Dienstplanungs- und
Poolabfragen, Startseiten-Reiter, Admin-/Papierkorb-Listen, Abwesenheits- und
Benutzerverwaltung, Import-/Synchronisationsbefehle externer Integrationen
sowie `PublicController`-Statistikzähler. Sie dürfen nicht als Kalenderquelle
dienen; neue Lese- und Exportpfade müssen dagegen `CalendarQueryService` /
`CalendarEventQueryService` verwenden. Die statische Regressionsprüfung in
`tests/Feature/CalendarEmbedMigrationFeatureTest.php` umfasst alle konkreten
Berichtsklassen unter `app/Reports` einschließlich `FuneralsRelativesReport`
sowie die umgestellten Embed-, Announcements-, Streaming-, Extranet- und
Mail-Pfade. Sie erkennt jede statische Verwendung von `Service`, `Occurence`,
`Absence` oder `Participant` außer `Service::mix` sowie direkte Tabellenabfragen
auf `services`, `occurences`, `absences` und `service_user`; dadurch fallen auch
`whereNull`, `whereDate`, `orderBy`, `pluck`, `first` und Relationen wie
`Participant::with('service')` auf. Weitere Tests prüfen Serienvorkommen,
Ausnahmen, ausgeblendete Termine, Serienmaster vor dem Zeitraum, objektbezogene
Abwesenheitsfreigaben, Newsletter-/Bekanntgaben-Ausgaben, Ad-Kanäle
(`Newsletter`, `Announcements`, `EmbedWebBuilder`), die echten Inhalte und
Sichtbarkeitsgrenzen von `FuneralsRelativesReport`,
`StreamingTroubleshooterController` und `RegulatoryReportMail` sowie stabile
Materialisierungs-IDs und die Abwesenheit direkter Abfragepfade in den
umgestellten Klassen.

### Bestehende Quellen als Projectors

Die fachlichen Quellen werden über eigene, in `config/calendar.php`
registrierte Projectors angebunden:

| Projector | Quellalias | Einträge |
| --- | --- | --- |
| `ServiceProjector` | `service` | Haupttermin je Gottesdienst/Ereignis mit Personen, Gemeinden, Ort und Tags |
| `AbsenceProjector` | `absence` | ganztägige private Abwesenheit mit Vertretungsbeteiligung |
| `BaptismProjector` | `baptism` | Taufgespräch (`prep`) und Jahrestag (`anniv`) |
| `FuneralProjector` | `funeral` | Trauergespräch (`prep`) und Jahrestag (`anniv`) |
| `WeddingProjector` | `wedding` | Traugespräch (`prep`) und Jahrestag (`anniv`) |

Haupttermine von Kasualien gehören ausschließlich zum Service-Eintrag;
Zusatzgespräche und Jahrestage erhalten getrennte `source_key`-Werte und stabile
Identitäten. Vertrauliche Riten werden als `confidential`, Abwesenheiten als
`private` klassifiziert; die Auslieferung erfolgt erst über die
berechtigungsabhängige Abfrage- und Darstellungsschicht. Änderungen an Pivots
(Teilnehmende, Gemeinden, Orte, Tags) fließen in den Content-Hash ein und lösen
bei der Reprojektion eine Revisionserhöhung aus. Die Projectors sind frei von
HTTP-, Request- und `Auth`-Abhängigkeiten und damit Octane-tauglich.

### Stabile Schnittstellen für Quellen, Beteiligung und Zugriff

Der Kalenderkern stellt drei voneinander unabhängige Verträge bereit:
`CalendarProjector` für fachliche Terminquellen, `CalendarEntryData` mit
typisierten Personen-/Gemeinde-/Orts-/Tag-Zuordnungen für Beteiligung sowie
`CalendarAccessEvaluator` für kontextbezogene Zugriffsentscheidungen. Der
`CalendarAccessEvaluator` wird von `CalendarAccessService` implementiert und
von Query-/Darstellungsschicht nur noch über den Vertrag verwendet, sodass
DAV-, Web-, Export- und Realtime-Adapter dieselbe Entscheidung nutzen können,
ohne von Eloquent-Modellen interner Services abzuhängen. Die bestehenden
DAV-, ICS-, JSON-, Embed-, Liturgie-, Extranet-, Troubleshooter-, Mail- und
Berichtspfade sind auf diese Verträge und den `CalendarEventQueryService`
umgestellt; die oben genannten internen Arbeitslisten und Schreibpfade bleiben
ausdrücklich außerhalb der Kalenderausgabe. Das Kalendermodul führt weiterhin
keine konkurrierende führende Event-Tabelle ein.

### Nativer CalDAV-Dienst

Der CalDAV-Endpunkt unter `/dav/` läuft vollständig im regulären
Laravel-Request-Lifecycle. `app/Http/Controllers/CalDAV/CalDavController`
verteilt OPTIONS, PROPFIND, REPORT, GET und HEAD auf die Dienste unter
`app/CalDAV`:

- `CalendarCatalogService` liefert stabile Kalender-Slugs und die bestehenden
  `CalendarConnection`-Einträge als typisierte `CalendarCollectionData`- und
  `CalendarObjectData`-Werte. `CalDavObjectService` erzeugt die Objekte aus dem
  zentralen Calendar Read Model über `CalendarFeedService`/`CalendarFeedQuery`
  und den `ICalendarSerializer`; bestehende `App-Models-*`-UIDs, `.ics`-URIs und
  Kalenderfilter bleiben kompatibel. Die früheren Kalender-Hilfsmethoden und
  das `HasDAVCalendarItems`-Interface wurden aus den Eloquent-Modellen entfernt,
  ebenso der alte `DAVCalendarItem`-Serializer.
- `ResourceResolver` löst die virtuelle Hierarchie Root, Principal,
  Calendar-Home, Collection und Objekt sicher auf und prüft die
  Eigentümerbindung an jedem Pfad.
- `DavXmlRequestParser` und `DavXmlResponseBuilder` verarbeiten XML
  namespace-bewusst über `DOMDocument`, lehnen DTDs/Entitäten ab und begrenzen
  Request-Größe, Elementanzahl, Tiefe sowie Multiget-Umfang.
- `DavPropertyService` erzeugt WebDAV-/CalDAV-Eigenschaften inklusive
  `supported-report-set`, Component-Set, `DAV:sync-token` und
  Conditional-Request-Metadaten; zustandsabhängige Collection-Eigenschaften
  werden erst bei Bedarf berechnet.
- `CalDavSyncService` berechnet inkrementelle Änderungen über persistierte
  Objekt-Snapshots (`calendar_dav_sync_snapshots`) und gibt kalenderspezifische,
  URI-förmige Sync-Tokens aus; gelöschte Objekte erscheinen als
  404-Tombstones. Filter- und Rechteänderungen ergeben sich aus dem Vergleich
  der autorisierten Objektbestände. `calendar-query` filtert Zeiträume bereits
  vor der Serialisierung, `calendar-multiget` und `GET`/`HEAD` lösen nur die
  angefragten Objekte auf.

`AuthenticateDavApiToken` prüft ausschließlich persönliche Sanctum- oder
übergangsweise gültige Legacy-API-Tokens, lehnt reine Kalenderfeed-Tokens ab
und begrenzt Fehlversuche. Die frühere SabreDAV-Integration und die
`sabre/dav`-Abhängigkeit sind entfernt; `sabre/vobject` bleibt als direkte
Abhängigkeit für iCalendar-Verarbeitung erhalten. `CalDavHttpFeatureTest`,
`CalDavAuthenticationFeatureTest`, `NativeCalDavFeatureTest` und
`CalDavProtocolComplianceFeatureTest` decken Discovery, Reports, Conditional
Requests, Read-only-Verhalten, XML-Sicherheit, Sync-Deltas, Mandantentrennung,
Cache-Header und die selektive Serialisierung ab. Die reproduzierbare
Protokoll- und Clientmatrix sowie die Evaluierung von CalDAVTester stehen im
Kapitel [Kalender-Client-Kompatibilität](kalender-client-kompatibilitaet.md).

### Terminserien, Ausnahmen und Schulferien

`RecurrenceService` expandiert `Service::rrule` über die bestehende
Recurr-Infrastruktur zu konkreten Vorkommen mit stabiler `recurrenceId`. Der
Zeitraumfilter wird auf die tatsächlichen Zeiten jedes Vorkommens angewendet:
ein in den Zeitraum verschobenes Altvorkommen bleibt enthalten, ein aus dem
Zeitraum heraus verschobenes oder abgesagtes Vorkommen fällt heraus.
(`Ymd\THis` der ursprünglichen lokalen Startzeit), DST-fester lokaler
Wanduhrzeit und Dauer. Individuelle Absagen, Verschiebungen, Eigenschafts-
Überschreibungen und explizite Zusatztermine werden dauerhaft in
`service_recurrence_exceptions` gespeichert; eine Verschiebung behält die
ursprüngliche `recurrenceId`, ein ausdrücklich hinzugefügter Termin bleibt auch
innerhalb der Ferien erhalten, eine Absage wird durch Neuprojektion nicht
wiederhergestellt.

Ferien- und Feiertagsdaten liegen lokal in `school_holiday_periods`,
`public_holidays` und `calendar_holiday_coverages` und werden ausschließlich
über `SchoolHolidayProvider`/`LocalSchoolHolidayProvider` gelesen – zur
Abfragezeit findet kein externer API-Aufruf statt. Jede Serie kann
`exclude_school_holidays`, `exclude_public_holidays` und ein Bundesland
konfigurieren (Default aus `calendar.vacation_state`). Ferienzeiträume gelten
inklusive erstem und letztem Ferientag und schließen mehrtägige Vorkommen bei
Überschneidung aus. Fehlt ein Abdeckungsnachweis für ein Bundesland/Jahr,
liefert die Expansion eine Warnung (`completeCoverage=false`) und behandelt den
Tag nicht fälschlich als bestätigten Nicht-Ferientag. Der Serieneditor bietet
die Ausschlussoptionen und die Bundeslandauswahl an; das Löschen oder Ablösen
eines einzelnen Vorkommens speichert über `RecurrenceExceptionService` eine
dauerhafte Absage (`service_recurrence_exceptions`), die auch bei späterer
Neuprojektion erhalten bleibt. Die Vorschau im Serieneditor nutzt den
autorisierten Endpunkt `POST /api/service/{service}/recurrence-preview`, der
`RecurrenceService` mit den Formularwerten expandiert und
Abdeckungswarnungen an die Oberfläche liefert.
`RecurrenceExceptionIntegrationFeatureTest`, `RecurrenceExceptionApiFeatureTest`
und `RecurrencePreviewFeatureTest` decken Absagen, Verschiebungen, Overrides,
Zusatztermine, erneute Expansion, Vorschau und Berechtigungen ab. Der
Serieneditor verwaltet die Ausnahmen über die autorisierte API. Tests in
`tests/Feature/RecurrenceServiceFeatureTest.php` decken wöchentliche Serien,
Ferienausschluss, explizite Zusatz-/Absage-/Verschiebungsausnahmen, fehlende
Abdeckung, gesetzliche Feiertage und DST ab.

### Einheitliche, autorisierte Abfrage

`CalendarQueryService` ist die einzige Leseschicht für Webkalender, Exporte
und künftige APIs. `CalendarQuery` beschreibt Zeitraum, Typen, Quelltypen,
Gemeinden, Personen/Rollen, Tags, Status, Belegt-Status und Sichtbarkeit als
typisierte Filter; die Überlappung verwendet `starts_at < ende` und
`ends_at > beginn` auf UTC-Zeitpunkten und damit auch korrekte Ganztags- und
DST-Grenzen.

`CalendarAccessService` erzeugt aus einem Benutzer oder Gast einen
`CalendarAccessContext`. Öffentliche Einträge sind für alle sichtbar, interne
nur für angemeldete Benutzer mit passender Gemeinde (oder ohne Gemeindebezug),
private/vertrauliche nur für Administrator:innen oder direkt Beteiligte. Die
gleiche Prüfung greift bei Filterabfragen und direktem UID-Zugriff; Filter
können die Autorisierung niemals erweitern. `CalendarPresentationService`
liefert die Darstellung und blendet Metadaten sowie Beteiligte für Gäste aus.
Tests in `tests/Feature/CalendarQueryServiceFeatureTest.php` decken Rollen,
Mandantengrenzen, IDOR/Direktzugriff, Filter, Grenzfälle und Darstellung ab.

Der autorisierte API-Einstieg `GET /api/kalender/eintraege` (`api.calendar.entries`)
nutzt diesen Query-/Access-/Presentation-Stack direkt: Er akzeptiert
`from`, `to` (maximal 366 Tage), optionale Typ-/Quell-/Gemeinde-/Personen-/Tag-
Filter und `busy`, setzt den Zugriffskontext aus dem angemeldeten Benutzer und
liefert ausschließlich die darstellbaren Einträge. Der Endpunkt ist durch
`CalendarEntryApiFeatureTest` abgesichert. Der JSON-Endpunkt
`api.events.range` (`Api\EventController`) nutzt ebenfalls die zentrale
Abfrage- und Vorkommensauflösung; die lokalen Kalenderfilter übertragen ihre
Einschränkungen auf `CalendarQuery`. Für jedes expandierte Vorkommen stellt
`CalendarEventQueryService` eine gültige materialisierte Vorkommens-ID bereit
und legt fehlende Zeilen für den angefragten Zeitraum anhand der stabilen
Recurrence-ID idempotent an, sodass `raw.occurence_id` auch außerhalb des
rollierenden Materialisierungshorizonts gültig bleibt und bei
Ausnahmeänderungen für unveränderte Geschwister stabil ist
(`EventApiFeatureTest`, `RecurrenceExceptionApiFeatureTest`).

### Kalenderrelevante Organisation und Zuständigkeiten

Die verbindlichen Kernentscheidungen und der stufenweise Migrationsplan stehen
in [ADR 001](adr/001-organisationsmodell.md). Danach bleiben Organisation,
Pfarrbezirk, Pfarramt, Veranstaltungsort/Gebäude, Zuständigkeit und
Einsatzpools fachlich getrennt: `Organization` trägt die stabile
Organisationsidentität ohne separates Statusfeld, `District` den datierten
Pfarrbezirk, `Parish` das Pfarramt als Büro- und Kontaktstelle, `Location` den
Veranstaltungsort bzw. Raum und ein künftiges `buildings` das physische
Gebäude. Gebäudename und -adresse werden in der Zielphase über datierte
`building_revisions` historisiert; `building_organization` datiert lediglich
Eigentum/Nutzung. Bezirke und Pfarramtsstellen werden nicht zusammengeführt,
sondern über die datierte Zuordnung `district_parish` verbunden;
`street_ranges` gehören fachlich zum Bezirk. Pools und `poolmasters` bleiben
Einsatzplanung ohne Organisationsrechte. Integrations- und
Werbekanal-Konfigurationen werden ausschließlich an Organisationen gebunden
(`organization_integrations` ohne Ortsbezug, `ad_channels.organization_id`).

In #336 umgesetzt sind die Schattenmodelle `organizations`, `districts`,
`organization_relations`, `district_organization`, `organization_user` und
`district_user` mit datierten Gültigkeitszeiträumen sowie die Modelle
`Organization` und `District`. `Organization` besitzt UUID, Typ, Name,
Nachfolgerbezug und eine eindeutige Zuordnung zur Legacy-Gemeinde
(`legacy_city_id`); `District` wird je Legacy-Pfarramt über das eindeutige
`legacy_parish_id` gespiegelt. Hierarchie, Nutzerzuständigkeiten und
Vertretungsrollen sind datiert (`valid_from`/`valid_to`). `OrganizationService::merge()`
schließt derzeit aktive `organization_user`-Zuordnungen sowie
`organization_relations` mit der alten Organisation als Kind und überträgt
aktive Benutzerzuordnungen; die vollständige, in ADR 001 festgelegte
Fusionssemantik für Eltern-/Kindbeziehungen, Bezirkszuordnungen,
Kalenderhistorie und Legacy-Gemeinderechte ist Ziel der Ausbauphasen.

`OrganizationBackfillService` übernimmt Gemeinden, `parent_id`-Hierarchien,
`city_user`, Pfarramtsbezirke, `district_organization` und `parish_user`
idempotent am Stichtag in die neuen Tabellen; die Migration stößt ihn beim
Upgrade an. Noch nicht umgesetzt sind Orts-/Gebäudeverweise, `district_parish`,
die Verlagerung der Straßenbereiche, eine Umstellung der Autorisierung auf
Organisationspivots oder eine Migration der Integrationsfelder; diese
Zielphasen sind in ADR 001 konkret abgegrenzt. Die Rollenmigration bildet
`city_user` (`r`/`w`/`a`) verbindlich auf `organization_user`
(`member`/`editor`/`admin`) ab und `parish_user` auf `district_user.member`;
vor dem Umschalten wird die Gleichwertigkeit der Fähigkeiten verglichen.
`city_user` und `parish_user` bleiben bis Phase D autoritativ.

Kalenderbezüge bleiben mehrwertig: `calendar_connection_city` und
`filters.cities` bestehen aus `city_id`/`connection_type`,
`calendar_entry_city` und `calendar_entry_location` aus mehreren Zuordnungen
je Eintrag. Im Zielbild ergänzen `calendar_connection_organization`,
`calendar_entry_organization` und `filters.organizations` die
Organisationsbindung, ohne die bestehenden Pivots durch Einzelspalten zu
ersetzen; Leser lösen Legacy-Gemeinden über `legacy_city_id` und
Nachfolgerketten auf. `CalendarQuery` unterstützt bereits `organizationIds`
und löst sie derzeit über `legacy_city_id` auf. Die kontextbezogene
Autorisierung aus #337 bleibt auf Policies/Gates und den bisherigen
Gemeinde-/Pfarramtsrechten aufgebaut, prüft jede Anfrage neu und ist unter
Octane/Horizon ohne prozessweiten Rechtexport ausgeführt. Tests in
`tests/Feature/OrganizationModelFeatureTest.php`,
`tests/Feature/OrganizationCalendarFilterFeatureTest.php`,
`tests/Feature/ContextualAuthorizationMatrixFeatureTest.php`,
`tests/Feature/OrganizationArchitectureContractFeatureTest.php` und
`tests/Architecture/OrganizationArchitectureDocumentationTest.php` decken
Backfill, Idempotenz, Vertretungen, Fusionen, historische Gültigkeit,
Kalenderfilter, Autorisierungsgrenzen, Code-/Schemaprüfungen und die
Dokumentationskonsistenz ab.
### Kalenderdefinitionen und externe Verbindungen

Kalenderfilter liegen in `calendar_definitions` (`CalendarDefinition`) mit
stabiler UUID, pro Eigentümer eindeutigem Slug, Titel, Farbe, Beschreibung,
Sichtbarkeit und JSON-Filterdefinition (`cities` mit `connection_type`,
`include_hidden`, `include_alternate`, `include_vacations`,
`include_rite_anniversaries`). Die bestehende Migration übernimmt alle
`CalendarConnection`-Einstellungen verlustfrei und verknüpft jede Verbindung
über `calendar_definition_id`.

`CalendarConnection` bleibt die Zugriffs-/Tokenkonfiguration für externe
Abonnements und CalDAV. Nach der Migration liest sie Filter und
Gemeinde-Verbindungsarten bevorzugt aus der Definition, mit den bisherigen
Feldern als kompatiblem Fallback. Die Ressourcen-URI verwendet den stabilen
Definitions-Slug und bleibt daher bei Titeländerungen gleich. Die Verwaltung
ist über `CalendarDefinitionPolicy` auf Eigentümer beschränkt; Formularanlage
und -änderung halten Definition und Legacy-Pivot synchron. Tests in
`tests/Feature/CalendarDefinitionFeatureTest.php` prüfen Filterübernahme,
Titelstabilität und Eigentümerrechte.

Rückwärtsabhängigkeiten sind unzulässig: Models und Actions nicht zu `Http/`,
`Reports/`, `Documents/`, `UI/` oder den Startseitenmodulen; Services nicht zu
`Http/Controllers/`.

Die Verantwortlichkeiten der wichtigsten Bausteine:

| Baustein | Verantwortung | Nicht verantwortlich für |
| --- | --- | --- |
| Controller | Autorisierung, Validierung, HTTP-Status, Inertia-/API-Antworten | Fachlogik, Persistenzdetails |
| Action | Ein klar umrissener Anwendungsfall mit Schreibzugriff | HTTP-Details, Ausgabeformate |
| Service | Wiederverwendbare fachliche oder infrastrukturelle Abläufe | Controller-Implementierungen |
| Model | Persistenz, Beziehungen, daran gebundene Fachlogik | Views, Reports, Dokumente |
| Report / Document | Aufbereitung und Ausgabe für den Benutzer | Schreibzugriff auf Fachdaten |

Für neue Anwendungsfälle werden HTTP-unabhängige Aktionen mit typisierten
Eingabeobjekten verwendet. Die Pilotimplementierung
`App\Actions\Service\UpdateService` nimmt einen expliziten `User`-Akteur, das
Zielmodell und `UpdateServiceData` entgegen, autorisiert über Policies,
validiert Beziehungsdaten und führt die Änderung transaktional aus. Sie kennt
weder Request noch Redirect und wird von Web- und API-Controller gemeinsam
genutzt; HTTP-spezifische Aufgaben wie Dateiuploads, Weiterleitungen und
Statuscodes bleiben in den Controllern. `UpdateServiceResult` beschreibt das
fachliche Ergebnis.

Alle fachlichen Aktionen unter `app/Actions/*` sind von HTTP-Details
entkoppelt: Sie enthalten weder `redirectTo()` noch Flash-Meldungen, Routen-
oder Request-Zugriffe. Sie prüfen den expliziten `User`-Akteur gegen Policies,
validieren ihre fachlichen Eingaben, führen Schreibvorgänge transaktional aus
und geben Modelle oder typisierte Ergebnisse zurück. Weiterleitungen,
Erfolgsmeldungen, HTTP-Statuscodes und JSON-/Inertia-Antworten werden
ausschließlich in den Web-/API-Controllern bestimmt; die Skelett-Generatoren
erzeugen ebenfalls HTTP-freie Aktionen. `ActionHttpIndependenceTest` sichert
diese Regel automatisiert ab. Die Rückgabe- und Eingaberückmeldungen werden
weiterhin über PHPDoc, DTOs und `tsconfig.json` typisiert.

## Transaktionen und Domänenereignisse

Kalenderrelevante Schreibpfade werden atomar ausgeführt und melden fachliche
Änderungen erst nach erfolgreichem Datenbank-Commit. Die gemeinsame
Transaktionshilfe `App\Actions\Concerns\RunsInTransaction` wird über
`AbstractAction` bereitgestellt; `UpdateService` nutzt denselben Vertrag.

| Schreibpfad | Atomare Einheit | Ereigniszeitpunkt |
| --- | --- | --- |
| Gottesdienst-Update (`UpdateService`) | Attribute, Slug, Defaults, Personen-/Dienst-, Tag-, Gruppen-, Gemeinde- und Werbebeziehungen, Diff | `ServiceUpdated` nach Commit |
| Gottesdienst-Löschen (`ServiceController`) | Soft-Delete samt abhängiger Modelllogik | `ServiceBeforeDelete` vor der Transaktion, `ServiceRealtimeChanged` nach Commit |
| Taufe, Trauung, Bestattung (`Actions/Rites`) | Stammdaten, Standardwerte des Gottesdienstes und zugehörige Pivots | fachliche Modellereignisse und `ServiceUpdated` nach Commit |
| Vertretungen (`Actions/Replacement`) | Vertretung und Benutzer-Pivot | `Created/Updated/DeletedReplacement` nach Commit |
| Abwesenheiten (`AbsenceController`) | Abwesenheit, Ersatzregeln und Beerdigungsverfügbarkeit | `AbsenceUpdated` nach Transaktionsende |
| Gemeinde, Pool | Stammdaten und Beziehungen | Modellereignisse nach Commit |

Alle Modellereignisse unter `app/Events/Models/` sowie `ServiceUpdated`,
`ServiceCreated` und `AbsenceUpdated` implementieren
`ShouldDispatchAfterCommit`. Dadurch werden Listener auch dann erst nach dem
Commit ausgeführt, wenn eine Aktion in eine äußere Transaktion eingebettet ist;
ein Rollback verhindert Seiteneffekte. Der Zustand von Gottesdiensten wird im
Update zusätzlich über `TracksChangesTrait` vor und nach der Änderung
verglichen, damit nur tatsächliche fachliche Änderungen ein Update-Ereignis
auslösen. Die Regressionstests liegen in
`tests/Feature/CalendarTransactionalEventsFeatureTest.php`.

### Zuverlässige Seiteneffekte und Outbox

Für kritische Seiteneffekte, die nicht verloren gehen dürfen, steht eine
persistente Outbox bereit. `OutboxService` legt Nachrichten mit Handler-Klasse,
JSON-Nutzlast, fachlichem Deduplizierungsschlüssel und Wiederholungszustand an;
`outbox:dispatch` stößt fällige Nachrichten über `ProcessOutboxMessage` an, und
der Scheduler führt den Versand jede Minute aus. Handler implementieren
`App\Contracts\Outbox\OutboxHandler` und müssen fachlich idempotent sein.
Fehlschläge erhöhen `attempts`, speichern `last_error`, planen einen
exponentiellen Wiederanlauf und wechseln nach `max_attempts` in den Status
`failed`, ohne die Ausnahme still zu verschlucken. `outbox:prune` entfernt
erfolgreich zugestellte Nachrichten nach 30 Tagen. Die Zustellung ist auch bei
einem vorübergehenden Queue-Ausfall wiederaufnehmbar, weil die Nachricht bis
zur erfolgreichen Verarbeitung in der Datenbank bleibt.

## Langlebige Worker (Octane und Horizon)

Die Anwendung läuft unter Octane/Swoole und verarbeitet Queue-Aufträge über
Horizon. Prozessweiter Zustand darf deshalb weder Benutzer:innen noch
Mandanten, Requests oder veraltete Einstellungen festhalten:

- Die Octane-Konfiguration aktiviert die Framework-Listener zum Zurücksetzen
  von Session, Authentifizierung, Cookies, Request-Binding und temporären
  Container-Instanzen. `OctaneStateIsolationFeatureTest` und
  `OctaneUserIsolationFeatureTest` prüfen aufeinanderfolgende Requests
  verschiedener Benutzer:innen im selben Worker.
- `OctaneStaticStateAuditTest` inventarisiert jede statische Schreiboperation
  und verweigert Einträge, die Benutzer- oder Request-Objekte tragen.
- HTTP-unabhängige Aktionen wie `UpdateService` binden den handelnden Akteur
  ausschließlich über Parameter und `Gate::forUser()`; sie schreiben weder in
  `Auth` noch in Request-Singletons. Der Regressionstest
  `OctaneActionContextIsolationFeatureTest` nutzt dieselbe Aktionsinstanz für
  berechtigte und unberechtigte Akteure.
- Queue-Aufträge wie `ProcessOutboxMessage` transportieren nur primitive IDs
  und laden ihren Zustand frisch aus der Datenbank. Die Outbox-Tabelle ist die
  dauerhafte Quelle, sodass Worker-Neustarts und Queue-Ausfälle keinen
  Fortschritt verlieren.

Die ersten beiden Grenzen werden durch `./planer dev architecture:check`
automatisiert in der isolierten Testumgebung geprüft. Der Test scannt explizite
PHP-Namespace-Referenzen in `Models/`, `Actions/` und `Services/` und löst
gruppierte Imports und Namespace-Aliasse auf. Damit werden neue Abhängigkeiten
von Models und Actions zu HTTP-, Report-, Dokument- und UI-Modulen sowie neue
Service-Abhängigkeiten zu Controllern erkannt. Dynamische Klassenauflösung,
Laufzeitregistrierung und indirekte Aufrufe sind nicht Teil dieser Prüfung.

Bekannte Ausnahmen und Querschnittsverbindungen im Bestand:

| Stelle | Verbindung | Begründung |
| --- | --- | --- |
| `Models/People/User.php` | `App\\HomeScreens\\AbstractHomeScreen` | `getHomeScreen()` löst die gespeicherte Startseiten-Auswahl auf; im Architekturtest datei- und klassengenau erlaubt. |
| `Services/CalendarService.php` | `Illuminate\\Http\\Request`, `App\\Http\\Resources\\...` | Historische Vermischung von Kalenderlogik und HTTP-Ressourcen; neue Dienste sollen Requests nicht entgegennehmen. |
| `UI/Modules/AdminModule.php`, `UI/Modules/PapierkorbModule.php` | `App\\Http\\Controllers\\PapierkorbController` | UI-Module rufen eine bestehende Zugriffsmethode des Controllers auf; langfristig in eine Service-Abfrage überführen. |
| `Models/Service.php` | `LiturgyService`, `MinistryService`, KonfiApp-Integration, DAV-Klassen | Gewachsene Fachlogik im Modell; neue Aufrufe bitte über Actions/Services. |

Der Architekturtest prüft außerdem, dass jeder dokumentierte Ausnahmeeintrag
noch tatsächlich eine Referenz enthält; veraltete Einträge lassen den Test
fehlschlagen. Zwei weitere Ratchets ergänzen die Grenzprüfung:
`CircularDependencyTest` meldet neue zirkuläre Abhängigkeiten zwischen den
Architekturschichten (64 Bestandszyklen in `quality/architecture-cycles.txt`),
`DomainDependencyTest` verhindert neue Querverbindungen zwischen den
Fachordnern unter `app/Models` (41 Bestandskanten in
`quality/architecture-domain-edges.txt`). Beide Dateien dokumentieren nur
Altlasten; neue oder veraltete Einträge lassen den Lauf fehlschlagen.

Ein Zyklus wurde dabei konkret abgebaut: Die YouTube-Aktualisierung lag früher
im Konstruktor des Events `ServiceUpdated` und erzeugte damit die Abhängigkeit
`Events → Integrations`. Sie läuft jetzt im automatisch erkannten
`App\Integrations\Youtube\ServiceUpdatedListener`; das Event enthält nur noch
Daten. Die verbleibenden Zyklen sind gewachsene Querschnittsverbindungen und
werden über die Ratchets nicht vergrößert. Dynamische Klassenauflösung, Laufzeitregistrierung und indirekte
Aufrufe bleiben bewusst außerhalb der automatisierten Prüfung und werden im
Review begutet. Die Namens- und Schichtkonventionen stehen in
[`src/AGENTS.md`](../../../src/AGENTS.md).


### Getrennte externe Read-only-GraphQL-API

Die externe GraphQL-v1-Schnittstelle unter `/api/graphql/v1` ist von der
internen frontendgebundenen API getrennt. Sie verwendet `webonyx/graphql-php`
und baut das ausführbare Schema ausschließlich aus der versionierten SDL
`src/graphql/schema-v1.graphql` auf; Eloquent-Modelle und Relationen werden
nicht automatisch veröffentlicht. Die Bausteine unter `app/GraphQL` hängen
nicht von HTTP-Controllern ab und nutzen die zentralen Kalender-Read-Models,
Organisationsgrenzen, Policies sowie den gemeinsamen Dokumentartefakt- und
Downloadservice. Request-isolierte Resolver-Kontexte, autorisiertes
Batch-Loading, Mengen-, Komplexitäts-, Zeit- und Ratenlimits sichern den
Betrieb unter Octane ab. Die verbindlichen Entscheidungen stehen in
[ADR 008](adr/008-externe-graphql-api.md) und
[ADR 009](adr/009-oauth-tokens-und-dateidownloads.md); die
Entwicklerdokumentation mit Abfragen, Auth-Beispielen und Fehlercodes steht im
Kapitel [Externe GraphQL-API v1](graphql-api.md).

### Werkzeugwahl

Für die Architekturprüfung wird bewusst kein eigenes Pest-Architecture-Plugin und
kein Deptrac eingesetzt. Der vorhandene `ModuleDependencyTest` erfüllt dieselben
Zwecke mit einem PHPUnit-basierten Token-Scanner:

- Er löst Importe, gruppierte `use`-Anweisungen, Namespace-Aliasse und fully
  qualified Namen auf — auch eine Pest-Architektur-Regel könnte nicht mehr
  prüfen.
- Er läuft über denselben kanonischen Befehl `./planer dev test` beziehungsweise
  `./planer dev architecture:check` in der isolierten SQLite-Testumgebung. Ein
  zweiter Testrunner und eine zweite Konfigurationsdatei würden die
  Qualitätskette nur verzweigen.
- Die Regeln sind als PHP-Daten deklariert und damit im selben Review sichtbar
  wie ihre Ausnahmen. Deptrac würde eine zweite, getrennt zu pflegende
  Konfiguration und eine eigene Baseline einführen.
- PHPStan mit Shipmonk-Rules prüft zusätzlich ungenutzten Code und
  Abhängigkeitsverwendungen auf Ausdrucksebene.

Die Entscheidung ist eine Werkzeugwahl, kein Verzicht auf die Prüfung: Alle
dokumentierten Grenzen werden automatisiert überwacht, und neue Regeln werden
im selben Test ergänzt.

## Dokumentenpipeline und unveränderliche Artefakte

`DocumentArtifact` und `DocumentArtifactService` speichern erzeugte Dokumente
(UUID, Eigentümerbezug, Typ, MIME-Typ, Objektspeicherpfad, Größe, SHA-256 und
Metadatensnapshot) über den konfigurierten privaten Storage
(`DOCUMENT_ARTIFACT_DISK`, Standarddisk bzw. in Produktion MinIO) und nicht
über direkte öffentliche Dateipfade. Gespeicherte Artefakte sind unveränderlich:
Das Modell verweigert Aktualisierungen und Löschungen; `verify()` und `read()`
prüfen Größe und Prüfsumme vor jedem Zugriff und lehnen manipulierte Inhalte
ab. Zugriffe laufen über `DocumentArtifactPolicy` und den authentifizierten,
integritätsgeprüften Download-Endpunkt `documents.artifacts.download`;
Ersteller:innen, Gemeindeberechtigte und Super-Administrator:innen werden
unterschieden, fremde Artefakte liefern 403/409. Aufbewahrung und Bereinigung
erfolgen ausschließlich über `documents:prune` bzw. `prune()`/`pruneExpired()`
mit Protokollierung. Die Umsetzungsdetails und die Einordnung von #154 und
#170 stehen in [ADR 007](adr/007-dokumentenpipeline-und-artefakte.md); Tests in
`tests/Feature/DocumentArtifactFeatureTest.php` und
`tests/Feature/DocumentArtifactAccessFeatureTest.php` decken Speicherung,
Checksumme, Snapshot, Manipulationserkennung, Unveränderlichkeit und Zugriff
ab.

## Zentrale Domänen

- **Gottesdienste und Veranstaltungen**: `Service`, Kalender, Mitwirkende, Werbung, Berichte
- **Kasualien**: Taufen, Trauungen, Beerdigungen
- **Benutzer und Rechte**: Personen, versionierte Rollen-/Berechtigungskonfiguration und Gemeindezuordnungen

Die fachliche Rollenstruktur liegt in `config/roles.php`. Der Befehl
`roles:sync` gleicht die konfigurierten Rollen und Berechtigungen idempotent mit
der Datenbank ab. Der Standard ist nicht destruktiv: unbekannte bestehende
Einträge werden nicht automatisch gelöscht. Anschließend stößt der Befehl
immer `permission:cache-reset` an, auch im Dry-Run, damit nach einem
Datenimport keine veralteten Rollen- oder Berechtigungsdaten im Cache bleiben.
Die Rolle `Super-Administrator:in` bleibt als Gate-Ausnahme erhalten.
- **Orte und Gemeinden**: Kirchengemeinden, Pfarrämter, Veranstaltungsorte, Sitzpläne
- **Urlaub und Vertretung**: Abwesenheiten, Pools, Poolmaster
- **Liturgie**: Bausteine, Lieder, Psalmen, liturgische Texte

## Sichtbarkeitsmodell des Urlaubsplaners

Die Pool-Mitgliedschaft (`pool_user`) und die Leseberechtigung für
Pfarrer:innen sind bewusst getrennt. Die zusätzliche Pivot-Tabelle
`pool_user_visibility` verbindet ein Benutzerkonto mit den Pools, deren
Pfarrer:innen es im Urlaubsplan sehen darf. Beide Fremdschlüssel löschen ihre
Pivotzeilen beim Löschen des jeweiligen Kontos oder Pools; die Kombination aus
`user_id` und `pool_id` ist eindeutig.

`User::getViewableAbsenceUsers()` setzt die serverseitige Vereinigungsmenge
zusammen. Sie umfasst die eigene Person, die bestehende Sichtbarkeit von
Mitarbeitenden und Gemeinden, gemeinsame Pools für Pfarrer:innen und
Diakon:innen sowie – bei `pfarrer_urlaub_lesen` – die Pfarrer:innen aus den
explizit zugewiesenen `visiblePools`. Ohne `manage_absences` wird weiterhin
keine Urlaubsplanliste geladen. Die Abfrage verwendet `groupable` nicht;
dieses Feld ist ausschließlich ein Darstellungsmerkmal des Vue-Urlaubsplaners.

Die Benutzerverwaltung synchronisiert `visiblePools` separat von `pools` und
filtert die Auswahl auf den Verwaltungsbereich des ausführenden Kontos. Die
API-Antwort des Urlaubsplaners enthält anschließend nur die autorisierten
Benutzer:innen und lädt deren normale Poolmitgliedschaften für die Anzeige.

Die zusätzliche Gottesdienstzuordnung zu Gemeinden liegt in `city_service`.
Jedes `(city_id, service_id)`-Paar ist datenbankseitig eindeutig. Die Migration
führt vor dem Anlegen des Constraints identische Altduplikate auf die Zeile mit
der kleinsten ID zurück; die fachliche Zuordnung bleibt dabei erhalten.

### Fachliche Historie und Workflow-Bausteine

`App\Models\DomainHistoryEntry` und `App\Audit\DomainHistoryService` führen
eine unveränderliche, nach Fachobjekt und Akteur getrennte Historie
fachlicher Entscheidungen und Statuswechsel. Sie ist bewusst von Security-Logs,
kurzlebigem Change Tracking und der technischen Kalender-Änderungshistorie
getrennt; Einträge dürfen nur über die Aufbewahrungsbereinigung
(`history:prune`, `DOMAIN_HISTORY_RETENTION_DAYS`, Standard 90 Tage) entfernt
werden. `App\Policies\DomainHistoryPolicy` schützt den Zugriff über das
jeweilige Fachobjekt. `App\Workflows\AbsenceState` kapselt die bestehenden
Abwesenheits-Integerstatus als typisiertes Enum mit Übergangsmatrix;
`AbsenceWorkflowHistoryObserver` protokolliert direkte Statuswechsel
automatisch. `App\Workflows\AbsenceTransitionService` autorisiert Übergänge
über `AbsencePolicy::transition`, führt sie transaktional und idempotent aus,
setzt Prüf-/Freigabedaten, schreibt die Historie genau einmal und löst
`AbsenceUpdated` nach dem Commit aus; API- und Web-Controller nutzen diesen
Pfad. `App\Workflows\OfferingSettlementState`,
`OfferingSettlementTransitionService`, `OfferingSettlementGuard` und
`OfferingSettlementPolicy` kapseln Statusübergänge, Historisierung,
Abschluss-Sperren und die konfigurierbare Korrekturfrist
(`OFFERING_SETTLEMENT_CORRECTION_DEADLINE_DAYS`, Standard 365 Tage);
`OfferingSettlementFinalizer` und `OfferingSettlementRevisionService` nutzen
sie. Tests in `tests/Feature/DomainHistoryWorkflowFeatureTest.php`,
`tests/Feature/AbsenceWorkflowTransitionFeatureTest.php` und
`OfferingSettlementFinalizationFeatureTest.php` decken Unveränderlichkeit,
Filterung, Aufbewahrung, Berechtigungen, Übergänge, Idempotenz und Fristen
ab.

### Service- und User-Entflechtung

Die fachlichen Verantwortlichkeiten von `Service` und `User` sind in
injizierbare Dienste unter `app/Services` und `app/Publications` ausgelagert.
Die bisherigen Modellmethoden bleiben als dünne Kompatibilitätsdelegation
erhalten, sodass bestehende Controller, Reporte, PDF-/ICS-Ausgaben, APIs und
Tests unverändert funktionieren:

- `ServicePresentationService` (Titel, Beschreibung, Ort, Zeit, Kasualien),
  `ServiceBroadcastService` (YouTube/Streaming) und
  `ServiceQrCodeService` (KonfiApp-QR) kapseln Ausgabe und Integration.
- `ServicePublicationService` synchronisiert Werbeeinstellungen über die
  expliziten AdConfig-Verträge; `AdScheduleService` löst Werbeläufe aus
  `Occurence` heraus und vergleicht Fälligkeits- und Bezugstag als
  Kalenderdaten (`Y-m-d`), damit Offset 0 und Tagesgrenzen in Newsletter,
  Bekanntgaben und Embeds nicht von der Uhrzeit abhängen. Die
  Architektur-Baseline-Kante `Calendar -> Ads` ist entfernt.
- `ServiceParticipantService` verwaltet Mitwirkende, Dienste und Credits,
  `ServiceOfferingService` die Opferlogik, `ServiceSeatingService` Sitzmodelle
  und Kapazitäten, `ServiceLiturgyService` liturgische Informationen und
  Prediger:innen sowie `ServiceRelatedCityService` zusätzliche Gemeinden.
- `UserSubscriptionService` verwaltet Abonnements und den
  Benachrichtigungs-Scope, `UserLeaveService` Abwesenheiten, Vertretungen,
  Poolverantwortung und Verfügbarkeit, `UserAccessService` Gemeindeberechtigungen
  und Schreibzugriffe und `UserMergeService` die Kontenzusammenführung.
  `UserCalendarConnectionService`, `UserCommentService` und `UserParishService`
  stellen die Kompatibilitätsbeziehungen bereit; `SettingsService` liefert die
  Einstellungsbeziehung.
- HTTP-unabhängige Gottesdienst-Aktionen (`CreateService`, `DeleteService`,
  `UpdateService`, `AssignServiceParticipants`, `ClaimPredicant`) enthalten
  Autorenprüfung, Transaktionsgrenzen und Ereignisse nach Commit.

Die Event/Worship-Schemaentscheidung bleibt gemäß ADR 005 bis zu einer
belastbaren Datenanalyse zurückgestellt; es wird keine vorschnelle führende
Event-Tabelle eingeführt. Tests in
`tests/Feature/ServiceParticipantServiceFeatureTest.php`,
`tests/Feature/ServiceOfferingServiceFeatureTest.php`,
`tests/Feature/ServiceSeatingServiceFeatureTest.php`,
`tests/Feature/ServicePublicationServiceFeatureTest.php`,
`tests/Feature/ServiceQrCodeIntegrationFeatureTest.php`,
`tests/Feature/ServiceLiturgyServiceFeatureTest.php`,
`tests/Feature/ServiceRelatedCityServiceFeatureTest.php`,
`tests/Feature/UserLeaveServiceFeatureTest.php`,
`tests/Feature/UserAccessServiceFeatureTest.php`,
`tests/Feature/UserRelationServicesFeatureTest.php` sowie die bestehenden
Service-, User-, Merge- und Aktions-Tests sichern die bisherigen Ausgaben,
Berechtigungen, Standardwerte und Delegationspfade ab.

## Soft-Delete-Domäne

Für `Service`, `Absence`, `Baptism`, `Funeral`, `Wedding` sowie fachlich abhängige `Replacement`- und `AdConfig`-Datensätze nutzt Pfarrplaner Soft Deletes.

Die fachliche Wirkung ist:

- normales Löschen verschiebt den Datensatz in den administrativen Papierkorb
- Standardabfragen zeigen diese Datensätze nicht mehr an
- bei angemeldeten Löschvorgängen wird das ausführende Benutzerkonto in `deleted_by` protokolliert
- Einträge bleiben 30 Tage im Papierkorb und werden danach täglich automatisch per `trash:prune` endgültig gelöscht
- Wiederherstellung und endgültiges Löschen laufen über eigene Admin-Flows

Bei `Service` werden die abhängigen Kasualien und `AdConfig`-Einträge mit soft-deleted; `Occurence` bleibt dagegen eine technische Projektion und wird beim Löschen entfernt und beim Restore neu aufgebaut.

Bei `Absence` werden die abhängigen `Replacement`-Datensätze mit soft-deleted und beim Restore wiederhergestellt.

Anhänge (`Attachment`) werden selbst nicht soft-deleted. Beim normalen Soft Delete des Elternobjekts bleiben ihre Datenbankeinträge und Dateien unverändert bestehen, damit sie beim Restore sofort wieder verfügbar sind. Beim `forceDelete()` des Elternobjekts werden die zugehörigen Attachment-Datensätze und ihre Dateien entfernt. Für Einträge im Papierkorb bleibt der normale Zugriff auf Anhänge gesperrt.

## Routing-Modell

- Web-Routen werden zentral geladen und um zusätzliche Teilrouten ergänzt.
- API-Routen liegen unter `routes/api/*.php`.
- Modelle können eigene Web- und API-Routen registrieren.

## Frontend-Modell

Das Frontend nutzt Inertia. Viele Seiten werden also serverseitig als Inertia-Responses erzeugt, während Vue die eigentliche Interaktion im Browser übernimmt.

Der Help-Button in der Topbar wird serverseitig mit einer Manual-Zuordnung versorgt und kann dadurch jetzt zwischen Benutzer- und Administratorhandbuch unterscheiden.

Die OpenAPI-Attribute in `app/Http/Controllers/Api` und
`app/Http/Controllers/Api/OpenApiSchemas.php` sind die Quelle für
`public/openapi.json`. `scripts/generate-openapi-types.mjs` erzeugt daraus
`resources/js/types/openapi.generated.d.ts` mit Schemata, Query-Verträgen und
einer typisierten Operationszuordnung; `./planer dev api:types:check` ist Teil
der Qualitätsprüfung. Die vorhandenen Vertragsdateien, insbesondere
`resources/js/types/calendarEntries.d.ts` und
`resources/js/types/recurrence.d.ts`, exportieren die generierten Typen.

Die API-Clients unter `resources/js/helpers/` kapseln die typisierten Aufrufe
für Kalendereinträge, Serien, Personen und Teams, Dienste, Startseiten-Reiter,
Abwesenheits-Workflow, Poolmaster-Zeitraum und Beerdigungsverfügbarkeit. Sie
akzeptieren den API-Getter des Mixins oder eine Axios-Instanz, validieren die
Antwortumschläge und werden direkt von den zuständigen Vue-Komponenten
verwendet. `types/apiErrors.d.ts` und `helpers/apiError.js` beschreiben
Validierungs- und API-Fehler einheitlich; `types/inertia.d.ts` enthält auch
den typisierten `errors`-Prop. Generierte Datumsfelder dokumentieren UTC für
`date-time`-Werte und `Europe/Berlin` für Kalendertage im Format `YYYY-MM-DD`;
die Umwandlung von Formularwerten bleibt in `helpers/plannerDates.js`.

Für die autorisierte Kalendereintrags-API liefert
`resources/js/helpers/calendarEntriesApi.js` die kompakte Filterschreibweise
und die Antwortliste. Der Serieneditor nutzt `helpers/recurrenceApi.js`. Die Kasualieneditoren
verwenden die gemeinsamen Bausteine `helpers/riteAutoSave.js`,
`composables/useRiteAutosave.js`, `components/RiteEditors/AutoSaveNotice.vue`
und die Dimissoriale-Teilkomponente für Offline-Entwürfe, Wiederherstellung,
Konflikt-/Fehleranzeige und Berechtigungsprüfungen. Der Composable übernimmt
die duplizierte Autosave-, Timer-, Online-/Offline- und Konfliktlogik der drei
Editoren; die Editoren stellen ihm nur Formularstand und Entwurfsübernahme
bereit. Autosaves senden den bekannten Serverstand als `_base_updated_at`; der
generische CRUD-Updatepfad antwortet bei einem zwischenzeitlichen Fremd-Update
mit HTTP 409 und `conflict: true`, ohne den lokalen Entwurf zu verlieren.
Vitest- und Feature-Tests decken Draft-Logik, Editor-Integration und
Konfliktfälle ab.

## Publikationsschicht

`App\Publications\PublicationService` trennt Freigabe, persistierten Status
(`pending`, `delivered`, `failed`, `withdrawn`), Deduplizierung, Rücknahme und
erneute Zustellung von der Auslieferung. `PublicationReleaseGuard` prüft die
Freigabe über die bestehende `AdConfigPolicy`, validiert Quelle und Kanal und
entfernt sensible Schlüssel aus Ziel- und Metadaten. Fehler markieren eine
Publikation als `failed` mit Fehlerursache; die Outbox wiederholt mit Backoff,
und `PublicationService::retry`/`retryFailed` planen fehlgeschlagene
Publikationen erneut ein. Zustellungen laufen idempotent über die bestehende
Outbox und konfigurierte `PublicationAdapter` (`config/publications.php`).
`LegacyAdConfigBridge` überführt bestehende `AdConfig`-Einträge in
datensparsame `PublicationPayload`-Snapshots (ohne interne Bemerkungen,
Teilnehmer- oder Kasualiennamen), dedupliziert nach Konfigurationsstand und
Payload und nimmt überholte Publikationen vor der neuen Zustellung zurück.
Anlegen, Ändern und Löschen von `AdConfig`, `UpdateService` und
`DeleteService` halten die Snapshots über den `LegacyAdConfigBridge` aktuell
beziehungsweise nehmen zugehörige Publikationen zurück. Die Story-Anzeige nutzt
`StoryDisplayService`, der aktive Vorkommen über `CalendarEventQueryService`
und `RecurrenceService` statt über direkte `Occurence`-Abfragen ermittelt,
Anzeigetext/-titel und Vorlauf aus dem
aktiven Publikations-Snapshot liest und zurückgenommene oder fehlgeschlagene
Publikationen ausblendet. Für die bestehenden Kanäle sind konkrete Adapter
(`StoryPublicationAdapter` und `CommuniAppPublicationAdapter`) konfiguriert;
der CommuniApp-Adapter nutzt die bestehende Integration und unterstützt
Zustellung und Rücknahme über die Outbox. KonfiApp, YouTube und
MailNotifications bleiben als eigenständige Integrationspfade erhalten;
interne Legacy-Kanäle (`bekanntgaben`, `newsletter`, `ppt`) werden weiterhin
synchron gerendert. Bestehende `AdConfig`/`AdChannel`-Felder bleiben in der
Übergangsphase kompatibel.

## Dokumentenpipeline

`App\Services\DocumentPipelineService` verbindet typisierte
`DocumentDataProvider` (darunter `ArrayDocumentDataProvider`) mit
spezialisierten `DocumentRenderer`-Implementierungen und speichert das Ergebnis
als unveränderliches `DocumentArtifact` über `DocumentArtifactService`. Der
Snapshot enthält Provider-Schlüssel, Renderer, Parameter und gelieferte Daten;
Prüfsumme und Größe werden beim Speichern ermittelt. Neben `HtmlDocumentRenderer`
und `BladeDocumentRenderer` stehen spezialisierte Renderer für
`PdfDocumentRenderer`, `WordDocumentRenderer`, `ExcelDocumentRenderer`,
`CsvDocumentRenderer` und `IcsDocumentRenderer` bereit; bestehende synchrone
Berichte bleiben kompatibel und können schrittweise über den Vertrag
angebunden werden. `OfferingSettlementFinalizer` legt die signierte
Opferurkunde zusätzlich als Artefakt (`offering_settlement`) samt Snapshot ab
und prüft dessen Prüfsumme (#154). Die Aufbewahrung erfolgt über
`DocumentArtifactService::prune()`/`pruneExpired()` gemäß
`config/documents.php` (`DOCUMENT_ARTIFACT_RETENTION_DAYS`, Standard 90 Tage,
`DOCUMENT_ARTIFACT_DISK` optional abweichende private Disk). Tests in
`tests/Feature/DocumentPipelineFeatureTest.php` decken Pipeline, Snapshot,
Integrität, HTML-, PDF-, Word-, Excel-, CSV- und ICS-Renderer sowie
Aufbewahrungsbereinigung ab. Der tägliche Befehl `documents:prune` bereinigt
abgelaufene Artefakte gemäß Retention-Konfiguration und protokolliert die
Bereinigung ohne Inhalte.

## Dokumentenerzeugung

Pfarrplaner erzeugt nicht nur HTML, sondern viele Ausgabeformate:

- PDF
- Word
- Excel
- HTML-Snippets
- Browser-basierte Renderings

Darum gehören Office-Bibliotheken, PDF-Rendering und Chromium-Laufzeit fest zur technischen Gesamtarchitektur.
