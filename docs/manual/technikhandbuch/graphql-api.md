[//]: # (TOC: 8. Externe GraphQL-API v1)

# Externe GraphQL-API v1

Die externe Schnittstelle von Pfarrplaner ist eine ausschließlich lesende
GraphQL-API unter `POST /api/graphql/v1`. Sie ist von der internen
frontendgebundenen JSON-API, dem Extranet sowie CalDAV und ICS getrennt.
Mutations, Subscriptions, Schreibscopes und generische CRUD-Pfade existieren
bewusst nicht. Die verbindlichen Architekturentscheidungen stehen in
[ADR 008](adr/008-externe-graphql-api.md) und
[ADR 009](adr/009-oauth-tokens-und-dateidownloads.md).

## Version und Schema

- Endpunkt: `POST https://<host>/api/graphql/v1`
- API-Vertragsversion: `1.0.0` (unabhängig von der Produktversion, Feld
  `apiVersion`)
- Versionierte SDL: `src/graphql/schema-v1.graphql`
- Veröffentlichte Vertragsbaseline: `src/graphql/published/schema-v1.graphql`
- Changelog: [GraphQL-API-Changelog](graphql-api-changelog.md)

Das Schema wird ausschließlich aus der SDL aufgebaut. Eloquent-Modelle,
Relationen oder CRUD-Resolver werden nicht automatisch veröffentlicht.
Innerhalb der Hauptversion sind nur kompatible Ergänzungen erlaubt.
Deprecations tragen einen Ersatz-/Migrationshinweis und werden mindestens zwölf
Monate vor der Ablösung angekündigt; inkompatible Änderungen benötigen eine
neue Hauptversion (Sicherheitsmaßnahmen ausgenommen).

## Authentifizierung

Alle GraphQL-Aufrufe benötigen einen Bearer-Token im Header
`Authorization: Bearer <token>`. Query-Parameter, Cookies, Web-Sitzungen,
Legacy-`api_token`, Wildcard-Tokens (`*`) und Kalenderfeed-Tokens werden
abgelehnt. Die Authentifizierung ist zustandslos.

### Lesescopes

| Scope | Bedeutung |
| --- | --- |
| `calendars:read` | Kalendereinträge und gespeicherte Serienvorkommen lesen |
| `services:read` | Gottesdienste und Mitwirkende lesen |
| `places:read` | Freigegebene Ortsangaben lesen |
| `organizations:read` | Freigegebene Organisationen lesen |
| `documents:read` | Dokumentmetadaten und kurzlebige Downloadlinks lesen |

Die effektive Berechtigung ist die Schnittmenge aus Kontorechten,
Lesescopes, organisatorischem Geltungsbereich und fachlicher Autorisierung.
Bereits ausgestellte Tokens verlieren bei Rechteentzug sofort den Zugriff.

### Persönliche Tokens für Skripte

Persönliche Sanctum-Tokens werden im Profil unter **Sicherheit → Tokens
verwalten** (`/user/tokens`) mit ausdrücklich gewählten Lesescopes angelegt.
Das Token wird nur einmal angezeigt.

```sh
curl -sS https://pfarrplaner.example/api/graphql/v1 \
  -H 'Authorization: Bearer <persoenliches-token>' \
  -H 'Content-Type: application/json' \
  --data '{"query":"{ apiVersion viewer { subjectType scopes } }"}'
```

### Authorization Code mit PKCE

Benutzer:innen registrieren eigene OAuth-Clients unter `/user/integrations`.
Öffentliche Clients verwenden `token_endpoint_auth_method=none`, vertrauliche
Clients erhalten einmalig ein Secret. Redirect-URIs müssen exakt registriert
sein und HTTPS verwenden (lokale Loopback-Adressen sind die enge Ausnahme).

1. Client erzeugt einen zufälligen `code_verifier` (43–128 Zeichen) und
   `code_challenge = BASE64URL(SHA256(code_verifier))`.
2. Browser öffnet:

```text
GET /oauth/authorize?response_type=code
  &client_id=<client-id>
  &redirect_uri=https%3A%2F%2Fclient.example%2Fcallback
  &scope=calendars%3Aread%20services%3Aread
  &state=<zufall>
  &code_challenge=<challenge>
  &code_challenge_method=S256
```

3. Nach Anmeldung und Zustimmung leitet Pfarrplaner auf die registrierte
   Redirect-URI mit `code` und unverändertem `state` zurück.
4. Client tauscht den Code unter `POST /oauth/token` ein:

```sh
curl -sS https://pfarrplaner.example/oauth/token \
  -H 'Content-Type: application/x-www-form-urlencoded' \
  --data-urlencode 'grant_type=authorization_code' \
  --data-urlencode 'client_id=<client-id>' \
  --data-urlencode 'code=<code>' \
  --data-urlencode 'redirect_uri=https://client.example/callback' \
  --data-urlencode 'code_verifier=<verifier>'
```

Vertrauliche Clients authentifizieren sich zusätzlich per HTTP Basic oder
`client_secret` im Formular. Autorisierungscodes sind fünf Minuten gültig und
einmalig verwendbar. Access-Tokens sind standardmäßig 15 Minuten gültig,
Refresh-Tokens 30 Tage und werden bei jeder Nutzung rotiert.

```json
{
  "access_token": "pp_at_...",
  "token_type": "Bearer",
  "expires_in": 900,
  "refresh_token": "pp_rt_...",
  "scope": "calendars:read services:read"
}
```

Refresh:

```sh
curl -sS https://pfarrplaner.example/oauth/token \
  -H 'Content-Type: application/x-www-form-urlencoded' \
  --data-urlencode 'grant_type=refresh_token' \
  --data-urlencode 'client_id=<client-id>' \
  --data-urlencode 'refresh_token=<refresh-token>'
```

Die Wiederverwendung eines bereits verwendeten Refresh-Tokens widerruft die
gesamte Token-Familie. Passwort- und Implicit-Flows werden nicht unterstützt.

### Client Credentials für organisationsbezogene Dienstkonten

Berechtigte Administrator:innen legen unter `/user/integrations` einen
organisationsgebundenen Client an. Der Client ist an die Organisation
gebunden und nicht dauerhaft an eine Einzelperson. Der Zugriff ist auf die
Gemeinden der aktiven Organisation und ihrer aktiven Unterorganisationen
begrenzt.

```sh
curl -sS https://pfarrplaner.example/oauth/token \
  -u '<client-id>:<client-secret>' \
  -H 'Content-Type: application/x-www-form-urlencoded' \
  --data-urlencode 'grant_type=client_credentials' \
  --data-urlencode 'scope=calendars:read services:read'
```

### Rotation und Widerruf

- `POST /oauth/token` mit `grant_type=refresh_token` rotiert das
  Refresh-Token.
- Eine Secret-Rotation im Integrationsbereich widerruft alle bisherigen
  Tokens und Codes des Clients und zeigt das neue Secret einmalig an.
- `POST /oauth/revoke` (RFC 7009) widerruft ein Access- oder Refresh-Token des
  authentifizierten Clients.
- `POST /oauth/introspect` (RFC 7662) liefert den Aktivstatus für den
  authentifizierten Client.
- Benutzer:innen können Clients und erteilte Grants unter `/user/integrations`
  widerrufen; das Löschen persönlicher Tokens erfolgt unter `/user/tokens`.
- Secrets und Tokens werden niemals protokolliert. Client- und Tokenfehler
  werden nur mit pseudonymen Verweisen auditiert.

## Abfragen

### Kalendereinträge

```graphql
query CalendarEntries(
  $from: DateTime!
  $to: DateTime!
  $first: Int
  $after: String
) {
  calendarEntries(
    from: $from
    to: $to
    first: $first
    after: $after
    order: STARTS_AT_ASC
    filter: { sourceTypes: ["service"] }
  ) {
    nodes {
      id
      uid
      type
      sourceType
      title
      description
      location
      startsAt
      endsAt
      allDay
      timezone
      status
      busy
      categories
      seriesUid
      recurrenceId
      isException
      participants {
        person {
          id
          displayName
        }
        role
      }
      tags {
        id
        name
      }
    }
    pageInfo {
      hasNextPage
      endCursor
    }
  }
}
```

Hinweise:

- `from` und `to` sind erforderliche UTC-Zeitpunkte (`...Z`, zum Beispiel
  `2026-06-01T00:00:00Z`). Der Zeitraum ist auf 366 Tage begrenzt.
- `first` ist standardmäßig 50 und höchstens 100. `after` ist der opake
  `endCursor` der vorherigen Seite.
- Filter (Typen, Quelltypen, Gemeinden, Organisationen, Orte, Personen, Tags,
  Status, Belegung) können die Autorisierung niemals erweitern.
- `places` erfordert zusätzlich `places:read`, `organizations` zusätzlich
  `organizations:read`.
- Nicht sichtbare oder fremde Einzel-IDs liefern bei `calendarEntry(id)` `null`.

### Gottesdienste

```graphql
query Services($from: DateTime!, $to: DateTime!) {
  services(from: $from, to: $to, first: 20) {
    nodes {
      id
      title
      description
      date
      time
      allDay
      place {
        id
        name
        cityName
      }
      organization {
        id
        name
        type
      }
      participants {
        person {
          id
          displayName
        }
        role
      }
      tags {
        id
        name
      }
    }
    pageInfo {
      hasNextPage
      endCursor
    }
  }
}
```

`service(id)` liefert einen einzelnen autorisierten Gottesdienst oder `null`.

### Orte, Organisationen und Dokumente

```graphql
query ReferenceData($documentId: ID!) {
  places(first: 20) {
    nodes {
      id
      name
      cityName
    }
    pageInfo {
      endCursor
      hasNextPage
    }
  }
  organizations(first: 20) {
    nodes {
      id
      name
      type
    }
  }
  document(id: $documentId) {
    id
    filename
    kind
    mimeType
    size
    checksum
    createdAt
    download {
      url
      expiresAt
    }
  }
}
```

Orte und Organisationen sind auf ausdrücklich freigegebene Felder und den
eigenen organisatorischen Geltungsbereich begrenzt. Dokumentmetadaten werden
nur für autorisierte Artefakte geliefert. `download` wird erst beim Abfragen
dieses Feldes erzeugt.

## Dateidownloads

`Document.download` liefert eine opake HTTPS-URL und `expiresAt` (Standard:
fünf Minuten). Die URL ist ein Bearer-Credential; deshalb ist für vertrauliche
Dateien beim Download zusätzlich derselbe OAuth- oder persönliche Token mit
`documents:read` im `Authorization`-Header erforderlich:

```sh
curl -sS -OJ 'https://pfarrplaner.example/api/graphql/v1/downloads/<token>' \
  -H 'Authorization: Bearer <access-token>'
```

Reine Bearer-Links ohne zusätzliche Authentifizierung sind nur für ausdrücklich
freigegebene Inhalte vorgesehen und standardmäßig deaktiviert. Bei der
Einlösung werden Signatur, Ablauf, Widerruf, Kontextbindung und der aktuelle
Berechtigungsstand erneut geprüft. Die Datei wird privat gestreamt und gegen
Größe und SHA-256-Prüfsumme verifiziert; interne Speicherpfade werden nicht
offengelegt. Antworten sind nicht cachebar (`Cache-Control: private, no-store`)
und als Anhang markiert. Abgelaufene Links werden durch eine erneute
autorisierte GraphQL-Abfrage ersetzt.

## Fehlercodes

Fehler folgen der GraphQL-Struktur `errors[].extensions.code`:

| Code | Bedeutung |
| --- | --- |
| `UNAUTHENTICATED` | Fehlender oder ungültiger Bearer-Token (HTTP 401) |
| `FORBIDDEN` | Fehlender Lesescope oder fehlende Objektberechtigung |
| `NOT_FOUND` | Reserviert für nicht offenlegbare Einzelressourcen |
| `INVALID_ARGUMENT` | Ungültige Argumente, Filter, Cursor oder Zeitraum |
| `GRAPHQL_VALIDATION_FAILED` | Schema- oder Abfragevalidierungsfehler |
| `GRAPHQL_PARSE_FAILED` | Syntaktischer Fehler |
| `QUERY_DEPTH_EXCEEDED` | Tiefenlimit überschritten |
| `QUERY_COMPLEXITY_EXCEEDED` | Komplexitätslimit überschritten |
| `QUERY_LIMIT_EXCEEDED` | Alias- oder Operationslimit überschritten |
| `QUERY_TIMEOUT` | Ausführungszeitlimit überschritten |
| `PAYLOAD_TOO_LARGE` | Anfragekörper zu groß (HTTP 413) |
| `RATE_LIMITED` | Kostenbasiertes Ratenlimit überschritten (HTTP 429) |
| `INTROSPECTION_DISABLED` | Introspection ist nicht freigegeben |
| `INTERNAL_ERROR` | Interner Fehler ohne Offenlegung von Details |

## Limits und Datenschutz

Die Standardwerte stehen in `src/config/graphql.php` und sind über die
`GRAPHQL_*`-Variablen konfigurierbar:

- Tiefe 8, Komplexität 2500, Aliasse 40, Operationen 3
- Payload 32 KiB, Tokenanzahl 8000, maximal 10 Fehler
- Ausführungszeit 10 Sekunden
- Zeitraum 366 Tage, Seitengröße 50 (maximal 100)
- Ratenlimit 10000 Komplexitätspunkte pro Minute je Client und Identität
- Introspection standardmäßig deaktiviert
- Downloadlink-Laufzeit 300 Sekunden, HTTPS erforderlich

Requests erhalten keine Sitzung und keine Cookies. Unter Octane wird pro
Anfrage ein frischer Autorisierungs- und Loader-Kontext aufgebaut; es gibt
keine prozessweiten Cache-Leaks. Fehlerantworten und Auditlogs enthalten keine
Query-Inhalte, Tokens, Secrets oder Speicherpfade. Erfolgreiche und
abgelehnte Abfragen sowie Downloadvorgänge werden mit pseudonymen Akteur-,
Client- und Zielverweisen aufgezeichnet.

## Schema-Kompatibilitätsgate

`tests/Architecture/GraphqlContractTest.php` prüft automatisch:

- die versionierte SDL gegen die veröffentlichte Baseline mit
  `BreakingChangesFinder`,
- das Verbot von Mutation-/Subscription-Wurzeln,
- aussagekräftige Deprecation-Hinweise,
- die Übereinstimmung von ausführbarem Schema und SDL sowie
- die Erkennung inkompatibler und die Akzeptanz kompatibler Änderungen.

Der Test läuft in `./planer dev architecture:check` und damit im
Qualitätsgate `./planer dev quality`. Fachliche Regressionstests liegen in
`tests/Feature/GraphqlSchemaContractFeatureTest.php`,
`GraphqlCalendarQueryFeatureTest.php`, `OAuthFlowFeatureTest.php`,
`GraphqlAuthenticationFeatureTest.php`, `GraphqlLimitsSecurityFeatureTest.php`
und `GraphqlDocumentDownloadFeatureTest.php`.

## GraphiQL und Introspection

GraphiQL wird nicht eingebettet; die versionierte SDL und die Beispiele in
diesem Kapitel sind die Entwickleroberfläche. Introspection ist standardmäßig
ausgeschaltet und kann bei Bedarf mit
`GRAPHQL_INTROSPECTION_ENABLED=true` für authentifizierte Zugänge freigeschaltet
werden. Die Entscheidung ist in ADR 008 begründet.
