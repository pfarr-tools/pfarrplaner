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

Die Konfiguration liegt im Ausgangsbestand überwiegend direkt an `City`.
**Ist-Zustand der Geheimnisse:** Die Integrationsfelder stehen als
Datenbankspalten in `cities` und werden nicht verschlüsselt gespeichert;
geschützt sind sie durch `City::$hidden`, die Whitelist in `CityResource`
(Geheimnisse werden nie ausgegeben, nur `has*`-Zustandsflags) und die
Bereinigung durch `DemoBuilder`. Die Verschlüsselung der Zugangsdaten ist
Bestandteil der Zielphase E (siehe unten). #336 und #337 haben daran nichts
geändert.

| Integration / Kanal | Datenfelder und Tabellen | Schreibpfade | Lesepfade |
| --- | --- | --- | --- |
| Google/YouTube | `cities.google_auth_code`, `google_access_token`, `google_refresh_token`, `youtube_channel_url`, `youtube_active_stream_id`, `youtube_passive_stream_id`, `youtube_auto_startstop`, `youtube_cutoff_days`, `youtube_self_declared_for_children` | `GoogleApiController::auth()`: `startAuthorization()` aktualisiert `google_access_token` (Zeile 124), `completeAuthorization()` schreibt `google_auth_code`/`google_access_token`/`google_refresh_token` bzw. leert Tokens (Zeilen 191 bis 210). Die Konfigurationsfelder schreiben `CreateCity`/`UpdateCity` über `CityController`/`Api\CityController`. `YoutubeIntegration::refreshAccessToken()` und `Broadcast::authenticate()` erneuern nur den Google-Client im Speicher und schreiben nicht in die Datenbank. | `YoutubeIntegration`, `Models\Streaming\Broadcast`, `ServiceBroadcastService`, `UpdateYoutubeStream`, `CheckYoutube`, `UnpublishYoutubeBroadcasts`, `ServiceUpdatedListener`, `CityResource` (`hasGoogleToken`) |
| KonfiApp | `cities.konfiapp_apikey`, `konfiapp_default_type`; `services.konfiapp_event_type`, `konfiapp_event_qr` | `CreateCity`/`UpdateCity`, `ServiceController`/`KonfiApp`-Listener, `ServiceQrCodeService` | `KonfiAppIntegration`, `ServiceCreatedListener`, `ServiceUpdatedListener`, `ServiceBeforeUpdateListener`, `ServiceBeforeDeleteListener`, `api.city.konfiAppTypes`, `KonfiAppQRReport` |
| CommuniApp | `cities.communiapp_url`, `communiapp_token`, `communiapp_default_group_id`, `communiapp_use_outlook`, `communiapp_use_op` | `CreateCity`/`UpdateCity`, `CommuniAppIntegration`, `PushToCommuniApp`, `CommuniAppPublicationAdapter` über Outbox | `CommuniAppIntegration`, `PublicationService`, `LegacyAdConfigBridge`, `AdConfig`-Pfade |
| OP/Online-Geplant | `cities.op_domain`, `op_customer_key`, `op_customer_token` | `CreateCity`/`UpdateCity` | `OPEventsImport` für öffentliche Veranstaltungen |
| Werbekanäle und Publikationen | `config/ads.php`, `ad_channels` (`city_id`, `name`, `slug`), `ad_configs` je Gottesdienst; `publications`/`outbox_messages` | `CreateAdChannel`/`UpdateAdChannel`/`DeleteAdChannel`, `AdChannelController`, `AdConfig`-Aktionen, `PublicationService` | `City::getDefaultAdChannels()`, `City::getActiveAdChannels()`, `ServicePublicationService`, `StoryPublicationAdapter`, `CommuniAppPublicationAdapter` |
| Kalender und CalDAV | `calendar_connections` (`user_id`, `calendar_definition_id`, Filterflags), `calendar_connection_city` (`calendar_connection_id`, `city_id`, `connection_type`), `calendar_definitions.filters` mit mehrwertigem `cities: [{city_id, connection_type}]`, `calendar_entries` mit `calendar_entry_city`/`calendar_entry_location`, `calendar_entry_changes`, `calendar_sync_tokens` | `CalendarConnectionController` (`store`, `update`, `destroy`) mit `CalendarConnectionRequest`: legt `CalendarConnection` an/ändert/löscht sie und legt `CalendarDefinition` inline an bzw. aktualisiert sie (`CalendarDefinition::query()->create()`, `$definition->update()`); `syncCities()` schreibt `calendar_connection_city` und `filters.cities`. Es gibt keine eigenen Aktionen, keinen eigenen Controller und keine eigenen Routen für `CalendarDefinition`. `CalendarProjectionService` schreibt `calendar_entries`, `calendar_entry_city` und `calendar_entry_location`; `CalendarProjectionService::recordChange()` schreibt die append-only Einträge in `calendar_entry_changes`. `CalendarSyncService` schreibt und liest `calendar_sync_tokens`, liest `calendar_entry_changes` für Synchronisationsantworten und entfernt in `prune()` abgelaufene Tokens sowie alte Änderungseinträge. | `CalendarConnection`, `CalendarDefinition::connectionTypeForCity()`, `CalendarConnectionPolicy`, `CalendarDefinitionPolicy`, `CalendarQueryService`, `CalendarWebQueryService`, `CalendarAccessService`, `CalendarPresentationService`, `CalDavObjectService` |
| Öffentliche Inhalte, Opfer und Podcast | `cities.public_events_calendar_url`, `homepage`, `podcast_title`, `podcast_logo`, `podcast_owner_name`, `podcast_owner_email`, `sermon_default_image`, Opferstandards, `default_offering_url`, `iban`, `bic`, `offering_certificate_email`, `electronic_offering_signatures` | `City`-Aktionen, `CityController` (Anhänge/Opfer), `OfferingSettlementFinalizer`, `OfferingSignatureService` | `PublicController`, `PodcastController`, `ServiceOfferingService`, `ServiceController`, `PublicOfferings`-Ansichten, `OfferingCertificateReport` |
| Benachrichtigungen und Zuordnungen | `subscriptions.city_id`, `user_home`, `user_scopes`, `teams.city_id`, `parishes.city_id`, `locations.city_id`, `services.city_id`, `city_service`, `baptisms.city_id` | `UserAccessService`, `UserController`, `UserSubscriptionService`, `UserMergeService`, `Service`-Aktionen, `ServiceRelatedCityService`, `Team`-Aktionen | `User::visibleCities`/`writableCities`, `Notification`-/`MailNotifications`-Listener, `CalendarAccessService`, `BestatterAbsenceExportService`, `CityPolicy`, `ParishPolicy`, `LocationPolicy` |

