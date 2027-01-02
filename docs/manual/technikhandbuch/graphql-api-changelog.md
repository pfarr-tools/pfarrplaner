[//]: # (TOC: 8.1 GraphQL-API-Changelog)

# GraphQL-API-Changelog

Die API-Hauptversion ist unabhängig von der Produktversion (#459). Innerhalb
einer Hauptversion sind ausschließlich kompatible Ergänzungen zulässig.
Deprecations nennen Ersatz und Migrationsweg und werden mindestens zwölf
Monate vor der Ablösung angekündigt.

## v1.0.0

- Erstveröffentlichung der ausschließlich lesenden GraphQL-v1-API unter
  `POST /api/graphql/v1`; keine Mutation-, Subscription- oder Schreibflächen.
- Query-Wurzel mit `apiVersion`, `viewer`, `calendarEntries`,
  `calendarEntry`, `services`, `service`, `places`, `place`,
  `organizations`, `organization` und `document`.
- Explizite Scopes `calendars:read`, `services:read`, `places:read`,
  `organizations:read` und `documents:read`.
- Opake, typisierte IDs; UTC-`DateTime`, Europe/Berlin-`Date` und
  dezimaler `ByteCount`-Scalar.
- Cursor-Pagination mit begrenzter Seitengröße und fachlichen Filtern.
- OAuth 2.0 Authorization Code mit PKCE, Client Credentials für
  organisationsgebundene Dienstkonten, begrenzte persönliche Tokens
  (ausschließlich GraphQL, ausdrücklich gewählte und mindestens ein Lesescope),
  transaktionale Code-/Refresh-Einlösung, Access-/Refresh-Token-Familien,
  Secret-Rotation, Revocation, ehrliche Introspection und erzwungene
  Client-Authentifizierungsmethoden (Header/Body, keine Query-Credentials).
- Dokumentmetadaten in GraphQL und signierte, kurzlebige HTTPS-Downloadlinks
  mit Streaming, Integritätsprüfung, Kontextbindung, automatischem Widerruf
  bei Token-/Client-Widerruf und Audit nach Integritätsprüfung.
- Lastschutz mit Tiefen-, Komplexitäts-, Alias-, Operations-, Payload- (roher
  Body und Variablen) und Zeitlimits sowie kostenbasierter Ratenbegrenzung je
  Client und Identität; Datenbankpagination und Vermeidung von N+1-Abfragen.
- Automatisiertes Schema-Kompatibilitätsgate gegen die veröffentlichte
  Vertragsbaseline.
