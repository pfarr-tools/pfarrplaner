[//]: # (TOC: 3.2 ADR 002 – Datenintegrität und Upgrade-Pfade)

# ADR 002: Datenbankschema und Upgrade-Pfade absichern

- Status: Analyse angenommen, Ausbau schrittweise
- Bezug: #323, #347, #348, #181, #203, #216

## Bestand

- Migrationen liegen unter `src/database/migrations/` und werden ausschließlich
  vorwärtsgerichtet ergänzt; bestehende Dateien werden nicht umgeschrieben.
- `./planer dev migration:test` prüft Konventionen, frische Migrationen und den
  Upgrade-Pfad aus dem archivierten Stand `v2026.22.4`
  (`MigrationUpgradeFeatureTest`, SHA-256-Manifest). Der Test nutzt SQLite;
  MariaDB-Parität wird über `./planer dev test:mariadb` abgedeckt.
- Bisherige Härtungen: eindeutige Kombinationen für `city_service` und
  `team_user`, Pool-Schreibtransaktionen, Opferabrechnungs-Locking und
  MariaDB-Racetests.
- Neue Read-Model-Tabellen besitzen bereits stabile Schlüssel: eindeutige
  `calendar_entries.source_type/source_id/source_key` und `uuid`, eindeutige
  `outbox_messages.deduplication_key`, eindeutige Pivot-Kombinationen in
  `calendar_entry_user/city/location/tag` sowie Fremdschlüssel mit
  `cascadeOnDelete`.
- Morph-Zuordnungen: `Attachment` und `Comment` speichern historisch FQCNs.
  Eine globale `enforceMorphMap` würde bestehende Datensätze brechen; deshalb
  nutzt das Kalendermodul die explizite `CalendarSourceMap` mit stabilen
  Aliasen und dokumentierter Migration.
- Bekannte Lücken im Bestand: ältere Pivots (`city_user`, `parish_user`,
  `pool_user`, `pool_user_visibility`, `calendar_connection_city`) haben keine
  durchgängigen Unique-/Fremdschlüsselgarantien; einzelne Tabellen nutzen
  nullable Freitext-/Soft-Delete-Regeln ohne Constraint. Diese werden nicht in
  einer Big-Bang-Migration geändert.

## Entscheidung und Migrationsplan

1. **Neue Tabellen immer mit Constraints:** Unique-Schlüssel für fachliche
   Identität, Fremdschlüssel mit explizitem Löschverhalten, Indizes auf
   Zeitraum-/Filterabfragen. Löschregeln werden pro Beziehung dokumentiert
   (Kalender-Pivots kaskadieren; historische Referenzen bleiben erhalten).
2. **Bestandsanomalien zuerst messen:** Ein Audit-Job/Test listet doppelte
   Pivot-Zeilen und verwaiste Fremdschlüssel; Bereinigungsmigrationen behalten
   deterministisch die kleinste ID und protokollieren die Anzahl. Für die
   zentralen Pivots `city_user`, `parish_user`, `pool_user`, `city_pool` und
   `calendar_connection_city` ist dies mit
   `LegacyPivotConstraintService` und einer Vorwärtsmigration umgesetzt;
   `LegacyPivotUniqueConstraintFeatureTest` prüft Bereinigung und Constraint.
3. **Neue Constraints nur vorwärtsgerichtet:** Cleanup + Constraint in einer
   neuen Migration, kein Umschreiben alter Migrationen. Bei SQLite wird die
   Tabellen-Rebuild-Fähigkeit von Laravel genutzt und mit Migrationstests
   geprüft.
4. **Upgrade-Pfade erweitern:** Jeder neue Schema-Schritt erhält einen Test
   gegen den letzten veröffentlichten Fixture-Stand; MariaDB-Paritätstests
   decken kritische Constraints und Nebenläufigkeit ab.
5. **Morph Maps:** Für neue polymorphe Beziehungen werden stabile Aliasse
   verwendet. Bestehende FQCN-Daten werden erst migriert, wenn ein
   reversibler Mapping-Adapter und ein Datenintegritätstest vorliegen.
6. **Regressionstests:** `DatabaseSchemaContractTest` sichert die neuen
   Kalender-/Outbox-Constraints; bestehende Migrations-, Upgrade- und
   MariaDB-Tests bleiben verpflichtend.

## Konsequenzen

Neue Architekturbausteine erhalten sofort migrationsfähige Schlüssel und
Löschregeln, ohne bestehende Installationen zu gefährden. Die vollständige
Bereinigung alter Pivots und die Umstellung der FQCN-Morph-Typen bleiben
eigenständige, datenabhängige Folgeschritte.