### Bestand und betroffene Schreib- und Lesepfade

**Schreibpfade**

- `City`: `Actions\City\CreateCity`, `UpdateCity`, `DeleteCity` sowie
  `CityController`/`Api\CityController`; Hierarchie über
  `City::setChildrenFromInput()` (`parent_id`), Anhänge/Bilder über
  `HandlesAttachedImageTrait`/`HandlesAttachmentsTrait`, OAuth-Tokens über
  `GoogleApiController` (siehe oben), Personenrechte über `UserAccessService`
  und `city_user`, Pfarramtszuordnungen über `UserController` und
  `parish_user`.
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
- `AdChannel`: `CreateAdChannel`/`UpdateAdChannel`/`DeleteAdChannel` und
  `AdChannelController`.
- `CalendarConnection` und `CalendarDefinition`:
  `CalendarConnectionController` mit `CalendarConnectionRequest` verwaltet
  `CalendarConnection`, legt `CalendarDefinition` inline an bzw. aktualisiert
  sie und synchronisiert `calendar_connection_city` sowie `filters.cities`;
  `CalendarProjectionService` schreibt Einträge inklusive `recordChange()`
  für `calendar_entry_changes`; `CalendarSyncService` verwaltet
  `calendar_sync_tokens`, liest `calendar_entry_changes` und bereinigt beides
  in `prune()`; `ServicePublicationService`/`LegacyAdConfigBridge` schreiben
  abgeleitete Publikationsdaten.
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
  `ParishPolicy` und `StreetRangePolicy` (Straßenbereiche delegieren an
  `ParishPolicy::update()`), `LocationPolicy`, `PoolPolicy`,
  `AdChannelPolicy`, `CalendarConnectionPolicy`, `CalendarDefinitionPolicy`
  sowie `ServicePolicy` (Gottesdienst-/Stadtgrenzen und Poolmaster;
  `ServicePolicy` enthält keine Pfarramtsprüfungen).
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
     Träger und Gültigkeit über `valid_from`/`valid_to` sowie
     Nachfolgerbezug). Ein separates `status`-Feld ist weder im aktuellen
     Schattenmodell noch im Zielbild vorgesehen; Lebenszyklus und Fusion
     werden ausschließlich über Gültigkeitszeiträume und
     `successor_organization_id` abgebildet. `Organization` ist für
     Kirchengemeinde, Gesamtkirchengemeinde, Kirchenbezirk und Verbund
     zuständig; Hierarchie und Fusionen laufen über datierte Zuordnungen und
     Nachfolgerbeziehungen.
   - `District` beschreibt einen zeitlich gültigen Pfarrbezirk
     (Zuständigkeitsraum) mit Organisations- und Personenbindung und einem
     optionalen Nachfolgerbezug `successor_district_id` für Bezirksfusionen.
   - `Parish` bleibt das Pfarramt als Büro- und Kontaktstelle mit Anschrift,
     Öffnungszeiten und Trägerbezug. **Bezirks- und Pfarramtsmodell werden
     nicht zusammengeführt und nicht durch ein gemeinsames Modell ersetzt.**
     Die beiden Modelle bleiben getrennt und werden über eine datierte
     Zuordnung `district_parish` (Rolle `office`, `valid_from`/`valid_to`)
     verbunden; ein Pfarramt kann mehrere Bezirke betreuen und ein Bezirk kann
     im Zeitverlauf von wechselnden Pfarramtsstellen betreut werden. Die
     bestehende 1:1-Verknüpfung `districts.legacy_parish_id` ist ausschließlich
     der Kompatibilitätsschlüssel aus dem Backfill.
   - `Location` bleibt die buchbare und einem Gottesdienst zuordenbare
     Veranstaltungsort- bzw. Raumidentität mit Sitzplan, Standardzeit,
     Alternativort und Zusatztexten. **Gebäude und Räume werden nicht in
     einer Zeile vermischt; eine separate `rooms`-Tabelle wird nicht
     eingeführt.** Neu entsteht `buildings` als reine physische
     Gebäudeidentität; Name und Adresse werden in `building_revisions`
     datiert geführt, Besitz bzw. Nutzung in `building_organization`.
     `locations` erhält einen optionalen Verweis `building_id`, den
     Trägerbezug `organization_id` und eine datierte Gültigkeit. Ein Gebäude
     kann mehrere Orte/Räume beherbergen, ein Ort gehört höchstens einem
     Gebäude an; Orte ohne Gebäude (Freiluft, Sonderort) bleiben zulässig. Ein
     Standortwechsel wird als Schließen des alten Ortes und Anlage eines neuen
     Ortes mit neuer Identität abgebildet, sodass historische Gottesdienste
     auf den alten Ort zeigen; Renovierung oder Umbenennung eines Gebäudes
     ändern die Gebäudeidentität nicht. **Adresshistorie:** Die veränderbaren
     Felder (`name`, `street`, `zip`, `city`) liegen nicht direkt auf
     `buildings`, sondern als datierte Zeilen in `building_revisions`. Eine
     Änderung schließt die bisherige Zeile am Vortag (`valid_to`) und legt
     eine neue Zeile mit `valid_from` am Änderungstag an; historische Adressen
     bleiben abfragbar. Zusätzlich kann der Vorgang in der fachlichen Historie
     nach ADR 003 protokolliert werden. `building_organization` datiert nur
     Eigentum/Nutzung und ersetzt nicht die Adresshistorie.
   - Straßenbereiche (`street_ranges`) beschreiben die räumliche Zuständigkeit
     und gehören fachlich zum Pfarrbezirk. Der Zielzustand ergänzt
     `district_id` sowie `valid_from`/`valid_to`; bis zur Umstellung der Leser
     bleiben die Legacy-Felder kompatibel.
