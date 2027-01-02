[//]: # (TOC: 3.8 ADR 008 – Externe Read-only-GraphQL-API)

# ADR 008: Externe Read-only-GraphQL-API

- Status: Angenommen, umgesetzt
- Bezug: #323, #461, #459, #338, #344, #347

## Bestand und Abgrenzung

Die bestehende API unter `/api/...` ist eine interne, an das Inertia-Frontend
gebundene JSON-API. Sie besteht aus modellbezogenen CRUD-Endpunkten, Extranet-
Routen, Kalender- und Berichts-Endpunkten sowie CalDAV unter `/dav/` und
ICS-Feeds unter `/ical/...`. Diese Verträge bleiben unverändert; eine
allgemeine zusätzliche REST-API wird nicht eingeführt.

Die externe GraphQL-API liegt getrennt unter `/api/graphql/v1`. Sie nutzt die
gemeinsamen Anwendungsdienste, das zentrale Kalender-Read-Model
(`CalendarQueryService`, `CalendarEventQueryService`), die vorhandenen
Policies und den gemeinsamen Dokumentartefakt- und Downloadpfad. Fachlogik und
Autorisierung werden nicht ein zweites Mal implementiert.

Verbindliche Produktentscheidung: Pfarrplaner bleibt das führende System. Die
externe Schnittstelle erlaubt **ausschließlich autorisierte Lesezugriffe**.
Mutations, Subscriptions, Schreibscopes, Vorschlags-/Importoperationen und
generische CRUD-Pfade sind nicht Bestandteil von v1. Eine spätere Öffnung
würde eine eigenständige Produkt- und Architekturentscheidung erfordern.

## Bibliotheksentscheidung

Bewertet wurden Lighthouse und `webonyx/graphql-php` anhand desselben
Referenzpfads: versionierte SDL, explizite Resolver, Bearer-Authentifizierung,
Kalenderabfrage mit Cursor-Pagination, Komplexitäts-/Tiefenbegrenzung,
Fehlerformatierung, PHPStan Level 10, Psalm-Taint-Analyse, Octane und die
bestehenden Modulgrenzen.

| Kriterium | Lighthouse | webonyx/graphql-php |
| --- | --- | --- |
| Schema-Hoheit | Schema-Direktiven und automatisch abgeleitete Typen/Resolver aus Eloquent-Modellen; unbeabsichtigte Veröffentlichung nur mit zusätzlichem Aufwand ausgeschlossen | SDL bleibt die einzige Quelle; jede Feldauflösung wird ausdrücklich registriert und im Aufbau erzwungen |
| Autorisierung | GraphQL-Middleware/Direktiven und Resolver können Policies ergänzen, laden aber leicht Modellbeziehungen automatisch | Zentrale Resolver-Registry mit explizitem Kontext, Scope-Prüfung und Filterung pro Feld |
| Statische Analyse | Dynamische Magie, generierte Typen und Basisklassen erschweren PHPStan Level 10 und Psalm-Taint ohne Ausnahmen | Kleine, stark typisierte API; unser Resolver-Registry-Vertrag ist vollständig prüfbar |
| Octane | Zusätzliche Container-/Singleton-Flächen müssen getrennt geprüft werden | Request-isolierter Kontext und keine prozessweiten Caches; nichts wird zwischen Requests gehalten |
| Betrieb und Abhängigkeiten | Umfangreiches Paket mit eigenen Direktiven, GraphiQL und Konfigurationsflächen | Eine schlanke, gepflegte Referenzimplementierung (`webonyx/graphql-php` ^15.54); GraphiQL ist nicht enthalten |
| Sicherheitsabgrenzung | Eingebaute GraphQL-CRUD- und Schreibkonventionen wären gegen die Read-only-Entscheidung zu verteidigen | Keine automatische Mutation/Subscription-Anlage; Schema enthält nur die Query-Wurzel |
| Modulgrenzen | Zusätzliche Laravel-Integration und Middleware | Eigener Baustein `App\GraphQL` ohne Abhängigkeit zu HTTP-Controllern; Resolver nutzen gemeinsame Services und Policies |

**Entscheidung:** `webonyx/graphql-php` wird als Ausführungsbibliothek
eingesetzt. Lighthouse wird nicht eingeführt, weil dessen automatische
Modell-/Schema-Konventionen, der größere Vertrauensumfang und die zusätzliche
statische Analysefläche dem Ziel eines kleinen, expliziten Read-only-Vertrags
widersprechen. Die Bewertung ist im Qualitätsgate durch Architektur- und
Vertragstests abgesichert.

## Öffentliches Schema und Stabilität

- Die versionierte SDL liegt unter
  `src/graphql/schema-v1.graphql`; die veröffentlichte Vertragsbaseline liegt
  unter `src/graphql/published/schema-v1.graphql`.
- Die API-Hauptversion v1 ist unabhängig von der Produktversion (SemVer/CalVer,
  siehe #459). `apiVersion` liefert die Vertragsversion `1.0.0`.
- Öffentliche Kennungen sind typisierte, opake IDs
  (`GraphqlIdCodec`). Clients dürfen sie weder zerlegen noch konstruieren.
- `DateTime` ist ein UTC-Zeitpunkt mit `Z`-Suffix, `Date` ein Kalendertag in
  `Europe/Berlin`, `ByteCount` eine dezimale Zeichenkette ohne 32-Bit- oder
  JavaScript-Präzisionsgrenze.
- Nullability, Filter, Sortierung, Cursor-Pagination und stabile Fehlercodes
  sind in der SDL und in der Entwicklerdokumentation festgelegt.
- Innerhalb der Hauptversion sind nur kompatible Ergänzungen erlaubt.
  Entfernungen oder inkompatible Typänderungen benötigen eine neue
  Hauptversion; Sicherheitsmaßnahmen dürfen ausnahmsweise sofort greifen.
  Deprecations müssen einen Ersatz- und Migrationshinweis tragen und werden
  mindestens zwölf Monate vor der Ablösung angekündigt.
- `GraphqlContractChecker` prüft die SDL gegen die veröffentlichte Baseline mit
  `BreakingChangesFinder`, erzwingt das Fehlen von Mutation-/Subscription-
  Wurzeln und verlangt aussagekräftige Deprecation-Hinweise. Der Test
  `tests/Architecture/GraphqlContractTest.php` läuft in
  `./planer dev architecture:check` und damit in `./planer dev quality`.
- Semantische Vertrags- und Regressionstests führen die produktiv nutzbaren
  v1-Referenzabfragen gegen das gebaute Schema aus.

## Oberfläche, Introspection und Dokumentation

GraphiQL oder eine vergleichbare eingebettete Oberfläche wird bewusst nicht
ausgeliefert: Sie widerspricht der engen CSP, erhöht die Angriffsfläche und
würde einen zweiten UI-Pfad neben dem versionierten SDL-Vertrag schaffen.
Entwickler erhalten die SDL im Repository, eine vollständige Dokumentation mit
Beispielabfragen und optional Introspection. Introspection ist standardmäßig
deaktiviert (`GRAPHQL_INTROSPECTION_ENABLED=false`) und wird nur für
authentifizierte Zugänge mit ausdrücklicher Betreiberfreigabe aktiviert.

## Lastschutz und Octane

- Tiefe (Standard 8), Komplexität (2500), Aliasse (40), Operationen (3),
  roher HTTP-Body und Variablen (je 32 KiB), Tokenanzahl (8000), Zeitraum
  (366 Tage), Seitengröße (Standard 50, maximal 100) und Ausführungszeit
  (10 Sekunden) sind begrenzt.
- Die Ratenbegrenzung ist kostenbasiert (Standard 10000 Komplexitätspunkte pro
  Minute je OAuth-Client und Identität beziehungsweise je persönlicher
  Identität) und liefert `X-RateLimit-*` sowie `Retry-After`. Mehrere Tokens
  derselben Identität und neue Access-Tokens nach Refresh teilen dasselbe
  Budget.
- Jede Anfrage erhält einen frischen `GraphqlRequestContext` mit eigener
  Authentifizierung, Zeitwächter und Request-Cache. Es gibt keinen statischen
  oder prozessweiten Zustand. Kalender- und Dokumentabfragen laden benötigte
  Beziehungen gebündelt und paginieren Listen bereits in der Datenbank, um
  N+1-Abfragen zu vermeiden. Dienstkonten cachen ihre zugänglichen Gemeinden
  pro Request.
- Fehler werden über `GraphqlErrorFormatter` auf stabile Codes reduziert;
  interne Exception-Texte, Stacktraces, Tokens und Query-Inhalte gelangen nicht
  in Antworten oder Auditlogs. Ein Query-Log-Test belegt, dass Referenzabfragen
  keine fachlichen Schreiboperationen ausführen.
- Auditereignisse enthalten nur pseudonyme Akteur-, Client- und Zielverweise,
  Mechanismus, Grund und Status.

## Konsequenzen

Die API ist ein schmaler, ausdrücklich lesender und versionierter Vertrag.
Neue Lesetypen werden bedarfsorientiert mit SDL-Änderung, Tests und
Changelog ergänzt. Schreibzugriffe, Webhooks, Subscriptions, MCP oder
generische REST-Pfade bleiben außerhalb dieses Vertrags.
