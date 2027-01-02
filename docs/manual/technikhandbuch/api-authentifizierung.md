[//]: # (TOC: 8. API-Authentifizierung)

# API-Authentifizierung

Die API ist standardmäßig mit `auth:sanctum,api` abgesichert. Öffentliche API-Routen sind nur dort zulässig, wo die Öffentlichkeit fachlich eindeutig beabsichtigt ist.

## Was das praktisch bedeutet

- Grundsätzlich braucht jeder `/api`-Endpunkt eine Anmeldung.
- Alle schreibenden API-Aufrufe sind geschützt.
- Auch lesende Endpunkte gelten standardmäßig als intern oder benutzerbezogen und sind deshalb ebenfalls geschützt.
- Aktuell ist nur der Health-Check unter `/api/health` öffentlich erreichbar.

Browseraufrufe der Anwendung verwenden die Sanctum-Sitzung mit CSRF-Schutz.
Externe Clients authentifizieren sich mit einem persönlichen Sanctum-Token im
`Authorization: Bearer …`-Header. Der Query-Parameter `api_token` ist seit #271
nicht mehr zulässig: Er würde Zugangsdaten in Server-, Proxy- und Browserlogs
sowie in der Browserhistorie hinterlassen.

Bestehende Integrationen mit dem bisherigen Benutzerfeld `users.api_token`
bleiben zunächst gültig, werden aber beim ersten Bearer-Header-Login
einmalig rotiert: Die Anwendung erzeugt ein persönliches Sanctum-Token namens
`API-Token` und gibt es genau einmal im Antwort-Header
`X-Rotated-Api-Token` im Klartext zurück. Der bisherige Bearer-Wert bleibt
während der konfigurierten Gnadenfrist (`auth.api_token_rotation.grace_minutes`,
Standard sieben Tage) weiterhin gültig und wird danach dauerhaft abgelehnt.
Das rotierte allgemeine Wildcard-Token funktioniert ab der Rotation sofort.
Im Tokenbereich (Profil unter **Sicherheit → Tokens verwalten**) tragen neu
erzeugte GraphQL-Lesetokens ausschließlich ausgewählte Lesescopes und werden
auf den bestehenden API-, Extranet-, CalDAV- und ICS-Pfaden abgelehnt;
allgemeine Wildcard-Tokens können dort nur ausdrücklich mit dem
Verwendungszweck **Allgemeines API-Token (Wildcard)** angelegt werden. Bereits
gehashte Legacy-Werte werden ohne Kenntnis des Klartextwerts
rotiert, weil die Anfrage den gesendeten Bearer-Wert mit dem gespeicherten
SHA-256-Wert vergleicht.

Die Rotation ist über `auth.api_token_rotation.enabled` abschaltbar. Wird sie
abgeschaltet, bleibt der Legacy-Guard unverändert aktiv; dies ist ausschließlich
für ein kontrolliertes Übergangsfenster bei Problemen mit einzelnen Clients
vorgesehen und keine dauerhafte Konfiguration. Für DAV-Clients, die keine
Antwort-Header auslesen können, muss vor Ablauf der Gnadenfrist ein allgemeines
Wildcard-Token bereitstehen; ein ausschließlich für GraphQL bestimmtes
Lesetoken mit ausgewählten Scopes ist für DAV nicht zulässig.

Persönliche Tokens werden ausschließlich im Tokenbereich einmalig im Klartext
ausgegeben und danach gehasht gespeichert. Der Tokenbereich ist über
**Profil → Sicherheit → Tokens verwalten** unter `/user/tokens` erreichbar. Eine
vorwärtsgerichtete Datenbankmigration hasht auch bisherige Klartextwerte, ohne
den von Integrationen gesendeten Token zu ändern; bereits gehashte Werte bleiben
unverändert. Persönliche Tokens lassen sich im Tokenbereich widerrufen; das
Löschen widerruft auch zugehörige Download-Grant-Zuordnungen. Der
Kalenderfeed-Token ist auf den Feed beschränkt und wird von der allgemeinen
JSON-API abgewiesen; persönliche GraphQL-Lesetokens werden auf allgemeinen
API-/Extranet-/CalDAV-/ICS-Pfaden abgewiesen.

## CalDAV und iCalendar-Feeds

CalDAV unter `/dav/` verwendet eine eigene HTTP-Basic-Anmeldung: Als
Benutzername dient die E-Mail-Adresse eines offiziellen Kontos mit mindestens
einer Kalenderverbindung, als Passwort ein allgemeines persönliches
Sanctum-Token (Wildcard) oder ein im Übergangsfenster noch gültiger
Legacy-API-Token. Kontopasswörter werden an der HTTP-Grenze mit HTTP 401 und
einer `Basic`-Challenge abgelehnt. Reine Kalenderfeed-Tokens mit der Fähigkeit
`calendar:feed` sind ausschließlich für die ICS-Feeds unter `/ical/...`
bestimmt und werden an `/dav/` ebenfalls mit HTTP 401 abgelehnt; dasselbe gilt
für persönliche GraphQL-Lesetokens. Die Prüfung erfolgt in
`AuthenticateDavApiToken`.
Fehlgeschlagene Versuche werden pro E-Mail/IP ratenbegrenzt, ohne
Zugangsdaten oder Tokens zu protokollieren. Entfernte oder nicht offizielle
Konten erhalten ebenso wenig DAV-Zugriff; die separate Kontosperre im
Administrationsbereich bleibt gemäß dem Administratorenhandbuch vom
persönlichen DAV-Token unberührt.

Die DAV-Routen sind von Web-Sitzung, Cookies, CSRF und Inertia-Middleware
befreit. Sie setzen keine Session- oder XSRF-Cookies, und der authentifizierte
Benutzer wird pro Request gesetzt, ohne eine Web-Sitzung zu schreiben. Die
Anfrage wird direkt von `CalDavController` und den CalDAV-Diensten unter
`app/CalDAV` verarbeitet; Antworten sind reguläre Laravel-Responses. Dadurch
werden weder PHP-Superglobals noch direkte `header()`-/`echo()`-Ausgaben oder
eine eigene HTTP-Server-Instanz verwendet, was die Nutzung unter Octane/Swoole
mit langlebigen Workern absichert.

Jeder DAV-Benutzer sieht ausschließlich seinen eigenen Principal, seine eigene
Calendar-Home und seine eigenen Kalenderverbindungen. Fremde Kalenderpfade und
Objekt-URIs liefern sichere 404-DAV-Antworten. `PROPFIND` mit Depth 0/1,
`calendar-query`, `calendar-multiget`, `sync-collection`, `GET`/`HEAD` auf
`.ics`, `OPTIONS` und die Weiterleitung von `/.well-known/caldav` auf `/dav/`
werden unterstützt; nicht unterstützte Schreibmethoden antworten mit HTTP 405.

iCalendar-Abonnements und Exportlinks (`/ical/...`) bleiben getrennt von
CalDAV: Dort steckt der persönliche Zugangsschlüssel im Link. Beide Wege
akzeptieren keine abgelaufenen Legacy-Tokens und keine persönlichen
GraphQL-Lesetokens; widerrufene Tokens sperren den Zugang sofort.

## Allgemeine Ratenbegrenzung

Zusätzlich zu den gezielten Limits der Anmelde-, Passkey- und Feedback-Routen
gilt eine konfigurierbare Anti-Automatisierung für Endpunkte, die sich
massenhaft automatisieren lassen:

| Kategorie | Betroffene Anfragen | Standard |
| --- | --- | --- |
| `login` | Anmeldeseite, Demo-Login, E-Mail-Link und Passkey-Anmeldung | 60 pro Minute je IP |
| `offering` | signierte öffentliche Opfererfassung unter `/opfer/…` | 60 pro Minute je IP |
| `registration` | Anmeldemaske unter `/anmelden/…` und Anmeldungs-Embeds mit Formulardaten | 60 pro Minute je IP |
| `api_read` | lesende API-Anfragen, ausgenommen `/api/health` | 600 pro Minute je IP |
| `api_write` | API-Anfragen mit POST, PUT, PATCH oder DELETE | 120 pro Minute je IP |

Die Werte liegen unter `auth.anti_automation.limits` und sind über
`ANTI_AUTOMATION_ENABLED`, `LOGIN_RATE_LIMIT`, `OFFERING_RATE_LIMIT`,
`REGISTRATION_RATE_LIMIT`, `API_READ_RATE_LIMIT` und `API_WRITE_RATE_LIMIT`
konfigurierbar. Ein Wert unter eins deaktiviert die jeweilige Kategorie.
Überschreitungen liefern HTTP 429 mit `Retry-After`, `X-RateLimit-Limit`,
`X-RateLimit-Remaining` und `X-RateLimit-Reset`; JSON-Clients erhalten zusätzlich
eine `message` mit dem Zeitpunkt der Freigabe. Die Zählung erfolgt je Quell-IP;
hinter einem Proxy ist daher eine korrekt konfigurierte
`TRUST_PROXY`-Einstellung Voraussetzung. Der Health-Check bleibt ausdrücklich
ohne Limit, damit Monitoring und Deployment-Prüfungen nicht beeinflusst werden.


## Externe GraphQL-API und OAuth 2.0

Die externe GraphQL-API unter `POST /api/graphql/v1` ist von der internen API
getrennt und akzeptiert ausschließlich Bearer-Tokens mit expliziten Lesescopes.
Unterstützt werden Authorization Code mit PKCE für delegierte Zugriffe,
Client Credentials für organisationsgebundene Dienstkonten und begrenzte
persönliche Sanctum-Tokens. Wildcard-Tokens, Kalenderfeed-Tokens und der
Legacy-`api_token` werden für GraphQL abgelehnt. Persönliche
GraphQL-Lesetokens werden demgegenüber auf bestehenden API-, Extranet-,
CalDAV- und ICS-Pfaden abgelehnt; bestehende Wildcard- und Legacy-Tokens
bleiben dort kompatibel. Für GraphQL-Lesetokens verlangt die Tokenverwaltung
mindestens einen Lesescope und erzeugt kein Wildcard-Token; ein allgemeines
Wildcard-Token entsteht ausschließlich über den ausdrücklichen Verwendungstyp
**Allgemeines API-Token (Wildcard)**.
Token-, Revoke- und Introspection-Endpunkte lesen Credentials und
Tokenparameter ausschließlich aus Authorization-Header beziehungsweise
Request-Body; Query-Parameter werden ignoriert und Mehrfachauthentifizierung
sowie abweichende Client-Authentifizierungsmethoden werden abgelehnt.
Code- und Refresh-Einlösung sind transaktional und mittels Zeilensperre
atomar abgesichert; Refresh-Reuse sowie Grant- oder Token-Widerruf widerrufen
die gesamte Access-/Refresh-Familie. Introspection meldet nur tatsächlich
aktivierbare Tokens als aktiv. Kontowiederherstellung, Zurücksetzen, Löschen
und Zusammenführen widerrufen alle persönlichen und OAuth-Tokens, offenen
Autorisierungscodes, persönliche OAuth-Clients und Downloadfreigaben. Eine
Kontosperre widerruft GraphQL-Lesetokens, OAuth-Tokens und -Codes,
persönliche OAuth-Clients sowie Downloadfreigaben; allgemeine Wildcard-Tokens
und der Legacy-`api_token` bleiben als DAV-Zugang erhalten. Rechteänderungen
widerrufen ausschließlich die zugehörigen Downloadfreigaben; Tokens und
Clients bleiben bestehen, ihre Berechtigungen werden aber bei jedem Zugriff
neu geprüft.
Die Tokenendpunkte liegen stateless unter `/oauth/token`, `/oauth/revoke` und
`/oauth/introspect`; die Zustimmungsseite unter `/oauth/authorize` nutzt die
angemeldete Web-Sitzung. Details, Beispiele und Fehlercodes stehen im Kapitel
[Externe GraphQL-API v1](graphql-api.md) sowie in
[ADR 009](adr/009-oauth-tokens-und-dateidownloads.md).

## Projektbezug

Im Projekt sind unter anderem diese Bausteine sichtbar:

- Sanctum für Sitzungen und persönliche API-Tokens
- Kompatibilitäts-Guard `api` für bisherige `api_token`-Zugangsdaten
- Middleware `auth:sanctum,api` als Standard für die komplette API
- Web-Authentifizierung für normale Oberflächenrouten
- interne Vue-Komponenten verwenden `this.$api()` mit der angemeldeten
  Sanctum-Sitzung; ein dauerhaftes API-Token wird nicht mehr in die Seite
  eingebettet

## Zwei-Faktor-Authentifizierung im Web-Login

Die Web-Benutzertabelle enthält die vier nullable Zustandsfelder der
Zwei-Faktor-Authentifizierung. Das TOTP-Paket wird ausschließlich über das
`App\Models\People\User`-Modell eingebunden:

- `two_factor_secret` wird über den Eloquent-Cast `encrypted` verschlüsselt.
- `two_factor_recovery_codes` verwendet standardmäßig den Hashing-Modus des
  Pakets; die Klartext-Codes werden nur bei der Ausgabe nach der Erzeugung
  bereitgestellt.
- `two_factor_confirmed_at` kennzeichnet die aktivierte Einschreibung.
- `two_factor_last_used_timestep` schützt gegen die Wiederverwendung eines
  erfolgreichen TOTP-Zeitfensters.

Die Migration zielt unveränderlich auf `users` und hat absichtlich keinen
automatischen Rückwärtsweg. Vor Migrationen gelten daher die Backup- und
Restore-Regeln des Administratorenhandbuchs; ein Image-Rollback ohne passenden
Datenbank-Restore ist nur für die expandierte, noch kompatible Schemaänderung
zulässig.

Die geschützten Web-Endpunkte für die persönliche Einschreibung sind:

- `POST /profil/zwei-faktor/start`: erfordert eine authentifizierte Sitzung,
  sperrt die User-Zeile und gibt die Provisionierungs-URI sowie die einmaligen
  Recovery-Codes zurück.
- `POST /profil/zwei-faktor/bestaetigen`: prüft einen 6- bis 8-stelligen TOTP-
  Code, akzeptiert die vom Paket vorgesehenen Leerzeichen oder Bindestriche
  und aktiviert den Faktor nur bei einer laufenden Einschreibung.
- `POST /profil/zwei-faktor/deaktivieren`: erfordert eine authentifizierte Sitzung
  und löscht den Faktor unter derselben Zeilensperre.

Alle drei Routen liegen in der authentifizierten CSRF-geschützten Web-Gruppe.
Codefehler werden ohne Konto- oder Zustandsdetails gemeldet; TOTP-Rate-Limits
gelten pro Benutzerkonto und liefern bei einer temporären Sperre HTTP 429. E-Mail-Link-Anforderungen werden nach Quell-IP und normalisierter E-Mailadresse begrenzt. Die Antworten enthalten weder den TOTP-Secretwert als eigenes Feld noch die sensiblen User-Modellattribute.

Das Middleware-Gate für Sicherheits-Onboarding läuft auch in den API- und Extranet-Gruppen. Nach dem passenden E-Mail-Link-Login können API-Anfragen daher bis zur Faktoreinrichtung oder einer aktuellen Sitzungsfreigabe auf die Onboarding-Seite umgeleitet werden. `APP_URL` wird automatisch als Sanctum-Stateful-Domain ergänzt, damit gleich-originige Browseranfragen die Sitzung verwenden. Externe Bearer-Token-Clients müssen die Einrichtung im Browser abschließen.

Passkey- und TOTP-Verwaltungsrouten setzen eine authentifizierte Sitzung voraus.
Sie lehnen Stellvertretersitzungen ab.
Passkey-Registrierung bleibt an eine frische WebAuthn-Challenge und User
Verification gebunden; der TOTP-Faktor wird erst nach erfolgreicher Codeprüfung
aktiviert.

Das separate Sperrkennzeichen `users.is_locked` wird von Web-Anmeldungen und
dem authentifizierten Web-Middleware-Gate ausgewertet. Die Kontosperre
widerruft GraphQL-Lesetokens, OAuth-Tokens und -Codes, persönliche OAuth-Clients
sowie Downloadfreigaben. DAV verwendet weiterhin separat gespeicherte
API-Zugangsdaten und bleibt bei einer Web-Kontosperre über allgemeine
Wildcard- und Legacy-Tokens unverändert. Beim Zurücksetzen eines Kontos auf
eine Person ohne Konto werden dagegen `api_token`, persönliche API-Tokens,
Passkeys, TOTP-Faktoren und offene Web-Anmeldungen widerrufen.

Der Super-Admin-Endpunkt `POST /admin/benutzer/{user}/login-link` erzeugt für
ein aktives, nicht gesperrtes Nicht-Super-Admin-Konto einen 256-Bit-Nonce und
verbraucht vorherige offene Login-Links dieses Kontos. In der Tabelle
`passwordless_login_links` wird nur der SHA-256-Hash gespeichert; die Antwort
enthält einmalig die Login-URL und den UTC-Ablaufzeitpunkt nach 60 Minuten. Die
Antwort ist nicht cachebar, wird nicht per E-Mail versendet und der Endpunkt
wird von Telescope ausgeschlossen. Die URL führt durch denselben Bestätigungs-
und TOTP-Ablauf wie ein per E-Mail versendeter Link.
## Empfehlung für Integrationen

- Neue produktive Integrationen dürfen nicht von implizit öffentlichen Endpunkten ausgehen.
- Neue GraphQL-Integrationen verwenden ein persönliches Token mit ausgewählten
  Lesescopes oder einen OAuth-Client und senden es ausschließlich im
  Bearer-Header, nie in Cookie-Sitzungen oder Query-Parametern.
- Bestehende Clients mit `api_token` müssen nicht gleichzeitig umgestellt
  werden. Die Migration erhält den ursprünglichen Zugangswert. Beim ersten
  Bearer-Header-Login wird automatisch ein allgemeines persönliches
  Wildcard-Token erzeugt und im Header `X-Rotated-Api-Token` geliefert; Clients
  sollten diesen Wert übernehmen und für weitere Anfragen verwenden. Nach der
  Gnadenfrist wird der alte Wert abgelehnt. Im Tokenbereich neu angelegte
  Tokens tragen ausschließlich GraphQL-Lesescopes und sind für interne API-,
  Extranet-, CalDAV- und ICS-Pfade nicht zulässig.
- Ein Token im Query-String wird nicht akzeptiert; die Umstellung muss immer
  über den Bearer-Header erfolgen.
- CalDAV-Clients verwenden HTTP Basic mit E-Mail-Adresse plus allgemeinem
  persönlichen Wildcard-Token oder gültigem Legacy-Token; GraphQL-Lesetokens
  werden abgelehnt. iCalendar-Clients verwenden den einmalig erzeugten
  Feed-Link. Vorgeschaltete Proxys müssen den `Authorization`-Header
  unverändert weiterreichen und dürfen für `/dav/*` keine konkurrierende eigene
  Basic-Authentifizierung erzwingen.
- Vor dem Einsatz sind Route, Controller, erwartete Rechte und Datenumfang zu prüfen.
- Für dokumentierte Schnittstellen sollte zusätzlich die generierte OpenAPI-Spezifikation bereitgestellt werden.

## Typische geschützte Bereiche

- Kalenderdetails und Schnellauswahlen
- Gottesdienst-CRUD und Personenzuordnungen
- Liturgie-Bearbeitung, Lied- und Textsuche
- Teams, Gemeinden, Pools, Berichte und Inbox-Funktionen

## Typische öffentliche oder halböffentliche Bereiche

- Health-Check unter `/api/health`

Wenn ein neuer API-Endpunkt öffentlich bleiben soll, muss das in Route, Controller und Dokumentation ausdrücklich erkennbar sein. Ein „historisch gewachsener“ öffentlicher GET-Endpunkt ist kein ausreichender Grund.

### Diagnose der Passkey-Registrierung

Profil und Sicherheitseinrichtung verwenden `resources/js/lib/passkeyRegistration.js`. Der Ablauf lädt Optionen, ruft den bereits verwendeten SimpleWebAuthn-Adapter `startRegistration` auf und sendet das Credential zur unveränderten Laravel-Passkeys-Validierung. Die Browseroptionen enthalten keine `authenticatorAttachment`-Beschränkung, `residentKey=required`, `requireResidentKey=true`, `userVerification=required`, `attestation=none` sowie ES256/RS256. Eine Plattform-Verfügbarkeitsabfrage wird nicht als Voraussetzung verwendet: Auch externe oder synchronisierte Passkeys müssen möglich bleiben. Siehe [WebAuthn](https://www.w3.org/TR/webauthn-3/#dictdef-authenticatorselectioncriteria) und [SimpleWebAuthn](https://simplewebauthn.dev/docs/packages/browser/).

Jeder Versuch erhält eine zufällige UUID im Header `X-Passkey-Request-ID`. Options- und Speicherrouten übernehmen ausschließlich gültige UUIDs, sonst erzeugen sie eine neue. Fehlerhafte Serverantworten werden mit ID, Phase und Status protokolliert. Challenge, Origin-Prüfung, Benutzerverifikation und Einmalverwendung bleiben unverändert; nach 60 Sekunden ist ein neuer Versuch erforderlich. `excludeCredentials` wird bei jedem Optionsabruf aus den noch vorhandenen Passkeys geladen.

`POST /user/passkeys/diagnostics` (`user.passkeys.diagnostics`) benötigt eine authentifizierte Sitzung, CSRF-Schutz und keine Stellvertretung; die separate Drosselung erlaubt sechs Meldungen pro Minute. Der JSON-Body enthält `correlation_id` (UUID), `phase` (`options`, `authenticator`, `store`), `error` (zugelassener WebAuthn-Exception-Name oder `Other`), `browser` (`Chrome`, `Edge`, `Firefox`, `Safari`, `Other`), `platform` (`Android`, `iOS`, `Windows`, `macOS`, `Linux`, `Other`) und `status` (HTTP-Fehlerstatus 400–599 oder `null`). Erfolg: HTTP 204; ungültige Daten: 422; fehlende Anmeldung: 401; Stellvertretung: 403; Drosselung: 429.

Die Diagnose ist eine nicht verifizierte Browsermeldung und kein Sicherheitsnachweis. Es werden keine rohen Exception-Texte, User-Agent-Zeichenfolgen, Namen, E-Mail-Adressen, Credential-Daten oder Challenges übernommen. Passkey-Requests werden auch in Telescope nicht aufgezeichnet. Die Diagnoseübertragung ist zeitlich begrenzt und blockiert keinen erneuten Versuch. Es entstehen keine neuen Modelldaten; eine Anpassung des DemoBuilders ist nicht erforderlich.