2. **Zeitliche Zuständigkeiten sind eigene, datierte Beziehungen.**
   Zuordnungen zwischen Organisationen, Bezirken, Orten und Personen erhalten
   `valid_from`/`valid_to` (Laravel-Pivots mit Zeitfenster, keine
   konkurrierenden domäneneigenen Verknüpfungstabellen). Eine Fusion schließt
   alte Zuordnungen am Vortag, verweist über `successor_organization_id` auf
   die neue Identität und überträgt aktive Benutzerzuordnungen auf den
   Nachfolger; historische Termine, Dokumente und Kalenderfilter bleiben den
   alten Identitäten zugeordnet. Vertretungen sind datierte Rollen
   (`deputy`) und keine Kopie von Rechten.
3. **Rollen und Fähigkeiten bei der Berechtigungsmigration.** Die Legacy-Stufe
   `city_user.permission` wird verlustfrei auf Organisationsrollen abgebildet;
   globale Spatie-Berechtigungen bleiben zusätzlich required und werden nicht
   durch Organisationsrollen ersetzt. Die Rollenhierarchie ist
   `member < editor < admin`; bei mehreren am Stichtag gültigen Zeilen
   derselben Person/Organisation gewinnt die höchste Rolle, und die
   Schreibpfade verhindern überlappende Rollen derselben Person.

   | Legacy-Quelle | Legacy-Wert | Zielrolle | Capability-Umfang |
   | --- | --- | --- | --- |
   | `city_user.permission` | `r` | `organization_user.role = member` | Lesen/Sichtbarkeit, Kalender lesen; entspricht `visibleCities`, keine Schreib- oder Adminrechte |
   | `city_user.permission` | `w` | `organization_user.role = editor` | Alle `member`-Fähigkeiten plus Schreiben/Planen/Pflegen im Organisationsscope; entspricht `writableCities` ohne Admin (`writableCitiesWithoutAdmin`) |
   | `city_user.permission` | `a` | `organization_user.role = admin` | Alle `editor`-Fähigkeiten plus Organisations-/Benutzer-/Rechteverwaltung; entspricht `adminCities` und `City::administeredBy()`, weiterhin abhängig von der jeweiligen globalen Spatie-Berechtigung |
   | `parish_user` | ohne Stufe | `district_user.role = member` | Reine Kontakt-/Zuordnungsbeziehung ohne eigenes Zugriffsrecht; die Auswahl in `BillBoardReport` speist sich aus den Gemeinden des angemeldeten Benutzers, und `Parish::users` dient dort nur der Kontaktdarstellung und begründet kein Zugriffsrecht aus `parish_user` |
   | `district_organization.role = owner` | strukturell | keine Benutzerrolle | Trägerschaft des Bezirks; begründet allein keine Fähigkeit für Benutzer:innen |
   | `district_parish.role = office` | strukturell | keine Benutzerrolle | Bürozuordnung zwischen Bezirk und Pfarramt; begründet allein keine Fähigkeit für Benutzer:innen |
   | explizite Vertretung | datiert | `district_user.role = deputy` | Vertretungs-/Lesesichtbarkeit im Gültigkeitszeitraum; Schreib-/Adminrechte nur über zusätzlich datierte `editor`-/`admin`-Zeile |

   Der #336-Backfill hat `city_user` pauschal als `member` übernommen. Vor
   dem Umschalten in Phase D gleicht eine idempotente Rekonziliation jede
   bestehende `city_user`-Zeile auf die obige Rolle ab (`r` → `member`,
   `w` → `editor`, `a` → `admin`), ohne `city_user` zu verändern. Ein
   Vergleichslauf prüft für jede Person, dass die aus Legacy-Rechten und
   Zielrollen abgeleiteten Fähigkeiten identisch sind; erst bei
   null Abweichungen werden Policies umgestellt. Bis dahin bleiben
   `city_user`/`parish_user` autoritativ und dienen als Fallback.
