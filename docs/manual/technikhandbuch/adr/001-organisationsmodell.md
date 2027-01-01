[//]: # (TOC: 3.1 ADR 001 – Organisationsmodell)

# ADR 001: Organisationsmodell und historische Zuordnungen

- Status: Angenommen und abgenommen; Kernentscheidungen abschließend getroffen, #336 und #337 umgesetzt, weitere Ausbauphasen verbindlich festgelegt
- Bezug: #323, #334, #335, #336, #337, #177
- Umsetzung: `2026_12_31_050000_create_organizations_and_temporal_assignments`,
  `App\Services\OrganizationBackfillService`, `App\Services\OrganizationService`,
  `App\Calendar\Services\CalendarQueryService`, `App\Models\Organization`,
  `App\Models\District`

## Kontext und Bestandsaufnahme

Der Pfarrplaner verwendet heute mehrere Modelle, die organisatorische,
räumliche und personelle Sachverhalte vermischen:

| Bestand | Aktuelle Rolle | Problematische Vermischung |
| --- | --- | --- |
| `City` (`cities`) | Kirchengemeinde, Organisation (`is_org`, `parent_id`), Ort, Träger von Orten (`locations`), Pfarrämtern (`parishes`), Werbekanälen (`ad_channels`), Personenrechten (`city_user`), Abonnements (`subscriptions`), Heimatzuordnungen (`user_home`), Sichtbereichen (`user_scopes`), Teams (`teams.city_id`) und Sitzplätzen | Eine Zeile trägt gleichzeitig Identität, Hierarchie, Standort, Rechtsträger, Konfigurationsträger und Zugriffsgrenze |
| `Parish` (`parishes`) | Pfarramt / Pfarramt mit Anschrift, Kontakt, Gemeindename, Straßenbereichen (`street_ranges`) und Benutzerzuordnung (`parish_user`) | Pfarrbezirk (Zuständigkeitsraum) und Büro/Verwaltungseinheit sind nicht getrennt |
| `Location` (`locations`) | Kirche, Raum oder Veranstaltungsort mit `city_id`, Standardzeit, Sitzplan (`seating_sections`/`seating_rows`), Alternativort, Zusatztexten und Gottesdienstbezug (`services.location_id`) | Gebäude und Veranstaltungsort sind eine Zeile; Umzüge und Renovierungen sind nicht historisierbar |
| `City.parent_id` / `cities.is_org` | Hierarchie für Organisationen und Gemeinden | Nur eine aktuelle Baumkante, keine Gültigkeitszeiträume oder Fusionen |
| `city_user`, `parish_user` | Berechtigungen und Zuordnungen | Keine zeitlichen Zuständigkeiten; Änderungshistorie nur über allgemeines Change Tracking |
| `Pool`, `Poolmaster`, `pool_user`, `city_pool`, `pool_user_visibility` | Personaleinsatz und Sichtbarkeit | Fachliche Einsatzplanung, keine Organisationszugehörigkeit; `groupable` ist reine Darstellung; `poolmasters` trägt bereits `start`/`end` nur für Operativrollen |
| `AdChannel`, `AdConfig`, Integrationen | Kanäle und Zugangsdaten hängen an `City` | Konfiguration haftet an der Gemeindeidentität statt an einem konfigurierbaren Träger |

### Vollständige Inventur der Integrationen und Konfigurationsträger

Die Konfiguration liegt heute überwiegend direkt an `City`; Geheimnisse sind
dort über `$hidden` und `CityResource` vor Ausgabe geschützt.

| Integration / Kanal | Datenfelder und Tabellen | Schreibpfade | Lesepfade |
| --- | --- | --- | --- |
| Google/YouTube | `cities.google_auth_code`, `google_access_token`, `google_refresh_token`, `youtube_channel_url`, `youtube_active_stream_id`, `youtube_passive_stream_id`, `youtube_auto_startstop`, `youtube_cutoff_days`, `youtube_self_declared_for_children` | `GoogleApiController::auth()` (OAuth), `CityController`/`City`-Aktionen, `YoutubeIntegration::refreshAccessToken()` | `YoutubeIntegration`, `Models\Streaming\Broadcast`, `ServiceBroadcastService`, `UpdateYoutubeStream`, `CheckYoutube`, `UnpublishYoutubeBroadcasts`, `ServiceUpdatedListener`, `CityResource` (`hasGoogleToken`) |
| KonfiApp | `cities.konfiapp_apikey`, `konfiapp_default_type`; `services.konfiapp_event_type`, `konfiapp_event_qr` | `City`-Aktionen, `ServiceController`/`KonfiApp`-Listener, `ServiceQrCodeService` | `KonfiAppIntegration`, `ServiceCreatedListener`, `ServiceUpdatedListener`, `ServiceBeforeUpdateListener`, `ServiceBeforeDeleteListener`, `api.city.konfiAppTypes`, `KonfiAppQRReport` |
| CommuniApp | `cities.communiapp_url`, `communiapp_token`, `communiapp_default_group_id`, `communiapp_use_outlook`, `communiapp_use_op` | `City`-Aktionen, `CommuniAppIntegration`, `PushToCommuniApp`, `CommuniAppPublicationAdapter` über Outbox | `CommuniAppIntegration`, `PublicationService`, `LegacyAdConfigBridge`, `legacyAdConfig`/`AdConfig`-Pfade |
| OP/Online-Geplant | `cities.op_domain`, `op_customer_key`, `op_customer_token` | `City`-Aktionen | `OPEventsImport` für öffentliche Veranstaltungen |
| Werbekanäle und Publikationen | `config/ads.php`, `ad_channels` (`city_id`, `name`, `slug`), `ad_configs` je Gottesdienst; `publications`/`outbox_messages` | `CreateAdChannel`/`UpdateAdChannel`/`DeleteAdChannel`, `AdChannelController`, `AdConfig`-Aktionen, `PublicationService` | `City::getDefaultAdChannels()`, `City::getActiveAdChannels()`, `ServicePublicationService`, `StoryPublicationAdapter`, `CommuniAppPublicationAdapter` |
| Kalender und CalDAV | `calendar_connections` (`user_id`, `calendar_definition_id`, Filterflags), `calendar_connection_city` (`connection_type`), `calendar_definitions.filters.cities[].city_id`, `calendar_entries` mit `calendar_entry_city`/`calendar_entry_location` | `CalendarConnectionController`, `CalendarDefinition`-Aktionen, `CalendarProjectionService`, `CalendarSyncService` | `CalendarConnection`, `CalendarDefinition::connectionTypeForCity()`, `CalendarQueryService`, `CalendarWebQueryService`, `CalendarAccessService`, `CalDavObjectService` |
| Öffentliche Inhalte, Opfer und Podcast | `cities.public_events_calendar_url`, `homepage`, `podcast_title`, `podcast_logo`, `podcast_owner_name`, `podcast_owner_email`, `sermon_default_image`, Opferstandards, `default_offering_url`, `iban`, `bic`, `offering_certificate_email`, `electronic_offering_signatures` | `City`-Aktionen, `CityController` (Anhänge/Opfer), `OfferingSettlementFinalizer`, `OfferingSignatureService` | `PublicController`, `PodcastController`, `ServiceOfferingService`, `ServiceController`, `PublicOfferings`-Ansichten, `OfferingCertificateReport` |
| Benachrichtigungen und Zuordnungen | `subscriptions.city_id`, `user_home`, `user_scopes`, `teams.city_id`, `parishes.city_id`, `locations.city_id`, `services.city_id`, `city_service`, `baptisms.city_id` | `UserAccessService`, `UserController`, `UserSubscriptionService`, `UserMergeService`, `Service`-Aktionen, `ServiceRelatedCityService`, `Team`-Aktionen | `User::visibleCities`/`writableCities`, `Notification`-/`MailNotifications`-Listener, `CalendarAccessService`, `BestatterAbsenceExportService`, `CityPolicy`, `ParishPolicy`, `LocationPolicy` |

### Bestand und betroffene Schreib- und Lesepfade

**Schreibpfade**

- `City`: `Actions\City\CreateCity`, `UpdateCity`, `DeleteCity` sowie
  `CityController`/`Api\CityController`; Hierarchie über
  `City::setChildrenFromInput()` (`parent_id`), Anhänge/Bilder über
  `HandlesAttachedImageTrait`/`HandlesAttachmentsTrait`, OAuth-Tokens über
  `GoogleApiController`, Personenrechte über `UserAccessService` und
  `city_user`, Pfarramtszuordnungen über `UserController` und `parish_user`.
- `Parish`: `Actions\Parish\CreateParish`, `UpdateParish`, `DeleteParish`
  sowie `ParishController`/`Api\ParishController`; Straßenbereiche und
  CSV-Import über `Parish::importStreetsFromCSV()` und
  `StreetRange`-Aktionen.
- `Location`: `Actions\Location\CreateLocation`, `UpdateLocation`,
  `DeleteLocation`, `LocationController`/`Api\LocationController` sowie
  Sitzplanpfade in `SeatingSection`/`SeatingRow`.
- `Pool`: `Actions\Pool\CreatePool`, `UpdatePool`, `DeletePool` (inklusive
  `cities()->sync()`), Poolmitgliedschaften, `Poolmaster`-Zeiträume und
  `pool_user_visibility`.
- `AdChannel`, `AdConfig`, `CalendarConnection` und `CalendarDefinition`:
  Modulaktionen und Controller; zusätzlich `ServicePublicationService` und
  `LegacyAdConfigBridge` für Publikationen.
- `Service`: `city_id`, `location_id` und `city_service` werden über die
  Service-Aktionen und `ServiceRelatedCityService` geschrieben;
  Kalenderprojektionen entstehen über Projectors und Beobachter.

**Lesepfade**

- `Service::scopeInCities()` und `scopeInCitiesAndLocations()` erweitern
  `is_org`-Gemeinden auf Kindgemeinden; `CalDavObjectService` erweitert
  `parent_id` entsprechend.
- Kalender: `CalendarWebQueryService`, `CalendarQueryService` (`cityIds` und
  `organizationIds`), `CalendarAccessService`,
  `CalendarPresentationService`, `CalendarDefinition`, `CalendarConnection`.
- Rechte und Sichtbarkeit: `User::visibleCities`/`writableCities`,
  `UserAccessService`, `City::administeredBy()`, `CityPolicy`,
  `ParishPolicy`, `LocationPolicy`, `PoolPolicy`, `AdChannelPolicy`,
  `CalendarConnectionPolicy`, `CalendarDefinitionPolicy` sowie die
  Gemeinde-/Pfarramtsprüfungen in `ServicePolicy`.
- Fachliche Auswertungen: Berichte (insbesondere
  `EmbedContactLookupReport` über `StreetRange`), öffentliche Seiten,
  Podcast, Opferurkunden, Benachrichtigungen und
  `Organization`-/`District`-Schattenmodelle.

Bestehende Regressionstests sichern diese Pfade, insbesondere
`CityFeatureTest`, `CityApiFeatureTest`, `CitySecretExposureFeatureTest`,
`ParishFeatureTest`, `LocationFeatureTest`, `PoolFeatureTest`,
`PoolApiFeatureTest`, `CalendarConnectionFeatureTest`,
`CalendarDefinitionFeatureTest`, `CalendarQueryServiceFeatureTest`,
`CalendarWebQueryFeatureTest`, `CalDavHttpFeatureTest`,
`ContextualAuthorizationMatrixFeatureTest`,
`OrganizationModelFeatureTest`, `OrganizationCalendarFilterFeatureTest`
und `DatabaseSchemaContractTest`.

## Entscheidung

1. **Organisation, Pfarrbezirk, Ort, Gebäude und Zuständigkeit werden
   fachlich getrennt.**
   - `Organization` trägt eine stabile Identität (UUID, Typ, Name, rechtlicher
     Träger, Status, Gültigkeit) für Kirchengemeinde, Gesamtkirchengemeinde,
     Kirchenbezirk und Verbund. Hierarchie und Fusionen werden über datierte
     Zuordnungen und Nachfolgerbeziehungen abgebildet.
   - `District` beschreibt einen zeitlich gültigen Pfarrbezirk
     (Zuständigkeitsraum) mit Organisations- und Personenbindung.
   - `Parish` bleibt das Pfarramt als Büro- und Kontaktstelle mit Anschrift,
     Öffnungszeiten und Trägerbezug. **Bezirks- und Pfarramtsmodell werden
     nicht zusammengeführt und nicht durch ein gemeinsames Modell ersetzt.**
     Die beiden Modelle bleiben getrennt und werden über eine datierte
     Zuordnung `district_parish` (Rolle, `valid_from`/`valid_to`) verbunden;
     ein Pfarramt kann mehrere Bezirke betreuen und ein Bezirk kann im
     Zeitverlauf von wechselnden Pfarramtsstellen betreut werden. Die
     bestehende 1:1-Verknüpfung `districts.legacy_parish_id` ist ausschließlich
     der Kompatibilitätsschlüssel aus dem Backfill.
   - `Location` bleibt die buchbare und einem Gottesdienst zuordenbare
     Veranstaltungsort- bzw. Raumidentität mit Sitzplan, Standardzeit,
     Alternativort und Zusatztexten. **Gebäude und Räume werden nicht in
     einer Zeile vermischt; eine separate `rooms`-Tabelle wird nicht
     eingeführt.** Neu entsteht `buildings` als physisches Gebäude;
     `locations` erhält einen optionalen Verweis `building_id` und eine
     datierte Gültigkeit. Ein Gebäude kann mehrere Orte/Räume beherbergen, ein
     Ort gehört höchstens einem Gebäude an; Orte ohne Gebäude (Freiluft,
     Sonderort) bleiben zulässig. Ein Standortwechsel wird als Schließen des
     alten Ortes und Anlage eines neuen Ortes mit neuer Identität abgebildet,
     sodass historische Gottesdienste auf den alten Ort zeigen; Renovierung
     oder Umbenennung eines Gebäudes ändern die Identität nicht. Adress- und
     Besitzwechsel werden über datierte
     `building_organization`-Zuordnungen und die fachliche Historie nach
     ADR 003 nachvollziehbar gehalten.
   - Straßenbereiche (`street_ranges`) beschreiben die räumliche Zuständigkeit
     und gehören fachlich zum Pfarrbezirk. Bis zur Umstellung der Leser
     bleiben die Legacy-Felder kompatibel; der Zielzustand bindet sie an
     `districts`.
2. **Zeitliche Zuständigkeiten sind eigene, datierte Beziehungen.**
   Zuordnungen zwischen Organisationen, Bezirken, Orten und Personen erhalten
   `valid_from`/`valid_to` (Laravel-Pivots mit Zeitfenster, keine
   konkurrierenden domäneneigenen Verknüpfungstabellen). Eine Fusion schließt
   alte Zuordnungen am Vortag, verweist über `successor_organization_id` auf
   die neue Identität und überträgt aktive Benutzerzuordnungen auf den
   Nachfolger; historische Termine, Dokumente und Kalenderfilter bleiben den
   alten Identitäten zugeordnet. Vertretungen sind datierte Rollen
   (`deputy`) und keine Kopie von Rechten.
3. **Pools bleiben Einsatzplanung und erzeugen keine Organisationsrechte.**
   `Pool`, `pool_user`, `city_pool`, `pool_user_visibility` und
   `poolmasters` bleiben Bestandteil der Abwesenheits- und
   Vertretungsdomäne. Zeitliche `poolmasters`-Zeiträume sind operative
   Verantwortlichkeit und werden weder in `organization_user` noch in
   `district_user` gespiegelt; `groupable` bleibt reine Darstellung.
4. **Zugriffsschutz bleibt eine eigene Schicht.**
   Die heute an `city_user`/`parish_user` hängenden Rechte wurden in #337 als
   kontextbezogene Autorisierung (Capability, Scope, Objekt, Feld, Zeit und
   öffentliche Darstellung) geordnet und über Policies/Gates umgesetzt. Die
   neuen Organisations-/Bezirkszuordnungen ersetzen die bestehenden
   Berechtigungen nicht pauschal: Bis zur ausdrücklich geplanten Umstellung in
   Phase D bleiben `city_user`/`parish_user` die autoritative Quelle; die
   Organisationspivots begründen noch keine zusätzlichen Rechte.
5. **Integrationen werden an Konfigurationsträger gebunden.**
   Werbekanäle, YouTube-/KonfiApp-/CommuniApp-/OP-Zugänge und
   Kalenderkonfigurationen hängen langfristig an einer Organisation oder einem
   Ort als Konfigurationsträger, nicht an einer austauschbaren Anzeigezeile.
   Geheimnisse bleiben in geschützten Feldern (verschlüsselte
   Integrationskonfiguration) und werden nicht in Historien,
   Kalenderprojektionen oder öffentliche Darstellungen übernommen.
6. **Kalender und andere Lesemodelle konsumieren stabile Identitäten.**
   Kalenderdefinitionen, Kalendereinträge und Exporte referenzieren
   Organisations-/Orts-Identitäten langfristig als stabile Schlüssel;
   Anzeigenamen werden bei Bedarf aus dem aktuellen oder historischen Stand
   aufgelöst. Bestehende Gemeinde-IDs bleiben über die Kompatibilitätsschicht
   gültig, bis die Verbraucher umgestellt sind.

### Verbindliches Zielmodell

Das Zielbild ist entschieden; die Spalte „Stand“ trennt den bereits
umgesetzten Schattenbestand aus #336 von den noch auszuführenden Phasen.

```text
organizations (id, uuid, type, name, legal_name, valid_from, valid_to,
               successor_organization_id, legacy_city_id)              # #336 umgesetzt
organization_relations (id, parent_organization_id, child_organization_id,
                        relation_type, valid_from, valid_to)          # #336 umgesetzt
districts (id, uuid, type, name, valid_from, valid_to,
           legacy_parish_id)                                          # #336 umgesetzt
district_organization (id, district_id, organization_id, role,
                       valid_from, valid_to)                          # #336 umgesetzt
organization_user (id, organization_id, user_id, role, valid_from,
                   valid_to)                                          # #336 umgesetzt
district_user (id, district_id, user_id, role, valid_from, valid_to)  # #336 umgesetzt

district_parish (id, district_id, parish_id, role, valid_from,
                 valid_to)                                            # Zielbild, Phase C
parishes (id, city_id legacy, organization_id, contact fields, ...)   # organization_id Zielbild Phase C
street_ranges (id, parish_id legacy, district_id, name, odd/even
               bounds, ...)                                           # district_id Zielbild Phase D

buildings (id, uuid, name, address, zip, city, ...)                   # Zielbild, Phase C
building_organization (id, building_id, organization_id, role,
                       valid_from, valid_to)                          # Zielbild, Phase C
locations (id, city_id legacy, organization_id, building_id nullable,
           name, default_time, alternate_location_id, ..., valid_from,
           valid_to)                                                  # Zielbild, Phase C

organization_integrations (id, organization_id, provider, settings,
                           valid_from, valid_to)                      # Zielbild, Phase E
ad_channels (id, city_id legacy, organization_id, location_id nullable,
             name, slug)                                              # Zielbild, Phase E
calendar_connections / calendar_definitions / calendar_entries:
    zusätzlich stabile organization_id/location_id-Referenzen mit
    Kompatibilitätsauflösung über legacy_city_id                       # Zielbild, Phase E
```

Die Rollen in den Organisations-/Bezirkspivots bleiben fachliche
Zeichenketten (`member`, `deputy`, `owner`, `office`), keine
Spatie-Rollennamen; Policies bilden Fähigkeiten darauf ab. Pools
(`pools`, `pool_user`, `poolmasters`, `city_pool`, `pool_user_visibility`)
bleiben unverändert in der Einsatzplanung.

## In #336 umgesetzter Stand

Die Migration
`2026_12_31_050000_create_organizations_and_temporal_assignments.php` legt
genau die sechs Schattenmodelle an und ruft am Ende
`OrganizationBackfillService::backfill()` auf:

- `organizations`: `id`, `uuid` (eindeutig), `type` (Standard `parish`),
  `name`, `legal_name`, `valid_from`, `valid_to`,
  `successor_organization_id` (`nullOnDelete` auf `organizations`),
  `legacy_city_id` (eindeutig, `nullOnDelete` auf `cities`), Zeitstempel;
  Index auf `type`, `valid_from`, `valid_to`.
- `organization_relations`: `id`, `parent_organization_id`,
  `child_organization_id` (beide kaskadierend), `relation_type` (Standard
  `member`), `valid_from`, `valid_to`, Zeitstempel; eindeutige Kombination
  `(parent_organization_id, child_organization_id, relation_type, valid_from)`.
- `districts`: `id`, `uuid` (eindeutig), `type` (Standard `pastoral`),
  `name`, `valid_from`, `valid_to`, `legacy_parish_id` (eindeutig,
  `nullOnDelete` auf `parishes`), Zeitstempel.
- `district_organization`: `id`, `district_id`, `organization_id`, `role`
  (Standard `owner`), `valid_from`, `valid_to`, Zeitstempel; eindeutige
  Kombination `(district_id, organization_id, role, valid_from)`.
- `organization_user`: `id`, `organization_id`, `user_id`, `role` (Standard
  `member`), `valid_from`, `valid_to`, Zeitstempel; eindeutige Kombination
  `(organization_id, user_id, role, valid_from)`.
- `district_user`: `id`, `district_id`, `user_id`, `role` (Standard
  `member`), `valid_from`, `valid_to`, Zeitstempel; eindeutige Kombination
  `(district_id, user_id, role, valid_from)`.

Der `OrganizationBackfillService` übernimmt ausschließlich den Legacy-Bestand:
je `City` eine `Organization` (`association` bei `is_org`, sonst `parish`;
`legal_name` aus `official_name`; `legacy_city_id`), `parent_id`-Kanten nach
`organization_relations`, `city_user` nach `organization_user` (Rolle
`member`, `valid_from` = Tag des Laufs), je `Parish` einen `District`
(`legacy_parish_id`) mit `district_organization` (Rolle `owner` für die
Trägergemeinde) und `parish_user` nach `district_user` (Rolle `member`).
Wiederholungen am selben Stichtag sind idempotent. **Nicht umgesetzt** sind in
dieser Migration: `locations.organization_id`/`building_id`, `buildings`,
`district_parish`, eine Verlagerung von `street_ranges`, eine Änderung der
Regelmodelle `Organization`/`District` als Autorisierungsquelle, eine
Migration von Integrationsfeldern oder eine Umstellung der
Kalenderspeicherung.

`App\Models\Organization` und `App\Models\District` bieten `activeAt()`,
`Organization::forCity()`, Beziehungen zu Hierarchie, Bezirken und Personen
sowie `OrganizationService::assign()`, `OrganizationService::activeUsers()`
und `OrganizationService::merge()`. `merge()` schließt aktive Zuordnungen am Vortag, setzt `valid_to` und
`successor_organization_id`, überträgt aktive Benutzerzuordnungen und erhält
die alte Identität für historische Abfragen. `CalendarQueryService`
unterstützt `organizationIds` und löst sie derzeit über
`organizations.legacy_city_id` auf die Kalender-Gemeindezuordnung auf;
Organisationen ohne Legacy-Bezug liefern in diesem Filter noch keine Treffer.
`config/model_modules.php` registriert `organization` und `district` nur als
Modulmetadaten ohne Controller, Routen, Aktionen oder Vue-Seiten.

## Abgrenzung zu #336 und #337

- **#336 (umgesetzt):** Definiert und füllt die Schattenmodelle, bietet
  datierte Zuständigkeiten, Vertretungen und Fusionen im Service und
  ermöglicht den Kalenderfilter über `organizationIds` mit
  `legacy_city_id`-Kompatibilität. #336 ändert weder `City`/`Parish`/`Location`
  als führende Schreibmodelle noch Berechtigungen oder Kalenderspeicher.
  Die Tests `OrganizationModelFeatureTest` und
  `OrganizationCalendarFilterFeatureTest` sichern Backfill, Idempotenz,
  Vertretungen, Fusionen, Historie und den Kalenderfilter ab.
- **#337 (umgesetzt):** Definiert die kontextbezogene Autorisierung
  (Capability, Scope, Objekt, Feld, Zeit, öffentliche Darstellung) und die
  Kanalmatrix Web/API/Extranet/CalDAV/Realtime, bündelt technische
  Rollen-/Berechtigungskennungen in `RoleService` und sichert sofortigen
  Rechteentzug in `CalendarAccessService` sowie die Trennung von
  öffentlicher Darstellung und internen Rechten ab. Die bestehende
  `city_user`/`parish_user`-Berechtigung bleibt dabei kompatibel und
  autoritativ; die neuen Organisationspivots sind noch keine
  Autorisierungsquelle. #337 ist damit die Voraussetzung für Phase D, führt
  aber keine pauschale Rechteänderung durch.

## Migrationsplan (schrittweise, ohne Big-Bang)

1. **Phase A – Schattenmodell (umgesetzt in #336):** Die sechs Tabellen aus
   „In #336 umgesetzter Stand“ anlegen; bestehende Tabellen, APIs und
   Berechtigungen bleiben unverändert.
2. **Phase B – Backfill (umgesetzt in #336):** Gemeinden, Hierarchien,
   `city_user`, Pfarramtsbezirke, `district_organization` und
   `parish_user` idempotent übernehmen. Noch nicht übernommen werden Orte,
   Gebäude, `district_parish`, Straßenbereiche und Integrationen; deren
   Zuordnung erfolgt in den folgenden Phasen.
3. **Phase C – Kompatibilität und Orts-/Bezirksmodell (geplant, konkret
   abgegrenzt):**
   - Dual-Write in den bestehenden City-/Parish-/Location-Aktionen: neue oder
     geänderte Datensätze pflegen die Schattenzuordnung in derselben
     Transaktion (inklusive `Organization::forCity()`-Auflösung und
     Vergleichsjob für Abweichungen).
   - `buildings` und `building_organization` anlegen; `locations` um
     `organization_id`, `building_id`, `valid_from`/`valid_to` erweitern und
     bestehende Orte über `legacy_city_id` der Trägerorganisation zuordnen.
     Gebäude werden nur aus ausdrücklichen Stammdaten befüllt; alte Orte ohne
     Gebäude bleiben mit `building_id = null` gültig.
   - `district_parish` anlegen und aus `districts.legacy_parish_id` mit
     Rollenwert `office` und offenem Gültigkeitsende befüllen; `parishes`
     erhält `organization_id` aus `city_id`. Bestehende 1:1-Leser bleiben
     kompatibel, bis sie auf `district_parish` umgestellt sind.
4. **Phase D – Zuständigkeiten und Autorisierung umstellen (geplant):**
   - `street_ranges` um `district_id` erweitern und aus dem verknüpften
     `Parish` befüllen; `Parish::byAddress()`, `EmbedContactLookupReport` und
     `StreetRange`-Aktionen lesen zunächst dual mit Legacy-Fallback.
   - Policies und `UserAccessService` lesen zuerst die datierten
     `organization_user`-/`district_user`-Zuordnungen und fallen während der
     Übergangszeit auf `city_user`/`parish_user` zurück. Voraussetzung ist
     die grüne Matrix aus #337 sowie Vergleichstests für Berechtigungsentzug,
     Vertretungen und öffentliche Darstellung. Es werden keine Rechte
     pauschal erweitert oder entzogen.
5. **Phase E – Integrationen und Leser auf stabile Identitäten umstellen
   (geplant):**
   - `organization_integrations` für die Provider Google/YouTube, KonfiApp,
     CommuniApp und OP anlegen und die bestehenden `cities`-Felder atomar
     übernehmen; Geheimnisse werden verschlüsselt gespeichert und bleiben aus
     Historien und Projektionen heraus. `ad_channels` erhält
     `organization_id` (und optional `location_id`) neben dem kompatiblen
     `city_id`; `AdConfig` bleibt dienstbezogen.
   - Kalenderdefinitionen und -verbindungen schreiben zusätzlich stabile
     Organisations-/Orts-IDs; `CalendarQueryService`, `CalendarConnection`
     und `CalDavObjectService` bevorzugen diese IDs und akzeptieren weiterhin
     `city_id`/`organizationIds` mit `legacy_city_id`-Auflösung. Feature-Flags
     erlauben den Rückfall auf die Legacy-Leser.
6. **Phase F – Ablösung (geplant, nach dokumentierter Übergangsfrist):**
   Erst wenn alle Verbraucher umgestellt, Vergleichsjobs fehlerfrei und die
   Regressionstests grün sind, werden Legacy-Felder (`cities.is_org`,
   `cities.parent_id`, alte Pivots, doppelte Integrationsspalten) in einer
   eigenen, vorwärtsgerichteten Migration entfernt. Bestehende
   Datenbankmigrationen werden nicht umgeschrieben; neue Migrationen besitzen
   `up()` und `down()`. Ein vollständiger Rollback erfolgt über das vorherige
   Anwendungsimage zusammen mit dem verifizierten Datenbankbackup; Phasen mit
   Datenübernahme werden vorher gesichert und einzeln deployt.

## Kompatibilität, Berechtigungen, Octane und Horizon

- **Kompatibilität:** Alle bestehenden Routen, Ressourcen, API-Parameter
  (`city_ids`, `organization_ids`) und Legacy-Schlüssel bleiben während der
  Phasen gültig. `Organization::forCity()` und `legacy_city_id`/
  `legacy_parish_id` sind die Brücke; Anzeigenamen werden bei Bedarf aus dem
  historischen Stand aufgelöst. Keine Phase erfordert einen Big-Bang-Umbau.
- **Berechtigungen:** Policies und Spatie bleiben die Autoritätsquelle.
  `organization_user`/`district_user` begründen erst in Phase D Rechte;
  bis dahin gelten `city_user` (`r`/`w`/`a`), `user->visibleCities`/
  `writableCities` und `parish_user` unverändert. Entzug wirkt sofort, weil
  der Zugriffskontext pro Anfrage neu aufgebaut wird. `PoolPolicy` und
  `poolmasters` bleiben von Organisationsrechten getrennt.
- **Octane und Horizon:** Organisationszuordnungen, Hierarchien und
  Berechtigungen dürfen nicht in statischen Prozessvariablen oder
  langlebigen Singletons gecacht werden; jede Anfrage und jeder Worker lädt
  den aktuellen Stand aus der Datenbank. Queue-Aufträge (Outbox,
  Kalenderprojektion, Integrationen) transportieren ausschließlich primitive
  IDs und laden Modelle frisch, damit Worker-Neustarts und parallele
  Anfragen keine veralteten Mandanten- oder Rechtezustände sehen. Backfill
  und Fusionen laufen idempotent und transaktional; Seiteneffekte werden erst
  nach dem Commit über Outbox/Queue ausgelöst. Die bestehenden
  Octane-/Horizon-Regressionstests (`OctaneStateIsolationFeatureTest`,
  `OctaneUserIsolationFeatureTest`, `OctaneStaticStateAuditTest`,
  `OctaneActionContextIsolationFeatureTest`) gelten unverändert.

## Regressionstests, Qualitätsgates und Dokumentation

- Bestehende Tests zu Modellen, Schema, Migrationen, Kalender, Rechten und
  Geheimnisschutz bleiben Pflicht (siehe Abschnitt „Bestand und betroffene
  Schreib- und Lesepfade“). `OrganizationModelFeatureTest` deckt Backfill,
  Idempotenz, Vertretungen, Fusionen und historische Gültigkeit ab;
  `OrganizationCalendarFilterFeatureTest` den Organisationsfilter;
  `ContextualAuthorizationMatrixFeatureTest` die Autorisierungsmatrix;
  `DatabaseSchemaContractTest` die neuen Tabellen, Unique-Schlüssel und
  kaskadierenden Fremdschlüssel.
- Die Architekturdokumentation wird durch
  `OrganizationArchitectureDocumentationTest` abgesichert: Er prüft den
  abgeschlossenen ADR-Status, die dokumentierten Pflichtentscheidungen
  (Gebäude/Räume, Bezirk/Pfarramt, Pools, Integrationen), die Abgrenzung zu
  #336/#337 sowie die Übereinstimmung mit der Architektur-Dokumentation.
- Vor jedem Merge nach `main` bleiben `./planer dev format:check`,
  `./planer dev quality`, `./planer dev architecture:check`,
  `./planer dev docs:check`, `./planer dev migration:test` und
  `./planer dev test --no-browser --no-js` auszuführen.
- Die technische Dokumentation im Kapitel „Architektur und Domänen“ beschreibt
  den tatsächlich umgesetzten Schattenbestand und die verbindlichen Zielphasen
  dieses ADR; Änderungen an Migrationen oder Betriebsschnittstellen werden
  zusätzlich im Installations-, Migrations- und Betriebshandbuch nachgeführt.

## Abnahme der Konzept-Checkliste

Dieses Issue verlangt ausdrücklich eine Analyse und ein ADR, keinen
Big-Bang-Umbau. Die Checkliste ist damit wie folgt abgenommen:

1. **Bestand und betroffene Schreib-/Lesepfade dokumentiert; bestehende Issues
   und Tests berücksichtigt:** erfüllt durch die Inventur der Modelle,
   Integrationen, Schreib- und Lesepfade sowie die Abgrenzung zu #336/#337 und
   die Nennung der Regressionstests in diesem ADR.
2. **Zielentscheidung und konkrete Migration umgesetzt, sofern dieses Issue
   nicht ausdrücklich eine Analyse/ADR verlangt:** Die Zielentscheidungen zu
   Organisation, Pfarrbezirk, Pfarramt, Ort, Gebäude, Zuständigkeit, Pools,
   Integrationen und Kalender sind hier abschließend getroffen; der konkrete,
   in Phasen mit Zielbild, Datenmodell und Kompatibilitätspfad beschriebene
   Migrationsplan ist verbindlich. Die kalenderrelevanten Teile sind in #336
   und #337 bereits umgesetzt; die verbleibenden Phasen C bis F sind konkrete,
   abgegrenzte Ausführungsphasen mit entschiedenem Zielbild. Es gibt keine
   offenen Kernentscheidungen und keine dafür vorgesehene spätere
   Grundsatzentscheidung.
3. **Relevante Regressionstests und Architekturregeln ergänzt; bestehende
   Qualitätsgates bleiben erfüllt:** `OrganizationModelFeatureTest`,
   `OrganizationCalendarFilterFeatureTest`,
   `ContextualAuthorizationMatrixFeatureTest`,
   `DatabaseSchemaContractTest` und
   `OrganizationArchitectureDocumentationTest` sichern die Entscheidung und
   den aktuellen Umsetzungsstand ab; die Gates werden frisch ausgeführt.
4. **Kompatibilität, Berechtigungen und Octane/Horizon berücksichtigt;
   technische Dokumentation aktualisiert:** Die Abschnitte
   „Kompatibilität, Berechtigungen, Octane und Horizon“ sowie die
   aktualisierte Architektur-Dokumentation beschreiben Legacy-Kompatibilität,
   Rechtequelle, Worker-Isolation und die Abgrenzung der Phasen.

## Konsequenzen

- Die Trennung beseitigt die Doppelrolle der Gemeindezeile, erhöht zunächst
  die Anzahl der Tabellen und erfordert einen sauberen, rückverfolgbaren
  Backfill. Bestehende Daten und Schnittstellen bleiben über
  Kompatibilitätsschlüssel nutzbar.
- Das Verhältnis von Bezirk und Pfarramt, die Behandlung von Gebäuden und
  Räumen, die Rolle der Pools sowie die Trägerschaft von Integrationen sind
  abschließend entschieden; spätere Ausbauphasen setzen dieses Zielbild um,
  ohne neue Grundsatzentscheidung.
- #336 und #337 bleiben eigenständige, bereits umgesetzte Bausteine dieser
  Architektur. Weitere Arbeiten erfolgen phasenweise anhand des
  Migrationsplans und werden durch die genannten Regressionstests sowie die
  bestehenden Qualitätsgates abgesichert.
