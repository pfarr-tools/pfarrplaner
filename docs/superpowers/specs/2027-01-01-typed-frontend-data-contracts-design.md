# Design: Typisierte Frontend-Datenverträge und API-Clients

Datum: 2027-01-01
Issue: #339 (unter #338 und #323)

## Ziel

Die zwischen Laravel und Vue ausgetauschten API-Daten sollen über eine
nachvollziehbare, testbare Vertragskette typisiert sein, ohne die bestehende
JavaScript-/JSDoc-Strategie aus #176 aufzugeben.

## Entscheidungen

### OpenAPI als Quelle für generierte TypeScript-Verträge

Die API-Controller dokumentieren ihre Operationen und Komponenten über
OpenAPI-Attribute. `./planer artisan openapi:generate` erzeugt weiterhin
`public/openapi.json`. Der schlanke Node-Generator
`scripts/generate-openapi-types.mjs` erzeugt daraus ohne zusätzliche
Generator-Abhängigkeit `resources/js/types/openapi.generated.d.ts`:

- Interfaces für alle `components.schemas`,
- Query-Interfaces aus den Query-Parametern,
- `ApiOperations` mit Methode, Pfad, Query-, Body- und Response-Typ je
  Operation.

Der Generator formatiert das Ergebnis mit Prettier. `npm run api:types:check`
beziehungsweise `./planer dev api:types:check` läuft in `./planer dev quality`
und verhindert, dass Spezifikation und generierte Typen auseinanderlaufen.

### PHP-DTOs und OpenAPI

Die bestehenden fachlichen PHP-DTOs (beispielsweise `UpdateServiceData`,
`CalendarEntryData` und `RecurrenceOccurrence`) bleiben die internen
Anwendungsverträge. Eine automatische Ableitung der OpenAPI-Schemata aus
PHP-Klassen wird nicht eingeführt: Swagger-PHP scannt Controller-Attribute und
würde Reflection-DTOs nur mit zusätzlichem Brücken-Code erfassen. Stattdessen
werden die extern sichtbaren Schemata zentral in `OpenApiSchemas.php`
gepflegt und durch die generierte Datei mit dem Frontend synchron gehalten.
Das vermeidet eine neue schwere Abhängigkeit und hält die API-Sicht explizit.

### Typisierte API-Clients und Anbindung

Die Clients unter `resources/js/helpers/` akzeptieren den `$api`-Getter des
Mixins oder eine Axios-Instanz. Sie kapseln Routenaufrufe, Antwortvalidierung
und Rückfallwerte und verwenden die generierten Typen. In den Vue-Komponenten
werden direkte Axios-Aufrufe für folgende Bereiche durch diese Clients ersetzt:

- Kalendereinträge und Serien (`calendarEntriesApi`, `recurrenceApi`),
- Personen und Teams (`peopleApi`),
- Dienste (`ministriesApi`),
- Startseiten-Reiter (`homeScreenTabsApi`),
- Abwesenheits-Workflow und Poolmaster-Zeitraum (`absenceApi`),
- Beerdigungsverfügbarkeit (`funeralAvailabilityApi`).

Für noch nicht in OpenAPI dokumentierte Legacy-Endpunkte bleiben die
bestehenden Aufrufe unverändert; sie können schrittweise nach demselben Muster
angebunden werden. Bestehende Berechtigungen und Antwortformate werden nicht
verändert.

### Inertia-Fehler und Datum/Zeitzone

`resources/js/types/inertia.d.ts` ergänzt den typisierten `errors`-Prop gemäß
der von Inertia geteilten Fehlerstruktur. `types/apiErrors.d.ts` beschreibt
Validierungsantworten; `helpers/apiError.js` liest Meldungen und Feldfehler
aus Axios-Fehlern. Generierte `date-time`-Felder dokumentieren ISO-8601 in UTC,
Datumsfelder im Format `YYYY-MM-DD` in `Europe/Berlin`. Die vorhandenen
Planner-Helfer bleiben für die Umwandlung von Formularwerten zuständig.

## Tests und Gates

- Unit-Tests decken alle neuen Clients, die Fehlerhelfer und die
  Vertragssynchronität mit `public/openapi.json` ab.
- Bestehende PHP- und Vitest-Tests sichern die Komponentenintegration.
- `./planer dev typecheck`, `./planer dev api:types:check`,
  `./planer dev docs:check`, `./planer dev format:check`,
  `./planer dev test --no-browser --no-js` und `./planer dev quality` müssen
  grün sein.