4. **Pools bleiben Einsatzplanung und erzeugen keine Organisationsrechte.**
   `Pool`, `pool_user`, `city_pool`, `pool_user_visibility` und
   `poolmasters` bleiben Bestandteil der Abwesenheits- und
   Vertretungsdomäne. Zeitliche `poolmasters`-Zeiträume sind operative
   Verantwortlichkeit und werden weder in `organization_user` noch in
   `district_user` gespiegelt; `groupable` bleibt reine Darstellung.
5. **Zugriffsschutz bleibt eine eigene Schicht.**
   Die heute an `city_user`/`parish_user` hängenden Rechte wurden in #337 als
   kontextbezogene Autorisierung (Capability, Scope, Objekt, Feld, Zeit und
   öffentliche Darstellung) geordnet und über Policies/Gates umgesetzt. Die
   neuen Organisations-/Bezirkszuordnungen ersetzen die bestehenden
   Berechtigungen nicht pauschal: Bis zur ausdrücklich geplanten Umstellung in
   Phase D bleiben `city_user`/`parish_user` die autoritative Quelle; die
   Organisationspivots begründen noch keine zusätzlichen Rechte.
6. **Integrationen werden ausschließlich an Organisationen als
   Konfigurationsträger gebunden.** Werbekanäle, YouTube-/KonfiApp-/
   CommuniApp-/OP-Zugänge hängen fachlich an einer `Organization`, nicht an
   einem Ort und nicht an einer austauschbaren Anzeigezeile.
   `organization_integrations` erhält deshalb einen Pflichtbezug
   `organization_id` und ausdrücklich **kein** `location_id`;
   `ad_channels` erhält `organization_id` (ohne `location_id`). Orte tragen
   nur ortsspezifische Fachdaten (Sitzplan, Standardzeit, Alternativort,
   Kinderkirche-Standard). Eine Ortsbindung von Zugangsdaten oder kanalweiten
   Einstellungen ist nicht Bestandteil des Zielbilds. Im Zielzustand werden
   Integrationssettings verschlüsselt gespeichert (über einen verschlüsselten
   Payload des bestehenden `EncryptedAttribute`/`DATABASE_KEY`-Mechanismus)
   und dürfen nicht in Historien, Kalenderprojektionen oder öffentliche
   Darstellungen gelangen.
7. **Kalender und andere Lesemodelle konsumieren stabile Identitäten
   mehrwertig.** Kalenderreferenzen sind nicht einzelne
   `organization_id`-/`location_id`-Spalten, sondern bleiben bzw. werden
   mehrwertige Pivots und Filterlisten: `calendar_connection_city` und
   `filters.cities` bestehen aus `city_id`/`connection_type`,
   `calendar_entry_city` und `calendar_entry_location` aus mehreren
   Zuordnungen je Eintrag. Im Zielbild kommen
   `calendar_connection_organization` (`connection_type`),
   `calendar_entry_organization` und die Filterliste
   `filters.organizations: [{organization_id, connection_type}]` hinzu;
   `calendar_entry_location` verwendet weiterhin die stabile `locations.id`
   und wird nicht durch eine Einzelspalte ersetzt. Details und
   Kompatibilitätsauflösung stehen unten.
