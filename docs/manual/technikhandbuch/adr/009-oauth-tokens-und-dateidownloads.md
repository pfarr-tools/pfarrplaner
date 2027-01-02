[//]: # (TOC: 3.9 ADR 009 – OAuth 2.0, Tokens und signierte Dateidownloads)

# ADR 009: OAuth 2.0, Tokens und signierte Dateidownloads

- Status: Angenommen, umgesetzt
- Bezug: #323, #461, #344, #347, #271

## OAuth-2.0-Bewertung

Laravel Passport wurde als Kandidat geprüft. Passport bringt einen vollständigen
OAuth-Server, eigene Migrationen und Client-/Tokenmodelle mit, unterstützt
historisch aber auch Passwort- und Implicit-Flows und koppelt die
Organisationsbindung von Dienstkonten nicht an das Pfarrplaner-Organisationsmodell.
Für die bewusst kleine, ausschließlich lesende API wäre zudem ein erheblicher
Teil der Funktionsfläche ungenutzt, während die Agenten-, Client- und
Datenbanktabellen zusätzlich geprüft und gesichert werden müssten.

**Entscheidung:** Pfarrplaner implementiert einen kleinen, ausdrücklich
begrenzten OAuth-2.0-Server auf Basis der vorhandenen Laravel-Infrastruktur
(RFC 6749 Authorization Code und Client Credentials, RFC 7636 PKCE S256,
RFC 7009 Revocation, RFC 7662 Introspection). Es werden keine neuen
Fremdbibliotheken benötigt. Tokens sind zufällige, opake Zeichenketten; in der
Datenbank liegen ausschließlich SHA-256-Hashes. Passwort- und Implicit-Flows
sind nicht implementiert und werden mit `unsupported_grant_type` bzw. einer
Validierungsmeldung abgelehnt.

### Zugangsarten und Scopes

- **Authorization Code mit PKCE** (öffentliche und vertrauliche
  Benutzerclients): kurze Autorisierungscodes (5 Minuten), einmalig
  verwendbar und an Client, Redirect-URI, Benutzer und PKCE-Challenge gebunden.
- **Client Credentials** (organisationsgebundene Dienstkonten): Client mit
  `client_secret_basic`/`client_secret_post`, gebunden an eine `Organization`.
  Der Zugang ist nicht dauerhaft an die anlegende Person gebunden; die
  Organisation bleibt auch nach einem Kontowechsel bestehen.
- **Persönliche Sanctum-Tokens** für einfache Skripte: nur mit explizit
  gewählten Lesescopes; eine leere Auswahl wird abgelehnt. Diese Tokens sind
  ausschließlich für GraphQL bestimmt und werden auf bestehenden API-,
  Extranet-, CalDAV- und ICS-Pfaden abgelehnt. Wildcard-Tokens (`*`), reine
  Kalenderfeed-Tokens (`calendar:feed`) und Legacy-`api_token` bleiben für die
  bisherigen Pfade kompatibel, werden von der GraphQL-API aber weiterhin
  abgelehnt.

Zulässig sind ausschließlich `calendars:read`, `services:read`,
`places:read`, `organizations:read` und `documents:read`. Schreibscopes oder
Wildcards sind nicht vorgesehen.

### Clientregistrierung, Secrets und Lebensdauer

- Benutzer:innen verwalten eigene Clients innerhalb ihrer Rechte in
  `/user/integrations`. Organisationsbezogene Integrationen können nur von
  berechtigten Administrator:innen (Super-Admin, aktive Organisationsrolle
  `admin` oder Gemeinde-Administrationsrecht der zugehörigen Gemeinde) angelegt,
  rotiert und widerrufen werden.
- Redirect-URIs werden exakt geprüft, müssen HTTPS verwenden (ausgenommen
  lokale Loopback-Adressen) und dürfen weder Fragmente noch Wildcards oder
  Zugangsdaten enthalten.
- Client-Secrets werden nur einmal ausgegeben und als Hash gespeichert. Eine
  Secret-Rotation widerruft bestehende Tokens, Autorisierungscodes und
  Downloadfreigaben des Clients.
- `token_endpoint_auth_method` wird erzwungen: öffentliche Clients nutzen
  `none`, vertrauliche Clients exakt `client_secret_basic` oder
  `client_secret_post`; Mehrfachauthentifizierung und abweichende Methoden
  werden abgelehnt. Credentials, Codes und Tokens werden an Token-, Revoke-
  und Introspection-Endpunkten ausschließlich aus Authorization-Header
  beziehungsweise Request-Body gelesen; Query-Parameter bleiben unberücksichtigt.
- Access-Tokens sind standardmäßig 15 Minuten gültig, Refresh-Tokens 30 Tage
  und Autorisierungscodes 5 Minuten. Codes und Refresh-Tokens werden in einer
  Datenbanktransaktion mit Zeilensperre beziehungsweise atomarer
  Verbrauchsmarkierung genau einmal eingelöst. Access- und Refresh-Tokens
  tragen eine gemeinsame `family_id`; die Wiederverwendung eines verwendeten
  Refresh-Tokens oder der Widerruf eines Access-Tokens, Refresh-Tokens oder
  Grants widerruft die gesamte Familie aller Access- und Refresh-Tokens; der
  optionale `token_type_hint` erweitert oder verengt den Widerruf nicht.
  Kontowiederherstellung, Zurücksetzen, Löschen und Zusammenführen widerrufen
  persönliche und OAuth-Tokens, offene Codes, persönliche Clients und
  Downloadfreigaben. Eine Kontosperre widerruft GraphQL-Lesetokens,
  OAuth-Tokens und -Codes, persönliche Clients und Downloadfreigaben, erhält
  aber DAV-fähige Wildcard- und Legacy-Tokens. Rechteänderungen widerrufen die
  Downloadfreigaben.
- Introspection meldet ein Token nur als aktiv, wenn Client, Konto,
  Organisation, Scopes und Ablauf es für die GraphQL-API tatsächlich nutzbar
  machen.
- Client- und Token-Widerruf wirken sofort, weil die Authentifizierung pro
  Anfrage frisch aus der Datenbank auflöst. Secrets und Tokens werden nicht
  protokolliert; fehlgeschlagene Client-Authentifizierungen und ausdrückliche
  Ablehnungen auf der Zustimmungsseite werden pseudonym auditiert.

## Effektive Berechtigung

Die effektive Berechtigung ist immer die Schnittmenge aus:

1. Rechten des handelnden Kontos bzw. des organisationsgebundenen
   Dienstkontos,
2. den ausdrücklich erteilten Lesescopes,
3. dem organisatorischen Geltungsbereich (inklusive aktiver
   Unterorganisationen) und
4. der fachlichen Autorisierung durch Policies bzw. die zentralen
   Kalenderzugriffsdienste.

Es gilt Default deny. Direkte ID-Abfragen auf fremde oder nicht sichtbare
Objekte liefern `null`, ohne Existenz oder Grund offenzulegen. Listen, Filter,
verschachtelte Relationen, Zähler und Downloadlinks werden mit demselben
Kontext geprüft. Fehlermeldungen, Cache-Header und Auditlogs enthalten keine
vertraulichen Query-Inhalte, Tokens oder internen Pfade. Rechteentzug wirkt
auch auf bereits ausgestellte Tokens, weil bei jeder Anfrage und bei jeder
Download-Einlösung neu geprüft wird.

## Dateidownloads ohne zusätzliche REST-API

Dateimetadaten werden ausschließlich über GraphQL geliefert. Die Binärdatei
wird über einen kurzlebigen HTTPS-GET unter
`/api/graphql/v1/downloads/{token}` ausgeliefert. Es gibt keine Base64-Inhalte,
keine GraphQL-Binärerweiterung und keine allgemeine REST-Schnittstelle.

Bewertet wurde `temporarySignedRoute` bzw. direkte Storage-URLs. Laravels
Signatur schützt Parameter vor Manipulation, bindet aber weder ein
widerrufbares Zugriffskontingent noch einen exakten Authentifizierungskontext
oder eine Auditkette. Deshalb wird ein persistiertes, gehashtes Grant mit
zufälligem Token und zusätzlicher HMAC-Signatur verwendet. Die URL ist opak;
interne Speicherpfade werden nie ausgegeben. Der gemeinsame Dateityp und
Streamingdienst aus ADR 007 (`DocumentArtifact`, `DocumentArtifactService`)
bilden die Grundlage.

- Der Link wird erst beim Abfragen des Feldes `download` erzeugt und ist
  standardmäßig fünf Minuten gültig (30 bis 900 Sekunden konfigurierbar).
- Bei der Einlösung werden Signatur, Existenz, Ablauf, Widerruf, Bindung an
  Datei und Zugriffskontext sowie der aktuelle Berechtigungsstand neu geprüft.
- Vertrauliche Dateien erfordern beim Download zusätzlich ein gültiges
  OAuth- oder persönliches Token mit `documents:read`. Reine Bearer-Links sind
  nur für ausdrücklich freigegebene Inhalte
  (`snapshot.allow_unauthenticated_download = true` und globale Freigabe
  `GRAPHQL_DOWNLOAD_BEARER_ONLY_ALLOWED=true`) zulässig. Direkte
  Storage-URLs werden nicht verwendet.
- Private Dateien werden blockweise aus dem privaten Objektspeicher gelesen,
  während des Pufferns gegen Größe und SHA-256 geprüft und anschließend
  gestreamt. Antworten senden `Cache-Control: private, no-store`,
  `Content-Disposition: attachment`, `X-Content-Type-Options: nosniff`,
  `Referrer-Policy: no-referrer` und eine restriktive CSP.
- Ausgabe, Einlösung und Ablehnung werden mit Client-/Konto-Zuordnung
  auditiert, ohne URL oder Token zu protokollieren. Der Erfolgs-Audit wird erst
  nach erfolgreicher Integritätsprüfung und Streamvorbereitung geschrieben;
  abgelaufene oder widerrufene Links auditieren die gespeicherte
  Grant-Zuordnung, Bearer-only-Downloads ebenso die gespeicherte Zuordnung.
  Downloadfreigaben werden beim Widerruf persönlicher Tokens, OAuth-Tokens
  beziehungsweise deren Familien, beim Widerruf oder der Rotation von Clients
  sowie bei Kontowiederherstellung, Zurücksetzen, Sperren, Löschen,
  Zusammenführen und Rechteänderungen automatisch widerrufen. Scheitert die
  erneute Prüfung von Authentifizierung, Kontext, Scope oder Berechtigung bei
  der Einlösung, wird die konkrete Freigabe dauerhaft widerrufen. Abgelaufene
  Links können durch eine erneute autorisierte GraphQL-Abfrage ersetzt werden.
- Negative Tests decken manipulierte, abgelaufene, widerrufene und fremde
  Links, Token- und Client-Widerruf, Rechteentzug zwischen Ausgabe und
  Einlösung, Integritätsfehler, Auditreihenfolge und HTTPS-Zwang ab.

## Konsequenzen

Die Auth- und Downloadpfade bleiben klein, nachvollziehbar und ohne
Schreibflächen. Neue Scopes oder Schreibzugriffe bedürfen einer neuen
Produktentscheidung und einer neuen API-Hauptversion. Die OAuth- und
Downloadtabellen sind Teil der regulären Datenbanksicherung; Hashes und Grants
werden nicht in Logs oder Backups außerhalb der vorgesehenen Sicherung
dupliziert.
