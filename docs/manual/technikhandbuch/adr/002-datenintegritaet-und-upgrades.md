[//]: # (TOC: 3.2 ADR 002 – Datenintegrität und Upgrade-Pfade)

# ADR 002: Datenbankschema und Upgrade-Pfade absichern

- Status: Angenommen, umgesetzt und verifiziert
- Bezug: #323, #347, #348, #181, #203, #216
- Umsetzung: `2026_12_31_070000_add_unique_constraints_to_legacy_pivots`,
  `2026_12_31_120000_migrate_legacy_morph_types`,
  `2026_12_31_130000_enforce_legacy_schema_integrity`

## Bestand

- Migrationen liegen unter `src/database/migrations/` und werden ausschließlich
  vorwärtsgerichtet ergänzt; bestehende Dateien werden nicht umgeschrieben.
- `./planer dev migration:test` prüft Konventionen, frische Migrationen und den
  Upgrade-Pfad aus dem archivierten Stand `v2026.22.4`
  (`MigrationUpgradeFeatureTest`, SHA-256-Manifest). Der Upgrade-Test prüft
  zusätzlich die Bereinigung doppelter Legacy-Pivots, die Übernahme
  historischer FQCN-Morph-Typen, die Elimination verwaister Bestandszeilen
  sowie alle erwarteten Unique- und kaskadierenden Fremdschlüssel. Der Test
  nutzt SQLite; MariaDB-Parität wird über `./planer dev test:mariadb`
  einschließlich `DatabaseSchemaContractTest`, `LegacySchemaIntegrityFeatureTest`
  und `MorphTypeCompatibilityFeatureTest` abgedeckt.
- Bereits vor diesem Ausbau gehärtet waren eindeutige Kombinationen für
  `city_service` und `team_user`, Pool-Schreibtransaktionen,
  Opferabrechnungs-Locking sowie die MariaDB-Racetests.
- Neue Read-Model-Tabellen besitzen stabile Schlüssel: eindeutige
  `calendar_entries.source_type/source_id/source_key` und `uuid`, eindeutige
  `outbox_messages.deduplication_key`, eindeutige Pivot-Kombinationen in
  `calendar_entry_user/city/location/tag` sowie Fremdschlüssel mit
  `cascadeOnDelete`. Organisationen, Bezirke und ihre zeitlichen Zuordnungen
  sowie Publikationen, Dokumentartefakte, CalDAV-Snapshots und die fachliche
  Historie folgen denselben Regeln.
- `pool_user_visibility` wurde bereits mit der Migration
  `2026_11_27_000000_create_pool_user_visibility_table` mit einem eindeutigen
  Schlüssel `(user_id, pool_id)` und kaskadierenden Fremdschlüsseln auf
  `users.id` und `pools.id` angelegt. Die frühere Einstufung als offene Lücke
  war veraltet und ist hiermit korrigiert.
- Die erste Legacy-Pivot-Migration `2026_12_31_070000_add_unique_constraints_to_legacy_pivots`
  bereinigt `city_user`, `parish_user`, `pool_user`, `city_pool` und
  `calendar_connection_city` deterministisch auf die kleinste ID und ergänzt
  die Unique-Indizes. Die zugehörigen Fremdschlüssel mit `ON DELETE CASCADE`
  bestanden bereits aus `2020_11_30_134407_prevent_orphans` bzw. der
  Kalenderverbindungsmigration.
- Morph-Zuordnungen: `Attachment`, `Comment` und offene
  `AttachmentUploadSession`-Datensätze speicherten historisch FQCNs. Die
  Aliasse werden jetzt zentral in `App\Support\MorphMap` definiert und ohne
  `enforceMorphMap` registriert: `service`, `absence`, `baptism`, `funeral`,
  `wedding`. Der Adapter normalisiert Alias, aktuellen FQCN und historische
  Kurznamen (`App\Service` usw.) auf den Alias und kann Aliasse für einen
  Rollback wieder auf den FQCN abbilden. `LegacyCompatibleMorphMany` liest
  weiterhin sowohl Aliasse als auch FQCN-Werte, sodass bestehende Datensätze und
  ein schrittweiser Rollout kompatibel bleiben. `AttachmentUploadService` und
  `ResolvesCommentOwnership` akzeptieren ebenfalls beide Darstellungen. Das
  Kalendermodul behält seine unabhängige `CalendarSourceMap` für die
  Read-Model-Quellentypen.

## Bestandsanomalien und abgeschlossene Bereinigung

| Tabelle | Fachlicher Schlüssel | Bereinigung | Fremdschlüssel |
| --- | --- | --- | --- |
| `city_user` | `city_id, user_id` | kleinste ID bleibt | `cities`, `users` kaskadierend |
| `parish_user` | `parish_id, user_id` | kleinste ID bleibt | `parishes`, `users` kaskadierend |
| `pool_user` | `pool_id, user_id` | kleinste ID bleibt | `pools`, `users` kaskadierend |
| `city_pool` | `city_id, pool_id` | kleinste ID bleibt | `cities`, `pools` kaskadierend |
| `calendar_connection_city` | `calendar_connection_id, city_id` | kleinste ID bleibt | `calendar_connections`, `cities` kaskadierend |
| `pool_user_visibility` | `user_id, pool_id` | bereits eindeutig | `users`, `pools` kaskadierend |
| `city_service` | `city_id, service_id` | bereits eindeutig | `cities`, `services` kaskadierend |
| `team_user` | `team_id, user_id` | bereits eindeutig | `teams`, `users` kaskadierend |
| `absence_user` | `absence_id, user_id` | kleinste ID bleibt | `absences`, `users` kaskadierend |
| `replacement_user` | `replacement_id, user_id` | kleinste ID bleibt | `replacements`, `users` kaskadierend |
| `service_service_group` | `service_id, service_group_id` | kleinste ID bleibt | `services`, `service_groups` kaskadierend |
| `service_tag` | `service_id, tag_id` | kleinste ID bleibt | `services`, `tags` kaskadierend |
| `service_user` | `service_id, user_id, category` | kleinste ID bleibt | `services`, `users` kaskadierend |
| `user_approver` | `user_id, approver_id` | kleinste ID bleibt | `users` kaskadierend |
| `user_home` | `user_id, city_id` | kleinste ID bleibt | `users`, `cities` kaskadierend |
| `user_scopes` | `user_id, city_id` | identische Zeilen auf eine reduziert | `users`, `cities` kaskadierend |
| `user_user` | `user_id, related_user_id, relation` | kleinste ID bleibt | `users` kaskadierend, auch `related_user_id` |
| `song_songbook` | `song_id, songbook_id` | kleinste ID bleibt | `songs`, `songbooks` kaskadierend |
| `subscriptions` | `user_id, city_id` | kleinste ID bleibt | `users`, `cities` kaskadierend |
| `user_settings` | `user_id, key` | kleinste ID bleibt | `users` kaskadierend |

Zusätzlich ergänzt die Integritätsmigration fehlende kaskadierende
Fremdschlüssel für `approvals` (`absence_id`, `user_id`), `comments.user_id`,
`calendar_connection_entries.service_id`, `ad_channels.city_id`,
`liturgy_blocks.service_id` und `liturgy_items.liturgy_block_id`. Vor dem
Anlegen eines Fremdschlüssels werden ausschließlich verwaiste Zeilen ohne
vorhandenen Elterndatensatz entfernt; gültige fachliche Daten bleiben erhalten.
Die Integritätsmigration `2026_12_31_130000_enforce_legacy_schema_integrity`
protokolliert die Anzahl deduplizierter Zeilen, entfernter Waisen und ergänzter
Fremdschlüssel im Anwendungslog (`Legacy-Schema-Härtung abgeschlossen`). Die
ältere Pivot-Migration `2026_12_31_070000_add_unique_constraints_to_legacy_pivots`
liefert ihre Zählung über `LegacyPivotConstraintService::apply()` an den
Aufrufer zurück, protokolliert sie aber nicht selbst.
`LegacyPivotConstraintService::audit()` liefert die Bilanz vor und nach der
Bereinigung für Tests und Betrieb. Die von der Integritätsmigration ergänzten
Constraints werden in der internen Hilfstabelle
`legacy_integrity_constraints` vermerkt, damit `down()` ausschließlich diese
eigenen Ergänzungen entfernt und bereits vorhandene Alt-Constraints erhalten
bleiben; die Hilfstabelle wird beim Rollback entfernt.

Folgende Regelungen bleiben bewusst ohne Datenbank-Constraint und sind
dokumentiert:

- Polymorphe bzw. typisierte Referenzspalten (`attachments.attachable_type/id`,
  `comments.commentable_type/id`,
  `attachment_upload_sessions.attachable_type/id`,
  `model_has_roles`/`model_has_permissions.model_type/model_id`,
  `visits.visitable_type/id`, `visits.visitor_type/id`,
  `calendar_entries.source_type/source_id`,
  `calendar_entry_changes.source_type/source_id`,
  `calendar_sync_tokens.subject_type/subject_id`,
  `document_artifacts.owner_type/owner_id`,
  `domain_history_entries.subject_type/subject_id`,
  `publications.source_type/source_id`) können nicht per Fremdschlüssel
  abgesichert werden; die Typauflösung erfolgt über die Morph-Map, die
  Relationen und die Anwendungscode-Prüfungen. `liturgy_items` besitzt seit
  `2021_02_01_154624_refactor_liturgy_items.php` keine polymorphe Spalte
  `data_id` mehr; aktuelle Spalten sind `data_type` und `serialized_data`.
- `approvals` bleibt eine historische Statustabelle ohne zusätzlichen Unique-
  Schlüssel, weil frühere Statusverläufe je Zuordnung erhalten bleiben müssen.
- `poolmasters` bildet Zeiträume ab und erlaubt deshalb keine pauschale
  Eindeutigkeit über `(pool_id, user_id)`; überlappende oder wiederkehrende
  Zeiträume sind fachlich möglich.
- Nullable Freitext-, Soft-Delete- und Zeitstempelspalten (`deleted_at`,
  `deleted_by`, optionale Beschreibungen) bleiben nullable, weil ihre
  Abwesenheit fachlich zulässig ist und Soft-Delete historische Bezüge erhält.
- `comments` und `attachments` erhalten Lookup-Indizes auf
  `(commentable_type, commentable_id)` bzw. `(attachable_type, attachable_id)`;
  die polymorphen Ziele selbst werden nicht per Fremdschlüssel gelöscht. Beim
  Soft-Delete bleiben Kommentare und Anhänge erhalten; beim Force-Delete
  entfernen `HasAttachmentsTrait` und `HasCommentsTrait` die zugehörigen
  Datensätze einschließlich historischer FQCN-Zuordnungen. Die übrige
  Bereinigung erfolgt über die Papierkorb- und
  Benutzerzusammenführungslogik.

## Entscheidung und Umsetzungsstand

1. **Neue Tabellen immer mit Constraints:** Unique-Schlüssel für fachliche
   Identität, Fremdschlüssel mit explizitem Löschverhalten und Indizes auf
   Zeitraum-/Filterabfragen sind umgesetzt. Löschregeln sind pro Beziehung
   dokumentiert (Kalender- und Legacy-Pivots kaskadieren; historische
   Referenzen mit Soft-Delete bleiben erhalten).
2. **Bestandsanomalien messen und deterministisch bereinigen:** Der Audit
   (`LegacyPivotConstraintService::audit()`) listet doppelte Pivot-Gruppen und
   verwaiste Fremdschlüssel. Die Bereinigungsmigrationen behalten bei
   ID-Tabellen die kleinste ID. Die erste Migration sichert die zentralen
   Pivots und liefert ihre Zählung über `apply()` zurück; die
   `2026_12_31_130000_enforce_legacy_schema_integrity` schließt die übrigen
   Legacy-Pivots, Relationstabellen und Löschregeln ab und protokolliert ihre
   Bilanz im Anwendungslog.
3. **Neue Constraints nur vorwärtsgerichtet:** Cleanup und Constraint erfolgen
   in neuen Migrationen; historische Migrationen bleiben unverändert. Die
   SQLite-Tabellen-Rebuild-Fähigkeit wird in den Migrations- und
   Integritätstests geprüft, die MariaDB-Ausführung über
   `./planer dev test:mariadb`.
4. **Upgrade-Pfade erweitert:** `MigrationUpgradeFeatureTest` prüft vom
   archivierten Release `v2026.22.4` aus den Erhalt von Stadt, Gemeinde, Pool,
   Benutzer und Zuordnungen, die Deduplizierung mehrerer Legacy-Pivots, die
   Übernahme von FQCN-Morph-Daten in allen drei betroffenen Tabellen, die
   Existenz aller erwarteten Unique- und kaskadierenden Fremdschlüssel sowie
   die Bereinigung verwaister Bestandszeilen. Der Test verändert keine
   Release-Migration; das SHA-256-Manifest bleibt unverändert gültig.
5. **Morph Maps umgesetzt:** Die
   `2026_12_31_120000_migrate_legacy_morph_types`-Migration überführt
   `attachments.attachable_type`, `comments.commentable_type` und
   `attachment_upload_sessions.attachable_type` von FQCNs bzw. historischen
   Klassennamen in stabile Aliasse, ohne unbekannte Typen zu verändern. Ihre
   `down()`-Methode stellt die FQCN-Darstellung wieder her und entfernt
   ausschließlich die namentlich benannten, von ihr ergänzten Lookup-Indizes.
   `MorphTypeCompatibilityFeatureTest` deckt die Hin- und Rückmigration, die
   Indexentfernung, die Erhaltung vorhandener Indizes, Relationen mit Alias-
   und FQCN-Datensätzen, Schreibnormalisierung, Upload-Sitzungen und die
   Kommentarauflösung ab.
6. **Regressionstests erweitert:** `DatabaseSchemaContractTest` prüft alle
   neuen Architekturtabellen sowie sämtliche Legacy-Pivots, Relationstabellen,
   kaskadierenden Fremdschlüssel, Löschregeln und Morph-Lookup-Indizes.
   `LegacySchemaIntegrityFeatureTest` prüft deterministische Deduplizierung,
   die protokollierte Orphan-Bilanz, die Entfernung verwaister Zeilen vor dem
   Fremdschlüssel, die tatsächliche Kaskadierung bei Löschungen und den
   Rollback, der nur eigene Constraints entfernt und Alt-Constraints erhält.
   `SoftDeleteFeatureTest` sichert die Comment-Bereinigung beim Force-Delete
   von Service, Baptism, Funeral und Wedding sowie den Erhalt beim
   Soft-Delete ab. `LegacyPivotUniqueConstraintFeatureTest`, die bestehenden
   Migrations-/Upgrade-Tests und die MariaDB-Paritätstests bleiben grün.

## Konsequenzen

Alle in der Bilanz genannten Legacy-Pivots und Relationstabellen besitzen
eindeutige fachliche Schlüssel und kaskadierende Löschregeln; die
dokumentierten Ausnahmen `approvals` (historische Statustabelle ohne
zusätzlichen Unique-Schlüssel) und `poolmasters` (Zeitraumtabelle ohne
Paar-Eindeutigkeit) besitzen weiterhin kaskadierende Fremdschlüssel.
Historische FQCN-Morph-Daten sind rückwärtskompatibel migriert und reversibel.
Es gibt keine Big-Bang-Löschung fachlicher Daten: Dubletten werden auf die
kleinste ID reduziert, verwaiste Verweise entfernt; die
Integritätsmigration bilanziert ihre Änderungen im Anwendungslog, während die
erste Pivot-Migration ihre Zählung an den Aufrufer zurückliefert.

Für einen vollständigen Rollback gilt weiterhin das vorherige Anwendungsimage
zusammen mit dem verifizierten Datenbankbackup vor dem Update. Die
Morph-Migration bietet zusätzlich eine `down()`-Methode, die Alias-Werte wieder
als FQCN schreibt; die Integritätsmigration entfernt anhand ihrer
Markierungstabelle ausschließlich die von ihr ergänzten Named-Constraints und
benannten Fremdschlüssel, bestehende Alt-Constraints bleiben erhalten. Bereits
entfernte Duplikate und Waisen können durch ein Rollback nicht rekonstruiert
werden und benötigen daher im Notfall das verifizierte Backup.