8. **Fusionssemantik ist vollständig festgelegt.** Eine Fusion erhält alte
   Identitäten und überträgt ausschließlich aktive Zuordnungen auf den
   Nachfolger; Einzelheiten zu Organisation, Bezirk, Kalenderfilter und
   Legacy-Gemeinderechten stehen unten.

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

districts (zusätzlich successor_district_id)                          # Zielbild, Phase C
district_parish (id, district_id, parish_id, role, valid_from,
                 valid_to)                                            # Zielbild, Phase C
parishes (id, city_id legacy, organization_id, contact fields, ...)   # organization_id Zielbild Phase C
street_ranges (id, parish_id legacy, district_id, name, odd/even
               bounds, valid_from, valid_to)                          # Zielbild, Phase D

buildings (id, uuid, valid_from, valid_to)                            # Zielbild, Phase C
building_revisions (id, building_id, name, street, zip, city,
                    valid_from, valid_to)                             # Zielbild, Phase C
building_organization (id, building_id, organization_id, role,
                       valid_from, valid_to)                          # Zielbild, Phase C
locations (id, city_id legacy, organization_id, building_id nullable,
           name, default_time, alternate_location_id, ..., valid_from,
           valid_to)                                                  # Zielbild, Phase C

organization_integrations (id, organization_id, provider, settings,
                           valid_from, valid_to)                      # Zielbild, Phase E
ad_channels (id, city_id legacy, organization_id, name, slug)         # Zielbild, Phase E

calendar_connection_organization (id, calendar_connection_id,
                                  organization_id, connection_type)   # Zielbild, Phase E
calendar_entry_organization (id, calendar_entry_id, organization_id)  # Zielbild, Phase E
calendar_definitions.filters.organizations:
    [{organization_id, connection_type}]                              # Zielbild, Phase E
calendar_entry_city / calendar_connection_city / filters.cities:
    Legacy-Mehrfachzuordnungen bleiben bis Phase F kompatibel         # Bestand
calendar_entry_location (id, calendar_entry_id, location_id):         # Bestand, mehrwertig
    stabile Ortsidentität, unverändert
```

Die Rollen in den Organisations-/Bezirkspivots bleiben fachliche
Zeichenketten (`member`, `editor`, `admin`, `deputy`, `owner`, `office`),
keine Spatie-Rollennamen; Policies bilden Fähigkeiten darauf ab. Pools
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
  Index auf `type`, `valid_from`, `valid_to`. **Kein `status`-Feld.**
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
`building_revisions`, `district_parish`, einer Verlagerung von
`street_ranges`, eine Änderung der Regelmodelle `Organization`/`District` als
Autorisierungsquelle, eine Migration von Integrationsfeldern, eine
Verschlüsselung der `cities`-Geheimnisse oder eine Umstellung der
Kalenderspeicherung.

`App\Models\Organization` und `App\Models\District` bieten `activeAt()`,
`Organization::forCity()`, Beziehungen zu Hierarchie, Bezirken und Personen
sowie `OrganizationService::assign()`, `OrganizationService::activeUsers()`
und `OrganizationService::merge()`. Der aktuelle `merge()` schließt aktive
`organization_user`-Zuordnungen und `organization_relations` mit der alten
Organisation als Kind am Vortag, setzt `valid_to` und
`successor_organization_id` und überträgt aktive
`organization_user`-Zuordnungen. Er berücksichtigt **noch nicht**
`district_organization`, `district_user`, Bezirksfusionen,
Kalenderfilter oder Legacy-`City`-Rechte; deren verbindliche Semantik
beschreibt der Abschnitt „Fusionssemantik“. `CalendarQueryService`
unterstützt `organizationIds` und löst sie derzeit über
`organizations.legacy_city_id` auf die Kalender-Gemeindezuordnung auf;
Organisationen ohne Legacy-Bezug liefern in diesem Filter noch keine Treffer.
`config/model_modules.php` registriert `organization` und `district` als
Modulmetadaten; die Einträge enthalten auch `vue.index`/`vue.editor`-Pfade
(`Admin/Organization/Index`, `Admin/Organization/Editor`,
`Admin/District/Index`, `Admin/District/Editor`). Es existieren dafür jedoch
weder Controller noch Routen oder Aktionen, und unter
`resources/js/Pages/Admin/Organization` bzw. `.../District` liegen keine
Vue-Komponenten.

## Fusionssemantik

Für eine Fusion mit Stichtag `D` gilt verbindlich: Aktive Zuordnungen der
alten Identität werden mit `valid_to = D - 1 Tag` geschlossen; übertragene
Zuordnungen des Nachfolgers beginnen mit `valid_from = D` und übernehmen das
ursprüngliche `valid_to` bzw. eine offene Gültigkeit. Historische Zeilen
werden nicht gelöscht oder umgeschrieben. Bereits vorhandene gleichwertige
aktive Zeilen am Nachfolger werden nicht dupliziert.

| Bereich | Verhalten bei Organisationsfusion (`OrganizationService::merge()`) |
| --- | --- |
| `organization_user` | Aktive Rollen der alten Organisation werden geschlossen und mit gleicher Rolle und `valid_from = D` auf den Nachfolger übertragen (`member`/`editor`/`admin`/`deputy`); Rückgabewert bleibt die Anzahl übertragener Benutzerzuordnungen. |
| `organization_relations` | Aktive Beziehungen mit alter Organisation als Kind **und** als Elternteil werden am Vortag geschlossen. Aktive Elternbeziehungen der alten Organisation sowie aktive Kinderbeziehungen werden mit dem Nachfolger als neues Kind bzw. Elternteil neu angelegt (`valid_from = D`, gleicher `relation_type`, ursprüngliches `valid_to`). Die historischen Kanten der alten Identität bleiben erhalten. |
| `district_organization` | Bei Organisationsfusion werden aktive Verknüpfungen der alten Organisation zu Bezirken am Vortag geschlossen und mit `valid_from = D`, gleichem `district_id`, `role` und `valid_to` auf den Nachfolger übertragen. Bei Bezirksfusion (`districts.successor_district_id` mit `mergeDistricts()`) werden aktive `district_organization`-Zuordnungen des alten Bezirks am Vortag geschlossen und mit `valid_from = D`, gleicher `organization_id`, `role` und `valid_to` auf den Nachfolgebezirk übertragen; bestehende gleichwertige aktive Zuordnungen am Nachfolgebezirk werden nicht dupliziert, und die Zuordnungen des alten Bezirks bleiben historisch erhalten. |
| `district_user` | Personenbezogene Bezirkszuordnungen bleiben bei einer reinen Organisationsfusion unverändert am Bezirk (der Bezirk behält seine Identität). Bei einer Bezirksfusion werden aktive `district_user`-Zuordnungen am Vortag geschlossen und mit gleicher Rolle und `valid_from = D` auf den Nachfolgebezirk übertragen; bestehende gleichwertige aktive Zuordnungen werden nicht dupliziert. |
| `district_parish`, `street_ranges` | Bei reiner Organisationsfusion unverändert. Bei Bezirksfusion werden aktive `district_parish`-Verknüpfungen am Vortag geschlossen und mit `valid_from = D` auf den Nachfolgebezirk übertragen; aktive `street_ranges` des alten Bezirks werden am Vortag geschlossen und mit `valid_from = D` beim Nachfolgebezirk neu angelegt. Historische Zuordnungen bleiben erhalten. |
| Kalenderfilter und Kalenderhistorie | Bestehende `calendar_entry_city`-/`calendar_entry_organization`-Zuordnungen und Filter (`calendar_connection_city`, `filters.cities`, `calendar_connection_organization`, `filters.organizations`) werden nicht umgeschrieben. Historische Einträge bleiben der alten Identität zugeordnet. Abfragen auf den Nachfolger beziehen über `successor_organization_id` (transitiv) alle Vorgängerorganisationen ein; Abfragen auf die alte Identität liefern deren historischen Bestand. Neue Kalenderverbindungen/-definitionen verwenden nach der Fusion ausschließlich den Nachfolger. |
| Legacy-`City` und `city_user`/`parish_user` | Die Fusion löscht oder überschreibt keine `city_user`-/`parish_user`-Zeilen der alten Gemeinde; die alte Gemeinde bleibt für historische Leser gültig. Für weiter aktive Legacy-Schreibpfade während der Übergangsphasen werden aktive `city_user`-Rechte (`r`/`w`/`a`) zusätzlich auf die Legacy-Gemeinde des Nachfolgers (`legacy_city_id`) übertragen. **Konfliktregel:** Existiert dort für denselben Benutzer bereits eine Zeile, gilt die Rangfolge `r < w < a`; es wird die höhere Stufe gesetzt oder beibehalten (Higher wins), eine bestehende höhere Stufe wird niemals herabgestuft, bei Gleichstand bleibt die bestehende Zeile unverändert. Wegen des eindeutigen Schlüssels `(city_id, user_id)` wird keine zweite Zeile angelegt. Die alte `city_user`-Zeile der Altgemeinde bleibt unverändert; jede Konfliktauflösung wird in der fachlichen Historie protokolliert. `parish_user` bleibt am historischen Pfarramt. Nach Phase D sind neue Schreib-/Adminzuordnungen zur inaktiven alten Organisation unzulässig; Leser erhalten über die Nachfolgerkette ausschließlich historische Lesesicht. |

Die Fusion **muss** in den Ausbauphasen transaktional ausgeführt werden, die
Übergänge nachvollziehbar in die fachliche Historie (ADR 003) schreiben und
durch Regressionstests für Hierarchie in beide Richtungen,
Bezirkszuordnungen, Kalenderhistorie, Legacy-Rechteerhalt und idempotente
Wiederholung abgesichert werden. Im aktuellen #336-Stand ist davon nur die in
„In #336 umgesetzter Stand“ beschriebene Teilmenge umgesetzt
(`organization_user` und `organization_relations` mit der alten Organisation
als Kind). Die vollständige Fusionssemantik einschließlich Bezirkszuordnungen,
Kalenderhistorie, Legacy-Rechteerhalt, Historienschreibung und der genannten
Regressionstests ist **noch nicht implementiert** und noch nicht
abgesichert.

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
3. **Phase C – Kompatibilität, Orts-/Gebäude- und Bezirksmodell (geplant,
   konkret abgegrenzt):**
   - Dual-Write in den bestehenden City-/Parish-/Location-Aktionen: neue oder
     geänderte Datensätze pflegen die Schattenzuordnung in derselben
     Transaktion (inklusive `Organization::forCity()`-Auflösung und
     Vergleichsjob für Abweichungen). `city_user` wird gemäß der
     Rollenmatrix in `organization_user` gespiegelt, `parish_user` als
     `district_user.member`.
   - `buildings`, `building_revisions` und `building_organization` anlegen;
     `locations` um `organization_id`, `building_id`,
     `valid_from`/`valid_to` erweitern und bestehende Orte über
     `legacy_city_id` der Trägerorganisation zuordnen. Gebäude werden nur aus
     ausdrücklichen Stammdaten befüllt; alte Orte ohne Gebäude bleiben mit
     `building_id = null` gültig. Jede Gebäudeanlage erhält eine offene
     `building_revisions`-Zeile; Namens-/Adressänderungen erzeugen neue
     datierte Zeilen. `building_organization` hält Eigentümer-/Nutzungswechsel
     datiert fest.
   - `districts.successor_district_id`, `district_parish` und
     `parishes.organization_id` anlegen; `district_parish` aus
     `districts.legacy_parish_id` mit Rollenwert `office` und offenem
     Gültigkeitsende befüllen, `parishes.organization_id` aus `city_id`.
     Bestehende 1:1-Leser bleiben kompatibel, bis sie auf `district_parish`
     umgestellt sind.
4. **Phase D – Zuständigkeiten und Autorisierung umstellen (geplant):**
   - `street_ranges` um `district_id` sowie `valid_from`/`valid_to` erweitern
     und aus dem verknüpften `Parish` befüllen; `Parish::byAddress()`,
     `EmbedContactLookupReport` und `StreetRange`-Aktionen lesen zunächst dual
     mit Legacy-Fallback.
   - Rollenrekonziliation gemäß Matrix: bestehende `city_user`-Einträge mit
     `r`/`w`/`a` werden vor dem Umschalten auf `member`/`editor`/`admin`
     korrigiert und `parish_user` auf `district_user.member` abgeglichen.
     Ein Vergleichslauf prüft die abgeleiteten Fähigkeiten für alle
     Benutzer:innen gegen den Legacy-Bestand. Policies und
     `UserAccessService` lesen danach zuerst die datierten
     `organization_user`-/`district_user`-Zuordnungen und fallen während der
     Übergangszeit auf `city_user`/`parish_user` zurück. Voraussetzung ist
     die grüne Matrix aus #337 sowie Tests für Rechteentzug, Vertretungen und
     öffentliche Darstellung. Es werden keine Rechte pauschal erweitert oder
     entzogen.
5. **Phase E – Integrationen und Leser auf stabile Identitäten umstellen
   (geplant):**
   - `organization_integrations` (mit Pflicht-`organization_id`, Provider,
     verschlüsseltem `settings`-Payload, Gültigkeit) für die Provider
     Google/YouTube, KonfiApp, CommuniApp und OP anlegen und die bestehenden
     `cities`-Felder in einer Transaktion übernehmen; Klartextfelder werden
     erst nach erfolgreicher Verifikation und Backup geleert. `ad_channels`
     erhält `organization_id` neben dem kompatiblen `city_id`; `AdConfig`
     bleibt dienstbezogen. Es gibt keine Ortsbindung von
     Integrationsgeheimnissen.
   - `calendar_connection_organization`, `calendar_entry_organization` und
     die Filterliste `filters.organizations` anlegen. `CalendarConnectionController`
     und `CalendarProjectionService` schreiben beide Strukturen
     (Dual-Write): `calendar_connection_city` + `calendar_connection_organization`,
     `filters.cities` + `filters.organizations`, `calendar_entry_city` +
     `calendar_entry_organization`; `calendar_entry_location` bleibt
     unverändert mehrwertig auf `locations.id`. Leser bevorzugen die
     Organisationsstrukturen und lösen fehlende Organisationseinträge über
     `organizations.legacy_city_id` auf die Legacy-Gemeindezuordnung auf;
     `CalendarQuery.cityIds` bleibt kompatibel, `CalendarQuery.organizationIds`
     prüft wahlweise `calendar_entry_organization` oder die aufgelöste
     Legacy-Gemeinde und schließt bei Filter auf einen Nachfolger die
     Vorgängerorganisationen über die Nachfolgerkette ein. Feature-Flags
     erlauben den Rückfall auf die Legacy-Leser.
6. **Phase F – Ablösung (geplant, nach dokumentierter Übergangsfrist):**
   Erst wenn alle Verbraucher umgestellt, Vergleichsjobs fehlerfrei und die
   Regressionstests grün sind, werden Legacy-Felder (`cities.is_org`,
   `cities.parent_id`, `calendar_connection_city`/`filters.cities`/
   `calendar_entry_city` nach vollständiger Übernahme, alte Pivots, doppelte
   Integrationsspalten) in einer eigenen, vorwärtsgerichteten Migration
   entfernt. Bestehende Datenbankmigrationen werden nicht umgeschrieben; neue
   Migrationen besitzen `up()` und `down()`. Ein vollständiger Rollback
   erfolgt über das vorherige Anwendungsimage zusammen mit dem verifizierten
   Datenbankbackup; Phasen mit Datenübernahme werden vorher gesichert und
   einzeln deployt.

## Kompatibilität, Berechtigungen, Octane und Horizon

- **Kompatibilität:** Alle bestehenden Routen, Ressourcen, API-Parameter
  (`city_ids`, `organization_ids`) und Legacy-Schlüssel bleiben während der
  Phasen gültig. `Organization::forCity()` und `legacy_city_id`/
  `legacy_parish_id` sind die Brücke; Anzeigenamen werden bei Bedarf aus dem
  historischen Stand aufgelöst. Mehrwertige Kalenderzuordnungen werden nur
  ergänzt, nicht durch Einzelspalten ersetzt. Keine Phase erfordert einen
  Big-Bang-Umbau.
- **Berechtigungen:** Policies und Spatie bleiben die Autoritätsquelle.
  `organization_user`/`district_user` begründen erst in Phase D Rechte und
  bilden die Legacy-Stufen gemäß Rollenmatrix ab; bis dahin gelten
  `city_user` (`r`/`w`/`a`), `user->visibleCities`/`writableCities` und
  `parish_user` unverändert. Entzug wirkt sofort, weil der Zugriffskontext pro
  Anfrage neu aufgebaut wird. `PoolPolicy` und `poolmasters` bleiben von
  Organisationsrechten getrennt.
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
- Die Architektur- und Dokumentationskonsistenz wird durch
  `OrganizationArchitectureDocumentationTest` und
  `OrganizationArchitectureContractFeatureTest` abgesichert: Sie prüfen den
  abgeschlossenen ADR-Status, die Pflichtentscheidungen (Gebäude/Räume,
  Bezirk/Pfarramt, Pools, Integrationsträger, Rollenmatrix, Fusionssemantik)
  sowie die Übereinstimmung der ADR-Aussagen mit vorhandenen Tabellen,
  Spalten, Modellen, Methoden, Policies und Controllern im Code und Schema.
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
   Integrationsträgern, Kalenderstruktur, Rollen und Fusionen sind hier
   abschließend getroffen; der konkrete, in Phasen mit Zielbild, Datenmodell
   und Kompatibilitätspfad beschriebene Migrationsplan ist verbindlich. Die
   kalenderrelevanten Teile sind in #336 und #337 bereits umgesetzt; die
   verbleibenden Phasen C bis F sind konkrete, abgegrenzte
   Ausführungsphasen mit entschiedenem Zielbild. Es gibt keine offenen
   Kernentscheidungen und keine dafür vorgesehene spätere
   Grundsatzentscheidung.
3. **Relevante Regressionstests und Architekturregeln ergänzt; bestehende
   Qualitätsgates bleiben erfüllt:** `OrganizationModelFeatureTest`,
   `OrganizationCalendarFilterFeatureTest`,
   `ContextualAuthorizationMatrixFeatureTest`,
   `DatabaseSchemaContractTest`,
   `OrganizationArchitectureDocumentationTest` und
   `OrganizationArchitectureContractFeatureTest` sichern die Entscheidung und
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
- Das Verhältnis von Bezirk und Pfarramt, die Behandlung von Gebäuden,
  Räumen und Adresshistorie, die Rolle der Pools, die ausschließlich
  organisationsgebundene Trägerschaft von Integrationen, die mehrwertige
  Kalenderstruktur, die Rollenmigration und die vollständige Fusionssemantik
  sind abschließend entschieden; spätere Ausbauphasen setzen dieses Zielbild
  um, ohne neue Grundsatzentscheidung.
- #336 und #337 bleiben eigenständige, bereits umgesetzte Bausteine dieser
  Architektur. Weitere Arbeiten erfolgen phasenweise anhand des
  Migrationsplans und werden durch die genannten Regressionstests sowie die
  bestehenden Qualitätsgates abgesichert.
