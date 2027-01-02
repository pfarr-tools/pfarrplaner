[//]: # (TOC: 7. Sicherheitsaudit)

# Sicherheitsaudit

Dieses Kapitel beschreibt den Stand eines vollständigen Sicherheitsdurchgangs auf Web-, API- und Download-Oberflächen von Pfarrplaner.

Die versionierte [OWASP-ASVS-5.0.0-Level-2-Prüfliste](asvs-5.0.0-l2-audit.md) dokumentiert den Anforderungskatalog und den offenen Reviewstand. Die Inventur ist keine Konformitätsaussage; konkrete Evidenz und Gaps werden dort gepflegt.

Die verbindlichen Regeln zu Behebungsfristen, Business-Logic-Limits,
Eingabevalidierung, kombinierten Feldern, Ausgabekontexten, ressourcenintensiven
Funktionen, Schlüsseln, Schutzklassen und Sitzungen stehen in
[Sicherheitsrichtlinien](sicherheitsrichtlinien.md). Auch dort sind geplante
Regeln ausdrücklich als solche gekennzeichnet; die Kapitel behaupten keine
Zertifizierung.

## Ziel des Audits

Geprüft wurden insbesondere:

- ungeschützte Web- und API-Routen
- benutzerdefinierte Controller-Aktionen ohne Policy- oder Gate-Prüfung
- Aktionen, die verschachtelte Ressourcen ohne Besitzprüfung verändern
- Selbstbedienungsfunktionen rund um Profil, Tokens und Benutzerwechsel
- öffentliche Endpunkte mit möglicher Datenpreisgabe
- alte Debug-, Entwickler- und Wartungsoberflächen

## Content Security Policy

HTML-Antworten erhalten eine vollständige, **erzwungene** CSP über den Header
`Content-Security-Policy`. Sie wird aus `src/config/csp.php` von der globalen
Middleware `ContentSecurityPolicyReportOnly` erzeugt. `CSP_ENFORCE` ist
standardmäßig `true`; `CSP_ENFORCE=false` schaltet auf den Report-Only-Header
zurück und ist der dokumentierte Rollback (siehe Betriebshandbuch). Der Caddy
setzt keinen eigenen `Content-Security-Policy`-Header mehr, damit er die
Anwendungspolicy nicht überschreibt.

### Quelleninventar

Die folgende Tabelle ist die verbindliche Grundlage für Erweiterungen. Neue Quellen
werden nur aufgenommen, wenn ein konkreter Aufruf in Blade, Vue oder der
Proxy-Schicht nachgewiesen ist. Es gibt keine pauschalen Wildcards.

| Direktive | Erlaubte Quellen | Nachweis |
| --- | --- | --- |
| `default-src` | `'self'` | Vite-Bundles unter `/build`, lokale Skripte und Bilder. |
| `base-uri`, `form-action` | `'self'` | Keine fremden Formularziele oder Basis-URLs, auch nicht auf Anmeldeseiten. |
| `frame-ancestors` | `'self'` | Verhindert das Einbetten der Oberfläche auf fremden Seiten. |
| `object-src` | `'none'` | Keine Plug-in-Objekte in der Oberfläche. |
| `script-src` | `'self'`, `nonce-<pro Antwort>`, `cdnjs.cloudflare.com`, `cdn.datatables.net`, `cdn.jsdelivr.net`, `code.jquery.com`, `maxcdn.bootstrapcdn.com`, `use.fontawesome.com`, `www.google.com`, `www.gstatic.com` | jQuery, Moment und Tempusdominus in den Legacy-Layouts, Bootstrap auf der öffentlichen Liturgieseite, reCAPTCHA auf `was-ist-der-pfarrplaner`, DataTables im Entwicklungs-Log-Viewer. Die Nonce gilt nur für die von der Middleware freigegebenen Inline-Skripte. |
| `style-src` | `'self'`, `nonce-<pro Antwort>`, `'unsafe-hashes'` mit festen Hashes und dieselben CDN-Hosts wie `script-src` ohne Such- und Tracking-Hosts | Stylesheet-Links in den Legacy-Layouts, öffentlichen Ansichten und eingebetteten Berichten sowie `@import`-Regeln in SCSS. `'unsafe-hashes'` ist auf wenige feste, aus dem Vue-Bundle stammende Inline-Style-Ausdrücke begrenzt und erlaubt keine beliebige Inline-Ausführung; der ZAP-Hinweis `CSP: style-src unsafe-hashes` ist erwartet und dokumentiert. |
| `style-src-attr` | `'unsafe-inline'` | Bewusst begrenzte Ausnahme für datengetriebene Inline-Style-Attribute in Vue-Komponenten; kein `unsafe-inline` für `script-src` oder `style-src`. |
| `img-src` | `'self'`, `data:`, `blob:`, `backend.online-geplant.de`, `cdn.pixabay.com`, `wochenspruch.pfarr.tools`, `www.kirchenjahr-evangelisch.de`, `www.pfarrplaner.de` | Veranstaltungsbilder in Einbettungen, Pixabay-Vorschau im Datei-Uploader, Wochenspruch in Newsletter-Vorschauen, Liturgiebilder und der Lade-Spinner der Streaming-Einbettung. |
| `font-src` | `'self'`, `data:`, `cdnjs.cloudflare.com`, `code.ionicframework.com`, `maxcdn.bootstrapcdn.com`, `use.fontawesome.com` | Icon-Fonts der extern geladenen Stylesheets. |
| `connect-src` | `'self'`, Soketi-Origin aus `PUSHER_SCHEME`/`SOKETI_PORT` und aktuellem Host, `www.google.com` | Inertia- und API-Anfragen, private Broadcast-Kanäle und reCAPTCHA-Anfragen. Die Origin wird aus der Anfrage berechnet, weil Caddy sie nicht kennt. |
| `frame-src` | `'self'`, `www.google.com`, `www.gstatic.com`, `www.youtube.com`, `www.youtube-nocookie.com` | reCAPTCHA-Rahmen und die YouTube-Einbettung der Streaming-Ausgabe. |
| `media-src` | `'self'`, `data:`, `blob:`, `demo.pfarrplaner.de` | `demo.pfarrplaner.de` ist die im DemoBuilder tatsächlich gesetzte Aufzeichnungs-Origin; auf Einbettungsrouten entfällt die Direktive (siehe unten). |
| `worker-src` | `'self'`, `blob:` | Aus Blobs erzeugte Worker. |

Nicht mehr aufgenommen wurden `www.recaptcha.net` und die YouTube-Thumbnail-Hosts
`i.ytimg.com`/`img.youtube.com`, weil sie in keinem ausgelieferten Template oder
Vue-Pfad vorkommen. Sie werden bei entsprechenden Meldungen gezielt ergänzt.

### Lokale Entwicklung mit Vite

Solange `public/hot` vorhanden ist, liefert der Vite-Entwicklungsserver Skripte,
Styles, Fonts und Bilder von seiner eigenen Origin aus (standardmäßig
`http://localhost:5273`). Die Middleware ergänzt diese Origin nur dann in
`style-src`, `img-src` und `font-src` sowie als `ws://`-Variante in
`connect-src`. Ohne Hot-File entfallen alle vier Einträge, sodass
Produktionsantworten unverändert bleiben. Die von `@vite` erzeugten Tags tragen
dieselbe Nonce wie die Inline-Skripte; über `<meta property="csp-nonce" ...>`
erhält auch der Vite-Client die Nonce für injizierte Styles. Damit werden keine
pauschalen Wildcards und keine weiteren `unsafe-inline`-Ausnahmen eingeführt.

Zwei bewusst enge Ausnahmen betreffen ausschließlich öffentliche
Einbettungsrouten (`/services/embed/*`, `/user/embed/*`, `/mitfeiern/*`,
`/report/*/embed`):

- Auf allen diesen Pfaden entfällt `frame-ancestors`, weil die Endpunkte
  Produktfunktion sind und in fremden Seiten eingebettet werden. Statt einer
  Wildcard wird die Direktive nur dort weggelassen; der Caddy entfernt für
  diese Pfade zusätzlich `X-Frame-Options`.
- Auf den Berichtseinbettungen (`/services/embed/*`, `/report/*/embed`)
  entfällt `media-src`, weil `recording_url` ein benutzerdefinierter
  Audio-Link ist und keine feste Origin existiert. Ein `https:`-Schema-Platzhalter
  wäre eine pauschale Wildcard und wird nicht verwendet.

### Inline-Ausführung

Die Middleware erzeugt pro Antwort eine kryptografische Nonce, gibt sie als
`$cspNonce` an alle Views und ergänzt `script-src` und `style-src` um
`nonce-<Wert>`. Alle ausgelieferten Inline-`<script>`- und `<style>`-Elemente
tragen `nonce="{{ $cspNonce }}"`. Das betrifft `@routes()` beziehungsweise
dessen direkten `BladeRouteGenerator`-Aufruf und `window.Laravel` in
`app.blade.php`, das Sitzungs-Bootstrap-Skript in `layouts/app.blade.php`
sowie ältere Formular- und Einbettungsvorlagen.
`style-src-attr 'unsafe-inline'` bleibt als eng begrenzte Ausnahme für
datengetriebene Vue-Style-Attribute bestehen; `script-src 'unsafe-inline'`,
`style-src 'unsafe-inline'` und `unsafe-eval` werden nicht verwendet.

Inline-Event-Handler wurden an der Ursache entfernt: Logout-Links sind jetzt
Formular-Buttons, Bestätigungs- und Kopieraktionen laufen über
`data-*`-Attribute und delegierte Event-Listener in `layouts/app.blade.php` sowie in
`attachments.js`, und die Einbettung nutzt einen registrierten Listener statt
eines dynamisch benannten `onclick`.

### Entscheidung für die Umsetzung in Laravel

Die vollständige Policy liegt in der Anwendung, nicht im Caddy. Nur die
Anwendung kennt die konfigurierte Soketi-Origin und die Nonce der Antwort, und
nur dort liegen der Report-Endpunkt und der Modus-Umschalter (`CSP_ENFORCE`).
Die Middleware ist pro Anfrage zustandslos und damit auch unter Octane sicher.
Der Caddy setzt keinen eigenen
`Content-Security-Policy`-Header mehr, weil ein solcher Header die
Anwendungspolicy überschreiben würde; `X-Content-Type-Options` und
`X-Frame-Options` bleiben für statische und proxierte Antworten erhalten,
wobei `X-Frame-Options` auf Einbettungspfaden gezielt entfernt wird. Die
ZAP-Test-Caddyfile spiegelt diese Konfiguration.

### Ausrollung und Erzwingung

Die vollständige CSP ist jetzt **erzwungen**; `CSP_ENFORCE` ist standardmäßig
`true`. Die Inline-Ausführung ist über Nonces freigegeben, Inline-Event-Handler
sind entfernt, und die beiden rechtmäßigen Einbettungsfälle sind eng begrenzt
ausgenommen. Vor dem Rollout wurden die E2E-Suite im Erzwingungsmodus und die
ZAP-Baseline ausgeführt; `csp.spec.js` prüft dabei, dass Anmeldung und
Startseite keine CSP-Verstöße erzeugen.

**Rollback:** `CSP_ENFORCE=false` in der `.env` der betroffenen Umgebung
setzen und die App-, Horizon- und Scheduler-Dienste mit der vorhandenen
Umgebung neu erstellen. Die Middleware sendet dann wieder
`Content-Security-Policy-Report-Only`; eine Datenbankänderung oder ein
Image-Rollback ist dafür nicht nötig. Der Caddy sendet unverändert keine eigene
CSP. Vor einem Produktiv-Update gelten weiterhin Backup und verifizierter
Wiederherstellungspfad; Berichte des Report-Only-Modus sind kein Nachweis für
blockierte Anfragen.

Browserberichte gehen an `POST /csp-report`. Der Endpunkt ist schreibgeschützt,
auf 30 Anfragen pro Minute begrenzt und wegen des browsergesteuerten, nicht
authentifizierten Report-POSTs von der CSRF-Prüfung ausgenommen. Der Controller
verwirft Berichte über 8 KiB und protokolliert nur Direktive, Schema/Ursprung
der blockierten Quelle und einen gekürzten Hash des Dokumentpfads.
Vollständige URLs, Querystrings und Rohberichte werden nicht gespeichert.

ZAP bewertet nun einen erzwingenden Header. Verbleibende CSP-Hinweise werden
im Ergebnis des Nachlaufs gegen die hier dokumentierten Ausnahmen geprüft; ein
Hinweis allein ist kein Beleg für eine blockierte Anfrage. Der aktuelle Stand
und die offenen Arbeiten sind in
[Issue #223](https://github.com/pfarr-tools/pfarrplaner/issues/223)
dokumentiert.

## Weitere Browser-Schutzmechanismen

Die globale Middleware `ForceDomain` wendet die Schutzheader aus
`config/security.php` auf jede Antwort an. `Referrer-Policy` ist
`strict-origin-when-cross-origin`; Endpunkte mit einmaligen Login-Links setzen
weiterhin gezielt `no-referrer`, weil die Middleware vorhandene Werte nicht
überschreibt. HSTS enthält `includeSubDomains` und wird nur auf HTTPS-Antworten
gesetzt, sodass lokale HTTP-Entwicklung nicht blockiert wird. HTTP-TRACE wird
vor der Anwendung mit HTTP 405 abgewiesen; der produktive Caddy stoppt die
Methode ebenfalls.

CORS verwendet für reguläre Antworten die feste Allowlist aus
`CORS_ALLOWED_ORIGINS`, standardmäßig die Origin aus `APP_URL`. Öffentliche
Embed-Routen mit der `cors`-Middleware geben die im Embed-Link angegebene
Origin frei, wenn sie mit dem `Origin`-Header des Browsers übereinstimmt. Für
diese Einbettung ist keine zusätzliche Betreiber-Konfiguration nötig;
authentifizierte Routen bleiben auf die Allowlist beschränkt. `ForceDomain`
erhält den Embed-Header nur bei passender Link- und Browser-Origin. Antworten
mit CORS-Freigabe enthalten `Vary: Origin`.

Der Session-Cookie trägt bei HTTPS und ohne `SESSION_DOMAIN` den Präfix
`__Host-`; der JavaScript-lesbare XSRF-Cookie trägt dort `__Secure-`. Für
bestehende Clients bleibt `XSRF-TOKEN` als zweiter Cookie erhalten. Über HTTP
werden die historischen Namen verwendet, damit Anmeldung und CSRF weiterhin
funktionieren.

Trust-Proxies werden über `TRUSTED_PROXIES` als konkrete IPs oder CIDR-Blöcke
konfiguriert. Der Legacy-Wert `TRUST_PROXY=*` wird nicht mehr als Wildcard
übernommen, und ein clientseitiger `Forwarded`-Header wird vor der Anwendung
entfernt. Die Regressionstests liegen in `CorsHeadersFeatureTest`,
`SecurityHeadersFeatureTest`, `TraceMethodHeadersFeatureTest`,
`TrustProxiesHeadersFeatureTest` und `CookieHeadersFeatureTest`.

### WebSocket-Handshake und Transport (V4.4.1, V4.4.2)

Soketi wird nicht mehr mit einer pauschalen Origin freigegeben.
`SOKETI_ALLOWED_ORIGINS` enthält in Produktion eine zwingend gesetzte,
kommaseparierte Liste exakter Browser-Origins. Das Soketi-Entrypoint schreibt
diese Liste in `cors.origin` der Laufzeitkonfiguration und lehnt leere Werte,
`*` sowie Platzhalter-Hosts ab. Weil Soketi eine partielle `cors`-Sektion nicht
mit den Standardwerten zusammenführt, schreibt das Entrypoint zugleich die
erlaubten Methoden und Header; sonst bricht `corsMiddleware` beim ersten
HTTP-Request ab. Da Soketi 1.6.1 den Handshake selbst nicht
nach der Origin filtert, prüft der produktive Caddy zusätzlich jede Anfrage
unter `/app/*`: Nur wenn der `Origin`-Header exakt `https://<Host>` der
angefragten App entspricht, wird an `soketi:6001` weitergeleitet; andere
Origins erhalten HTTP 403. Der Caddy wartet auf den Soketi-Gesundheitscheck.
Für die Entwicklung ist `http://localhost:8180` die dokumentierte Vorgabe.

Der Browser erreicht Soketi in Produktion ausschließlich über den TLS-Endpunkt
des Caddy unter `wss://<Host>/app/<Key>`; ein Soketi-Hostport wird nicht
veröffentlicht. `src/config/broadcasting.php` liefert dafür getrennt den
Browserport 443 und das Browserschema `https`, während der serverseitige
Broadcast weiterhin über das interne `PUSHER_HOST`/`PUSHER_PORT` läuft.
`ServiceRealtime.js` erzwingt `wss` zusätzlich aus
`window.location.protocol`, sodass eine abweichende Serverangabe keine
gemischten Inhalte erzeugen kann. Die Absicherung wird durch die
JavaScript-Tests `ServiceRealtime.test.js` und
`ServiceRealtimeSecure.test.js`, die WebSocket-URL-Prüfung in
`realtime.spec.js` und die statische Prüfung
`docker/soketi/check-allowed-origins.sh` belegt.

## Sicherheitsprotokollierung und Log-Inventar

Sicherheitsereignisse werden über einen festen Katalog protokolliert. Zuständig
ist `App\Services\SecurityEventLogger`; die Listener unter `app/Listeners`
liefern die Ereignisse aus den Laravel-Authentifizierungsereignissen und aus
fertigen HTTP-Antworten. Die Umsetzung ist im
[Design-Dokument](../../superpowers/specs/2026-12-02-security-logging.md)
begründet und schließt die ASVS-Lücken V16.1.1, V16.3.1, V16.3.3 und V16.4.1
aus [#252](https://github.com/pfarr-tools/pfarrplaner/issues/252),
[#273](https://github.com/pfarr-tools/pfarrplaner/issues/273),
[#274](https://github.com/pfarr-tools/pfarrplaner/issues/274) und
[#289](https://github.com/pfarr-tools/pfarrplaner/issues/289).

### Ereigniskatalog

| Ereigniscode | Auslöser | Stufe | Verfahren |
| --- | --- | --- | --- |
| `auth.login.success` | `Illuminate\Auth\Events\Login` aus erfolgreicher Anmeldung | info | `passkey`, `email_link`, `totp`, `demo` oder `session`, aus dem Routennamen abgeleitet |
| `auth.login.failure` | fehlgeschlagener Anmeldeversuch oder Ablehnung einer Passkey- beziehungsweise TOTP-Prüfung | warning | `passkey`, `totp` oder `session` |
| `auth.logout` | `Illuminate\Auth\Events\Logout` | info | `session` |
| `auth.admin.recovery` | administrative Wiederherstellung eines verlorenen Faktors | info oder warning | `admin_link` |
| `control.rate_limit` | HTTP 429 auf einer beliebigen Route | warning | aus dem Routennamen abgeleitet |
| `control.validation` | HTTP 422 auf `login.link.request`, `user.two-factor.recover`, `csp-report` (413) oder `user.passkeys.*` | warning | passend zur Route |
| `control.authorization` | HTTP 403 auf `user.two-factor.recover` oder `user.passkeys.*` | warning | `admin_link` oder `passkey` |
| `control.business_logic` | HTTP 422 auf `login.link.confirm`, also ein abgelaufener, bereits verbrauchter oder sonst abgelehnter Anmeldelink | warning | `email_link` |

Der Katalog ist bewusst begrenzt. Normale 422-Antworten der Fachlogik werden
nicht flächig protokolliert; nur die aufgelisteten sicherheitsrelevanten Routen
sind erfasst. Jeder Eintrag trägt ein festes `outcome` (`success`, `failure`
oder `blocked`), einen festen `reason` aus dem Katalog, den Routennamen und
gegebenenfalls den HTTP-Status. Freitext aus Anfragen oder Ausnahmen wird nicht
übernommen.

### Datenminimierung und Normalisierung

Protokolliert werden ausschließlich vordefinierte Codes und ein pseudonymer
Verweis auf Akteur (`actor_ref`), Ziel (`target_ref`) und Anfragequelle
(`source_ref`). Die Verweise sind HMAC-SHA-256-Auszüge mit `APP_KEY` als
Schlüssel und je Zweck getrennt. Benutzerkennungen, E-Mail-Adressen, Namen,
IP-Adressen, Passwörter, Passkeys, Anmeldelinks, TOTP- und Recovery-Codes,
API-Tokens, Supportfall-Referenzen sowie vollständige URLs und Querystrings
gelangen nicht in die Protokolle. `Failed::$credentials` wird von keinem
Listener gelesen. Die persistente Audit-Tabelle `two_factor_recovery_audits`
bleibt die fachliche Beweiskette für administrative Wiederherstellungen.

Alle Kanäle mit Ausnahme des nicht konfigurierten `errorlog`-Kanals nutzen
`App\Support\LoggingSafeLineFormatter`. Er schaltet Inline-Zeilenumbrüche und
Stacktraces ab und normalisiert Nachricht, Kontext und Extra zentral über
`App\Support\LoggingValueNormalizer`. CR, LF, CRLF, NEL (U+0085), die
Unicode-Zeilentrenner U+2028/U+2029 und weitere Steuerzeichen werden als
Escape-Sequenzen geschrieben, einzelne Textwerte auf 512 Zeichen begrenzt.
Damit können insbesondere `user_agent`, `referer` und `x-forwarded-for` aus dem
HTTP-419-Kanal keine gefälschten Protokollzeilen erzeugen. Ein explizit
konfiguriertes `LOG_STDERR_FORMATTER` bleibt erhalten; ein leerer Wert fällt
auf den sicheren Formatter zurück.

### Log-Inventar

| Kanal | Ziel und Format | Ereignisse | Zugriff | Aufbewahrung |
| --- | --- | --- | --- | --- |
| `stack` (Standard) | Bündelt die unten genannten Kanäle; keine eigene Ausgabe | alle Anwendungsereignisse | über die gebündelten Ziele | siehe dort |
| `stderr` | `php://stderr`, eine Zeile im Format `[Datum Uhrzeit] kanal.STUFE: Nachricht Kontext Extra` | Anmeldung, Abmeldung, Kontrollablehnungen, CSRF-419, nicht unterdrückte Ausnahmen, CSP-Verstöße | Container-Log-Treiber der Umgebung; kein HTTP-Zugriff | Rotation des Host-Log-Treibers; kein eigenes Löschfenster in der Anwendung |
| `daily` (optional, `DAILY_LOGS=true`) | `storage/logs/<sapi>/laravel.log`, tägliche Datei, Modus 0664, gleiches Zeilenformat | wie `stderr` | Dateisystem des App-Containers und Volume-Zugriff der Betreiber:innen | `days=14` |
| `sentry_logs` (optional, `SENTRY_LOGS=true`) | konfigurierte Sentry-/GlitchTip-Senke, HTTPS über das gesonderte `sentry-egress`-Netz | wie `stderr` | Sentry-/GlitchTip-Projekt mit rollenbasierter Zugriffsvergabe | Aufbewahrung nach der Konfiguration des betriebenen Sentry/GlitchTip |
| `csrf419` | `storage/logs/419.log`, eine Zeile je HTTP-419 mit Zeit, Methode, Route, Kanal, Pseudonymverweisen und Header-Präsenz | CSRF-/Token-Mismatch-Ablehnungen | Dateisystem des App-Containers und Volume-Zugriff der Betreiber:innen | Datei ohne eigene Rotation; Rotation und Sicherung obliegen dem Host bzw. dem Backup-Konzept |
| `papertrail` (optional) | Syslog-UDP an `PAPERTRAIL_URL`/`PAPERTRAIL_PORT`, gleiches Zeilenformat | wie `stderr` | Konfiguration des externen Syslog-Dienstes | Aufbewahrung nach Dienstkonfiguration |

Zeitstempel werden in UTC geschrieben. Log-Dateien liegen nicht im
HTTP-Wurzelverzeichnis; der Webserver liefert sie nicht aus. Die
Zugriffsrechte der optionalen Dateilogs und der manipulationsgeschützte
Abgleich sind Gegenstand des gesonderten Folgeissues V16.4.2 und hier nicht
zugesagt.

## Ergebnisübersicht

### Passwortlose Konten und Sicherheits-Onboarding

Webkonten melden sich per Passkey oder einmaligem E-Mail-Anmeldelink an. Es gibt keine Passwortanmeldung, keinen Passwortwechsel und keinen Passwort-Reset. Das Modell `App\Models\People\User` nutzt `is_official_user` als persistierte boolesche Kontoklassifikation. Die Migration übernimmt für Bestandskonten den Wert `true`, wenn ein nichtleerer Legacy-Hash vorhanden ist, und setzt `must_change_password` für alle Konten auf `false`. Bestehende Hashes bleiben zunächst gespeichert, werden jedoch von keinem Authentifizierungs- oder Verwaltungsablauf verwendet.

Eine Aktivierung des Login-Kontos erfolgt über die bestehende `update`-Berechtigung für die Person; die Schnellanlage verwendet die bestehende `create`-Berechtigung. Ein Super-Admin-Sonderrecht ist dafür nicht erforderlich. Beim erstmaligen Aktivieren wird eine Kontodaten-Mail mit Hinweisen zum E-Mail-Link und zur optionalen Passkey-Einrichtung versendet. Login-Links werden nur für aktivierte offizielle Konten angefordert und unmittelbar vor der Anmeldung erneut gegen den Kontostatus geprüft.

`SecurityOnboardingService` zählt erfolgreiche E-Mail-Link-Logins für offizielle Konten ohne Passkey und ohne bestätigtes TOTP. Die ersten vier passenden Logins lösen das Middleware-Gate aus; danach gilt eine Frist von mindestens 14 Tagen seit der tatsächlichen Anzeige. Eine Sitzungsfreigabe wird pro Benutzer in der Session gespeichert und endet mit ihr. Das Gate ist Teil der Web-, API- und Extranet-Middleware. Die Onboarding-Seite, Faktor-Setup, Abmelden und Aufschieben bleiben erreichbar. Der Anzeigezeitpunkt wird erst beim Rendern der Seite geschrieben, nicht durch einen API- oder Redirect-Versuch.

Die Onboarding-Inertia-Seite erklärt Passkeys und Authenticator-Apps und bindet die bestehende `SecurityTab` direkt ein. Passkey-Registrierung erfordert eine frische WebAuthn-Challenge und User Verification; TOTP wird erst nach erfolgreicher Codeprüfung aktiviert. Ein unvollständiges TOTP-Setup beendet das Gate nicht. Als Authenticator-Apps nennt die UI Microsoft Authenticator und die quelloffene App 2FAS Auth.

### Zwei-Faktor-Authentifizierung

Für die TOTP-Einschreibung ist `roundly-consulting/two-factor-for-laravel` als
Composer-Abhängigkeit installiert. Das Paket stellt RFC-6238-TOTP,
verschlüsselte Secrets, gehashte Recovery-Codes und den Schutz vor der
Wiederverwendung eines Zeitfensters bereit. Die Anwendung ergänzt die
authentifizierte Sitzung, Rate-Limits und CSRF-geschützte Web-Endpunkte.
Die Profiloberfläche führt durch einen Dialog mit lokal erzeugtem QR-Code,
manueller Eingabealternative und expliziter Sicherung der Recovery-Codes.
TOTP wird erst nach Prüfung des ersten App-Codes aktiviert. URI und Recovery-Codes werden ausschließlich während der noch
nicht bestätigten Einschreibung angezeigt. Ein Neustart ersetzt eine
ausstehende Einschreibung und die zugehörigen Recovery-Codes. Die Paketversion und ihre
Lizenz werden im Composer-Lockfile festgeschrieben und vor jedem Release
geprüft.

Nach erfolgreicher Bestätigung eines E-Mail-Anmeldelinks prüft die Anwendung,
ob ein bestätigter TOTP-Faktor nötig ist. In diesem Fall liegt der Pending-
Zustand fünf Minuten in der Session; erst ein gültiger App- oder Recovery-Code
schließt die Anmeldung ab und setzt den Guard. TOTP- und Recovery-Code-Prüfung
verwenden die Paket-API mit Replay-Schutz und Einmalverwendung. Der E-Mail-
Anmeldelink wird mit
`random_bytes` erzeugt; in `passwordless_login_links` liegt ausschließlich
sein SHA-256-Hash. Links verfallen nach zehn Minuten, werden bei einer neuen
Anforderung für dasselbe Konto ungültig und beim Bestätigen unter
`lockForUpdate()` atomar einmalig verbraucht. Anforderungen sind pro Quell-IP
und mit einem HMAC-Schlüssel pro normalisierter E-Mailadresse begrenzt.
Bekannte und unbekannte Adressen erhalten dieselbe Rückmeldung. Die
Kontoabfrage und das Erzeugen des Mailjobs laufen in terminierender
Middleware erst nach dem Senden dieser Antwort, damit ihre Verarbeitungszeit
die Antwortlaufzeit nicht unterscheidet. Der Login-Link-Request lädt zuvor
einen frischen CSRF-Token und übermittelt ihn mit dem POST.

Das Öffnen des tokenhaltigen Links verbraucht ihn nicht. Es legt nur den
Datensatz in der Sitzung ab und leitet auf eine tokenfreie Bestätigungsseite
weiter. Erst deren CSRF-geschützter POST verbraucht den Link. Dadurch können
E-Mail-Linkscanner keine Anmeldung allein durch einen GET auslösen. Die Seite
setzt `Cache-Control: no-store` und `Referrer-Policy: no-referrer`. Konten mit
aktiviertem TOTP wechseln nach Linkbestätigung in die bestehende
TOTP-Challenge; dort sind ausschließlich Authenticator- und Recovery-Codes
zulässig. Es gibt keinen E-Mail-Code als TOTP-Ersatz mehr. Die Challenge-Seite
erhält `Cache-Control: no-store, no-cache, must-revalidate, private` und
`Pragma: no-cache`.
E-Mail-Link-Anforderungen werden pro Quell-IP und normalisierter E-Mailadresse
begrenzt. TOTP-Prüfungen werden zusätzlich pro Benutzerkonto nach fünf
Prüfungen innerhalb einer Minute vorübergehend gesperrt.
TOTP-/Recovery-Eingaben werden in Telescope maskiert; E-Mails mit
Anmeldelinks werden dort nicht aufgezeichnet. Die historische Tabelle
`two_factor_login_challenges` bleibt für bereits ausgeführte Migrationen und
die Bereinigung vorhandener Datensätze erhalten, wird aber nicht mehr für neue
Anmeldungen beschrieben. Der DemoBuilder entfernt importierte Faktor- und
Login-Challenge-Daten, damit anonymisierte Konten ihre Demo-Zugangsdaten
weiterhin verwenden können.

#### Administrative Wiederherstellung verlorener Faktoren

Die administrative Wiederherstellung setzt eine außerhalb von Pfarrplaner geprüfte Identität voraus. Der geschützte POST-Endpunkt `user.two-factor.recover` akzeptiert einen aktuellen sechsstelligen TOTP-Code des handelnden Super-Admins und eine 1 bis 100 Zeichen lange Supportfall-Referenz aus ASCII-Buchstaben, Ziffern, Punkt, Unterstrich oder Bindestrich. `RecoverTwoFactorRequest`, `UserPolicy::recoverTwoFactor` und `RecoverUserTwoFactor` prüfen Super-Admin-Berechtigung, Eingaben und Replay-Schutz. Selbst-Recovery und ein Super-Admin-Zielkonto sind ausgeschlossen.

Fehlversuche werden am handelnden Konto mit Zeitstempel gespeichert. Nach fünf Prüfungen innerhalb einer gleitenden Minute wird der Vorgang vorübergehend gesperrt. Zähler, Actor- und Zielladung sowie Codeprüfung sind mit `lockForUpdate()` und einer Datenbanktransaktion serialisiert. Passwörter werden bei dieser Aktion weder verlangt noch verarbeitet.

`SESSION_DRIVER=database` ist erforderlich; eine gesetzte `SESSION_CONNECTION` muss `database.default` entsprechen. Bei Erfolg werden Faktor und Recovery-Codes des Zielkontos, offene E-Mail-Links, persönliche und GraphQL-Tokens, OAuth-Tokens und -Codes, persönliche OAuth-Clients, Downloadfreigaben und Datenbank-Sitzungen widerrufen und ein Audit-Datensatz angelegt. `RequireTwoFactorRecovery` schützt danach Web-, API- und Extranet-Routen. Erlaubt bleiben Recovery-Seite, TOTP-Setup/-Bestätigung, Logout, kontrollierter Admin-Rückweg und CSRF-Keepalive. Nur die erfolgreiche TOTP-Bestätigung hebt die Sperre auf.

Die Migrationen ergänzen `users.two_factor_recovery_required_at`, Versuchszähler und Zeitstempel sowie `two_factor_recovery_audits`. Das Audit speichert Actor-ID, Ziel-ID, Supportfall-Referenz, IP-Adresse und Zeitpunkt, jedoch keine Codes oder Geheimnisse. Die Migrationen sind vorwärtsgerichtet; ein Rollback erfolgt mit dem vorherigen Release-Image aus der Registry und einer verifizierten Datenbanksicherung.

## Passkey-Anmeldung und Geräteverwaltung

Die WebAuthn-Basis verwendet Laravels `laravel/passkeys` (`v0.3.0`) und den
offiziellen Browser-Client `@laravel/passkeys` (`v0.4.1`). Das PHP-Paket
verwaltet WebAuthn-Credentials und -Ceremonies; der Browser-Client nutzt
`@simplewebauthn/browser`. Das Projekt bindet sein
`App\Models\People\User`-Modell über `PasskeyUser` und
`PasskeyAuthenticatable` an. Ein HMAC aus Tabellennamen und Benutzer-ID bildet
den nicht personenbezogenen WebAuthn-User-Handle.

`config/passkeys.php` bezieht die RP-ID und Browser-Origins aus der
Betriebskonfiguration:

- `PASSKEYS_RELYING_PARTY_ID` ist die Domain ohne Schema oder Port; leer wird
  der Host aus `APP_URL` verwendet.
- `PASSKEYS_ALLOWED_ORIGINS` enthält kommasepariert die exakten Browser-Origins
  einschließlich Schema und gegebenenfalls Port; leer wird `APP_URL` verwendet.
- `PASSKEYS_USER_HANDLE_SECRET` ist optional. Leer wird `APP_KEY` verwendet.
  Ein eigener Wert muss zwischen allen App-Instanzen stabil und in Backups
  enthalten sein.

Lokal ergibt `APP_URL=http://localhost:8180` die RP-ID `localhost` und die
Origin `http://localhost:8180`. Browser behandeln `localhost` als sicheren
Kontext; `http://localhost` ist die vorgesehene lokale HTTP-Ausnahme. Zugriffe
von anderen Geräten über Rechnernamen oder IP-Adressen benötigen HTTPS. Die
Passkey-Tabelle wird
mit der Migration `2026_11_17_000000_create_passkeys_table` angelegt. Sie
verweist fest auf `users` und löscht zugehörige Credentials bei regulärer
Kontolöschung. DemoBuilder entfernt importierte Passkeys bei der
Demo-Anonymisierung.

Die automatischen Paket-Routen bleiben deaktiviert. Der öffentliche Login
verwendet eigene Routen mit discoverable Credentials ohne Kontoauswahl. Die
Paketprüfung erzwingt User Verification; Laravel bindet jede Login-Challenge
zweckgebunden an die Session, begrenzt sie auf 60 Sekunden und verwirft sie
nach jedem Einreichungsversuch. Beide Endpunkte sind auf sechs Anfragen pro
Minute begrenzt. Ein erfolgreicher Passkey-Login rotiert die Session und durchläuft weiterhin ein aktives
TOTP-Recovery-Gate.
Eigene Registrierungs- und Verwaltungsrouten verlangen Authentifizierung. Die
Registrierung bleibt an eine frische WebAuthn-Challenge gebunden und verlangt
discoverable Credentials sowie User Verification. Listendarstellungen enthalten nur Namen,
Gerätekennung und Zeitstempel, keine Credential-Payloads. Umbenennen und
Widerruf prüfen die Eigentümerschaft; der Widerruf löscht das Credential.
Faktorverwaltungsrouten lehnen Stellvertretersitzungen serverseitig ab.
Das Profil bietet mehrere Geräte, Umbenennen und Widerruf an. Die Login-Seite
zeigt die Passkey-Option kontoübergreifend vor einer Kontoauswahl.

Der produktive Routenbestand wurde geprüft und gezielt gehärtet. Dabei wurden folgende Klassen von Problemen beseitigt:

- Debug- und Diagnose-Routen wurden entfernt oder standardmäßig blockiert.
- Nicht verwendete DGM-Anmeldung wurde vollständig entfernt.
- Öffentliche Schreibzugriffe in Kasual-, Streaming- und Dienstpfaden wurden mit Authentifizierung und Policies abgesichert.
- Mehrere Controller erhielten fehlende `Gate::authorize(...)`-Prüfungen.
- Verschachtelte Routen für Blöcke, Liturgie-Items und Anhänge prüfen jetzt die Zugehörigkeit zum Elternobjekt.
- Selbstbedienungsfunktionen für Profil, Einstellungen, API-Tokens und Benutzerwechsel wurden nachgeschärft.
- Zustandsändernde Alt-Routen wurden von `GET` auf `POST` umgestellt.
- Öffentliche Datei- und Bildzugriffe auf `attachments/*` benötigen nun Anmeldung oder eine signierte URL.
- Angemeldete Downloads eines Datenbank-Attachments prüfen zusätzlich die Berechtigung am zugehörigen Datensatz, auch wenn der generische Dateipfad verwendet wird. Gültige signierte URLs bleiben bewusst übertragbare Bearer-Links.
- Die öffentliche Urlaubs-Einbettung eines beliebigen Benutzers ist nicht mehr anonym erreichbar.

## Sitzungsrichtlinie, Neubestätigung und Sitzungsverwaltung

`config/session.php` ergänzt den Inaktivitätsablauf um die absolute maximale
Sitzungslebensdauer (`SESSION_ABSOLUTE_LIFETIME`, Standard acht Stunden), die
Höchstzahl paralleler Sitzungen je Konto (`SESSION_MAX_CONCURRENT_SESSIONS`,
Standard drei) und das Fenster für eine frische Anmeldung
(`SESSION_REAUTHENTICATION_WINDOW`, Standard zehn Minuten). Alle Werte werden
beim Laden der Konfiguration auf einen gültigen positiven Bereich begrenzt.

`SessionPolicyService` wird aus `Controller::callAction()` vor jeder
Controller-Aktion aufgerufen und gilt damit für alle Web-Controller, ohne dass
eine gesonderte Middleware registriert werden müsste. Er markiert den Beginn
einer authentifizierten Sitzung, beendet sie nach Erreichen der absoluten
Lebensdauer mit `Auth::logout()` und Session-Invalidierung und begrenzt bei der
ersten Anfrage nach einer Anmeldung die Zahl der gespeicherten Sitzungen.
`SessionRegistryService` löscht dazu die ältesten Datensätze der `sessions`-
Tabelle oberhalb des konfigurierten Limits; der neue Sitzungsdatensatz wird
erst beim Schreiben der Antwort angelegt.

Sicherheitsrelevante Routen verlangen eine frische Bestätigung: E-Mail-Adresse
nur bei tatsächlicher Änderung, außerdem TOTP-Start/-Bestätigung/-Deaktivierung,
Passkey-Anlegen/-Umbenennen/-Widerruf sowie die Sitzungs-Widerrufendpunkte.
Eine kürzlich begonnene Sitzung oder eine erfolgreiche Bestätigung über
`POST /sicherheit/bestaetigen` genügt. Letztere nutzt das bereits vorhandene
`User::attemptTwoFactorCode()` und damit TOTP- sowie Recovery-Codes mit
Replay-Schutz und einem eigenen Rate-Limit; es gibt keine neue Passwortlogik.
Konten ohne eigenen Faktor bestätigen sich durch eine erneute Anmeldung über
einen der bestehenden Wege. Vertretene Sitzungen (`adminUserSwitchBack`) werden
bei diesen Aktionen mit HTTP 403 abgewiesen. Bei veralteter Bestätigung erhalten
JSON-Anfragen HTTP 423, Browseranfragen eine Umleitung auf die
Bestätigungsseite.

Die Sitzungsverwaltung liegt in `SessionController` mit eigenen Routen unter
`/profil/sitzungen` und Admin-Routen unter `/admin/benutzer/{user}/sitzungen`.
Die Inertia-Seiten `Profile/Sessions`, `Admin/User/Sessions` und das gemeinsame
`SessionsPanel` zeigen nur eine abgeleitete Gerätebezeichnung, Beginn und
letzte Aktivität. `SessionRegistryService` akzeptiert für die Anzeige
ausschließlich selbst erzeugte Bezeichnungen des Musters
`Browser auf Plattform`; gespeicherte oder manipulierte Rohwerte aus
User-Agent, IP-Adresse oder Adressdaten erscheinen weder in der Oberfläche noch
in Logs. Benutzer:innen können nur fremde Sitzungen des eigenen Kontos
beenden, Super-Administratoren fremde Sitzungen nach `manageAccount`-Policy.
Das Beenden einer Sitzung löscht deren Datenbankdatensatz; die betroffene
Sitzung ist bei der nächsten Anfrage nicht mehr authentifiziert. Nach dem
Anlegen oder Entfernen eines Anmeldefaktors widerruft die Anwendung alle
anderen Sitzungen des Kontos.

Die Regressionstests liegen in `SessionLifetimeFeatureTest`,
`SessionConcurrencyFeatureTest`, `SessionManagementFeatureTest`,
`SessionReauthenticationFeatureTest` und `SessionPolicyConfigurationTest`.

## Sicherheitsmodell nach dem Audit

### Routenmatrix nach Schutzklasse

Die Routen wurden nicht nur stichprobenartig, sondern nach Schutzklassen durchgegangen. Für den laufenden Betrieb ist die Einteilung wie folgt relevant:

| Schutzklasse | Typische Routenfamilien | Ergebnis |
| --- | --- | --- |
| authentifiziert | Verwaltung, Bearbeitung, Admin, Profil, Tokens, Berichte, Inputs, Liturgie-Editor, Gottesdienste, Kasualien, API, Extranet, DAV, `oauth/authorize`, `user/integrations` | auf Anmeldung begrenzt; kritische Sonderaktionen zusätzlich mit Objektprüfung nachgeschärft; GraphQL-Lesetokens sind von allgemeinen API-/DAV-Tokens getrennt |
| client- bzw. token-authentifiziert | `oauth/token`, `oauth/revoke`, `oauth/introspect`, `POST /api/graphql/v1` | OAuth-Endpunkte erzwingen Client-Authentifizierungsmethode und lesen Credentials nur aus Header/Body; GraphQL erfordert Bearer mit Lesescope, Tiefen-/Komplexitäts-/Payload-/Ratenlimits und liefert keine Mutationen |
| signiert oder authentifiziert | `image/{path}`, `files/{path}`, signierte Liedblatt-Downloads, signierte öffentliche Anfrage-Links, `/api/graphql/v1/downloads/{token}` | anonym nur mit gültiger Signatur; angemeldete Downloads eines Attachment-Datensatzes zusätzlich nach Elternobjekt-Policy; GraphQL-Downloads prüfen Signatur, Ablauf, Grant-Widerruf, Kontext und aktuelle Rechte erneut und auditeren pseudonym |
| bewusst öffentlich lesend | öffentliche Informationsseiten, Podcasts, Kalender- und Einbettungsansichten, QR-Codes, Kinderkirchen-Ansichten, öffentliche Liturgie | keine allgemeinen Schreibrechte; öffentliche Embed- und Download-Pfade gezielt geprüft |
| bewusst öffentlich schreibend | `dimissoriale/{type}/{id}`, `anfrage/{ministry}/{user}/{services}/{sender?}`, `kontaktformular`, technische Sonderfälle wie `csrf-cookie` | nur verbleibend, wenn fachlich erforderlich; signierte oder fachlich eingegrenzte Verarbeitung |
| paketbedingt registriert, operativ blockiert | `_dusk/*`, `_ignition/*` | nicht als normale Produktoberfläche nutzbar; standardmäßig blockiert oder praktisch stillgelegt |

### Öffentlich bewusst erreichbar

Diese Endpunkte bleiben öffentlich, weil sie Produktfunktion sind:

- ausgewählte öffentliche Inhaltsseiten wie `was-ist-der-pfarrplaner`
- öffentliche Liturgieansicht `mitfeiern/{service:slug}`
- öffentliche Einbettungen für Gottesdienst-, Kinderkirchen- und Streaming-Ausgaben
- Podcast-Feed
- QR-Code-Ausgabe
- signierte öffentliche Workflows wie Ministry-Request, Dimissoriale und signierte Liedblatt-Downloads

### Inventar öffentlicher Links und Freigaben

Das Inventar umfasst alle öffentlich nutzbaren Linktypen einschließlich der
ohne Anmeldung erreichbaren Freigabe-, Token-, Embed- und Feed-Pfade. Für jeden
Typ sind die beabsichtigte Zugangsart, der fachliche Umfang und die
Regressionstests benannt:

| Linktyp / Route | Zugangsart | Umfang und Grenzen | Testnachweis |
| --- | --- | --- | --- |
| Öffentliche Info- und Kontaktseite `was-ist-der-pfarrplaner`, `POST kontaktformular` | offen; Kontakt mit Pflichtfeldern und reCAPTCHA | keine Objektänderung; Kontaktvalidierung und Versand nur nach Captcha-Prüfung | `PublicLinksInventoryFeatureTest` |
| Öffentliche Pool-Übersicht `pool/{pool:slug}` | offen, Slug als Freigabe | nur Gemeinden und Pfarrpersonen des Pools, freigegebene Abwesenheiten und Vertretungen; keine internen Gründe oder fremden Pools | `PoolFeatureTest` |
| Kinderkirche `kinderkirche/{city}` und `/pdf` | offen, Gemeindename | nur nicht ausgeblendete Kinderkirche-Termine der Gemeinde; HTML und PDF nutzen dieselben Daten | `PublicLinksInventoryFeatureTest` |
| Dimissoriale `GET/POST dimissoriale/{type}/{id}` | signiert, GET und POST mit derselben Signatur | Taufe, Beerdigung sowie Trauung je Eheperson mit `spouse=1/2`; nur bei Bedarf; ohne verknüpften Gottesdienst bleibt die Dankeseite funktionsfähig; wiederholte Erteilung ändert den Zeitpunkt nicht | `PublicDimissorialFeatureTest`, `SecurityDimissorialSignatureFeatureTest` |
| Dienstanfrage `GET/POST anfrage/{ministry}/{user}/{services}/{sender?}` | signiert | Formular übernimmt die signierte Dienstliste unverändert; nur Dienste aus der Signaturliste; die Termine werden über `CalendarEventQueryService` geladen und beschränken sich auf öffentlich sichtbare Gottesdienste; wiederholte Zusage erzeugt keinen Doppeleintrag; Absenderbenachrichtigung | `PublicMinistryRequestFeatureTest` |
| Öffentlicher Dienstplan `dienste/{cityName}/{ministry}` | offen, Gemeinde- und Dienstname | nur kommende, nicht ausgeblendete Gottesdienste mit eingetragenen Personen der gewählten Dienste | `PublicLinksInventoryFeatureTest` |
| Öffentliche Opfererfassung `GET/POST opfer/{city}` | signiert; QR-Bild `opfer/{city}/qr` bleibt angemeldet | Lesepfade nutzen die zentrale Kalenderschicht mit öffentlicher Sichtbarkeit; der gezielte Schreibpfad prüft Gemeinde und Zeitraum serverseitig und speichert nur einmal je Gottesdienst; Stückelung, Zähler und elektronische Unterschriften geprüft; QR-Bild nur für berechtigte Verwaltung | `PublicOfferingsFeatureTest`, `CityFeatureTest`, `PublicLinksInventoryFeatureTest` |
| Nächster Stream `services/{city}/streaming/next` | offen | leitet nur auf HTTPS-URLs von `youtube.com`, `www.youtube.com` oder `youtu.be` weiter; sonst 404 | `PublicLinksInventoryFeatureTest` |
| Streaming-Troubleshooter `GET /streaming/{city}` und `POST /streaming/...` | signiert; auch die Aktions-URLs werden serverseitig signiert | Gastseite und Schaltflächen nur über signierte URLs; Gottesdienstlisten werden über die zentrale Kalenderschicht mit dem Kontext der angemeldeten Person bzw. als Gast geladen, sodass ausgeblendete und fremde Termine nicht erscheinen; unsignierte Aktionen und unbekannte Städte werden abgelehnt | `StreamingTroubleshooterSignedFeatureTest`, `CalendarEmbedMigrationFeatureTest`, `PublicPageLoadTest` |
| Öffentliche Liturgie `mitfeiern/{service:slug}` | offen, Slug als Freigabe | nur die öffentliche Liturgieansicht des Gottesdienstes, keine Bearbeitung | `PublicLinksInventoryFeatureTest` |
| Podcast-Feed `podcasts/{cityName}.xml` | offen, Token-freie XML-Ausgabe | nur öffentliche Predigten der Gemeinde über die zentrale Kalenderschicht; Bilder innerhalb des Feeds werden signiert ausgegeben | `PublicLinksInventoryFeatureTest` |
| QR-Seite `qr/{city}` und QR-Code-Ausgabe `qrcode/{value}` | offen | Tages-QR-Codes der Gemeinde über die zentrale Kalenderschicht; QR-Erzeugung ist reine Bildausgabe | `PublicLinksInventoryFeatureTest`, `QrCodeDownloadFeatureTest` |
| Öffentliche Embeds `services/embed/locations/{ids}`, `services/embed/cities/{ids}`, `services/embed/cc/cities/{ids}`, `services/embed/baptismalServices/{ids}`, `report/{report}/embed` | offen, lesend; CORS nur für die passende Link-Origin | nicht ausgeblendete, öffentlich darstellbare Termine über `CalendarEventQueryService`/`CalendarQueryService`; die Auswahl bleibt auf den Einbettungslink begrenzt | `PublicLinksInventoryFeatureTest`, `CorsHeadersFeatureTest`, `CalendarEmbedMigrationFeatureTest` |
| Web-Builder-Embed `services/embed/{report}` | signiert; `cors-origin` wird von der Signatur ausgenommen und separat gegen die Browser-Origin geprüft | signierte Berichtsparameter; unsignierte Aufrufe werden abgelehnt; Terminauswahl über die autorisierte Kalenderschicht | `PublicLinksInventoryFeatureTest`, `CorsHeadersFeatureTest`, `CalendarEmbedMigrationFeatureTest` |
| Urlaubs-Embed `user/embed/vacations/{user}` | angemeldet und objektberechtigt (`editAbsences`) | kein öffentlicher Freigabelink; Gast erhält Login-Weiterleitung; Abwesenheiten werden über den explizit freigegebenen Abwesenheitskontext gelesen | `SecurityPublicAssetAccessFeatureTest`, `CalendarEmbedMigrationFeatureTest` |
| iCalendar-Feeds `ical/private/{name}/{token}`, `ical/gemeinden/{ids}/{token}`, `ical/urlaub/{user}/{token}`, `ical/export/{user}/{token}/{key}` | Token eines Kontos, Legacy-Rotation wird beachtet | Daten nur für das Token-Konto; widerrufene persönliche und Legacy-Tokens sowie persönliche GraphQL-Lesetokens werden abgelehnt; Feed-Tokens (`calendar:feed`) bleiben auf ICS beschränkt; Antworten tragen ETag und `Cache-Control: private, no-cache, must-revalidate` und beantworten `If-None-Match` mit 304 | `PublicLinksInventoryFeatureTest`, `LegacyApiTokenRotationCalendarFeatureTest`, `ICalFeatureTest`, `CalendarClientCompatibilityFeatureTest`, `GraphqlAuthenticationFeatureTest` |
| Datei- und Bildpfade `files/{path}`, `image/{path}` | `files` nur signiert oder angemeldet mit Elternprüfung; `image` pfadgebunden lesend | Attachments sind nicht über bloße Verzeichnismanipulation geschützt; öffentliche Bilder werden nur mit ihrem bekannten Pfad ausgeliefert | `SecurityPublicAssetAccessFeatureTest` |
| Technische öffentliche Schreibpfade `POST csrf-cookie`, `POST csp-report`, `POST error-feedback` | offen, fachlich begrenzt | Bootstrap, CSP-Meldungen und Fehlerfeedback ohne Objektänderung; Ratenbegrenzung wo vorgesehen | `RateLimitEndpointsFeatureTest`, `PublicLinksInventoryFeatureTest` |
| GraphQL-Downloadlink `/api/graphql/v1/downloads/{token}` | opaker, kurzlebiger HMAC-signierter Grant (Standard 5 Minuten); vertrauliche Dateien zusätzlich Bearer mit `documents:read`; reine Bearer-Links nur nach ausdrücklicher Inhalts- und Betreiberfreigabe | Signatur, Ablauf, Widerruf, Kontextbindung und aktuelle Rechte werden bei Einlösung erneut geprüft; eine fehlgeschlagene erneute Prüfung widerruft die konkrete Freigabe dauerhaft; Datei wird verifiziert gestreamt; Audit erst nach Integritätsprüfung; Widerruf von Tokens/Familien/Clients sowie Kontowiederherstellung, Zurücksetzen, Sperren (nur GraphQL/OAuth/Download; DAV-Wildcard- und Legacy-Tokens bleiben erhalten), Löschen, Zusammenführen und Rechteänderungen invalidieren Grants automatisch | `GraphqlDocumentDownloadFeatureTest`, `OAuthFlowFeatureTest`, `OAuthConcurrencyFeatureTest`, `TwoFactorRecoveryFeatureTest`, `SuperAdminAccountControlsFeatureTest`, `UserMergeFeatureTest` |

Die externen GraphQL-, OAuth- und Downloadpfade sind zusätzlich gegen
Tokenvermischung, Ratenlimit-Umgehung über neue Tokens, nicht-atomare
Ratenlimit-Zählung, ungebremste Auditwarnungen bei ungültigen Anfragen,
parallele Code-/Refresh-Einlösung, Introspection-Fehlauskunft,
Query-Credentials, Payload-Umgehung über große Variablen, N+1-Abfragen,
Filter- und Personenleckagen sowie IDOR auf fremde Token- und Grant-IDs
abgesichert. Der Tokenbestand wird nur als Hash gespeichert; Auditlogs
enthalten keine Tokens, Secrets, URLs, Query-Inhalte oder Roh-Personendaten.
Tokenendpunkte lesen Zugangsdaten ausschließlich aus Authorization-Header oder
Request-Body.

Bei der Prüfung wurden die Funktionsfehler in der Dimissoriale-Ansicht ohne
Gottesdienst, die nicht signierte Dienstliste der Dienstanfrage, die fehlende
Signaturprüfung der Troubleshooter-Aktionen, die unvollständige iCalendar-
Export-URL sowie die fehlende Tabellen-ID im Orts-Embed behoben. Die
Kalenderausgaben einschließlich ICS, CalDAV, JSON-API, Embeds, Berichte
(einschließlich `FuneralsRelativesReport`), öffentlicher Seiten,
Streaming-Troubleshooter, Extranet-Gottesdienstlisten, Meldungs-Mail und
Liturgie-Ersetzer nutzen die zentrale Abfrage- und Zugriffsschicht;
Serienausnahmen werden automatisch reprojiziert und materialisiert, wobei
unveränderte Geschwistervorkommen ihre IDs behalten, und `api.events.range`
liefert über den gesamten angefragten Zeitraum – auch durch bedarfsgerechte
Materialisierung außerhalb des rollierenden Horizonts – eine stabile
`occurence_id` (`EventApiFeatureTest`, `RecurrenceExceptionApiFeatureTest`,
`RecurrenceExceptionIntegrationFeatureTest`, `CalendarClientCompatibilityFeatureTest`,
`CalendarEmbedMigrationFeatureTest`). Die statische Regressionsprüfung in
`CalendarEmbedMigrationFeatureTest` umfasst alle konkreten Berichte unter
`app/Reports` sowie die umgestellten Embed-, Announcements-, Streaming-,
Extranet- und Mail-Pfade und erkennt auch direkte Modell- und Tabellenabfragen
über `Service`, `Occurence`, `Absence` und `Participant`. Die gerenderten
Meldungs-Mails werden im `MarkdownMailableRenderingUnitTest` auf echte
Gottesdienstdaten und Sichtbarkeitsgrenzen geprüft. Die
produktionsnahe HTTPS-/Proxy-Prüfung für signierte Links ist Bestandteil von
`PublicDimissorialFeatureTest`; die vorhandenen Trusted-Proxy-Tests bleiben
unverändert aktiv.

### Öffentlich, aber technisch eingeschränkt

- Laravel-Dusk-Routen (`/_dusk` und `/_dusk/*`) sind ausschließlich bei `APP_ENV=dusk` und `DUSK_ENABLED=true` zugänglich. In allen anderen Umgebungen antwortet die globale Middleware `BlockDevHelperRoutes` mit HTTP 404, auch wenn das Flag versehentlich aktiviert ist.
- Ignition-Routen können paketbedingt registriert sein, sind aber ohne aktivierte Runnable-Solutions praktisch stillgelegt.
- Datei- und Bildrouten für `attachments/*` akzeptieren anonym nur noch signierte URLs.

### Authentifiziert erforderlich

Die Verwaltungs-, Bearbeitungs- und API-Oberflächen für Benutzer, Dienste, Kasualien, Liturgie, Urlaub, Teams, Orte, Rollen und Konfiguration sind auf Authentifizierung begrenzt und wurden in den kritischen Sonderaktionen zusätzlich gegen fehlende Objektberechtigung geprüft.

### Rollen- und Gemeinderechte

Die globale Rollenkonfiguration liegt in `src/config/roles.php`. Sie definiert
die Rollen Super-Administrator:in, Administrator:in, Pfarrer:in,
Prädikant:in und weitere fachliche Rollen wie Gemeindesekretär:in,
Kirchenpflege, Gottesdienstbearbeiter:in, Urlaubsbearbeiter:in, KGR,
Opferverwaltung und Streaming-Bearbeiter:in. Die jeweiligen globalen
Berechtigungen wie `gd-bearbeiten` oder `benutzer-bearbeiten` stehen dort; diese
Datei bleibt die einzige Quelle für die Rollenzuordnung. Zusätzlich speichert
die Beziehung zwischen Benutzer:in und Gemeinde eine gemeindebezogene Stufe:
`r` für Lesen, `w` für Bearbeiten und `a` für Verwaltung. Eine globale
Fachberechtigung ersetzt die erforderliche Gemeindezuordnung bei
gemeindebezogenen Schreibaktionen nicht.

Die folgende Matrix verbindet die dokumentierten Zugriffsregeln mit
ausführbaren Policy- und Featuretests. Die Rollenzuordnung bleibt in
`src/config/roles.php`; die Tabelle dupliziert sie nicht. Sie ist eine
repräsentative Auswahl und kein Nachweis für jede Kombination aus Rolle,
Ressource und Authentifizierungsweg.

| Zugriff | Erlaubt | Abgelehnt | Testnachweis |
| --- | --- | --- | --- |
| Gottesdienst bearbeiten | `gd-bearbeiten` und Schreibzugriff auf die zugehörige Gemeinde; zugewiesene Pfarrer:innen haben die in der Policy definierte Ausnahme | Gemeinde-Schreibrecht für eine andere Gemeinde oder nur Leserecht | `ServicePolicyUnitTest`, `ServiceFeatureTest` |
| Benutzerkonto gemeindebezogen verwalten | `benutzer-bearbeiten` und übereinstimmende verwaltete Gemeinde; Verwalter:innen können kein Super-Admin-Konto ändern oder löschen | fremde Heimatgemeinde oder manipulierte Gemeinde- und Berechtigungsfelder ohne Verwaltungsrecht | `UserPolicyUnitTest`, `UserWebFeatureTest::test_local_admin_cannot_assign_foreign_city_permissions_through_user_update` |
| Administrations-Sonderaktionen | Super-Administrator:in für die dafür vorgesehenen Aktionen | Gast oder angemeldete Person ohne Super-Admin-Recht | `SecurityAdminEndpointAuthorizationFeatureTest`, `UserPolicyUnitTest` |
| Kalender | Angemeldete Person für Monatsansicht und Druckeinrichtung; Super-Administrator:innen dürfen durch den globalen Gate-Hook auch drucken | Drucken ist für reguläre angemeldete Personen gesperrt | `AuthorizationPolicyMatrixUnitTest::test_calendar_gate_respects_regular_user_denial_and_super_admin_override` |
| Kalendertage | Angemeldete Person für Lesen, Anlegen und Ändern; Administrator:innen zusätzlich für Löschen und Wiederherstellen | Nicht-Administrator:innen dürfen nicht löschen oder wiederherstellen | `AuthorizationPolicyMatrixUnitTest::test_day_policy_allows_read_and_write_but_limits_deletion` |
| Urlaubsvertretung im Pool | Eigentümer:in darf den eigenen Poolmaster-Eintrag ändern oder löschen | Andere Personen ohne Freigabe; Wiederherstellen und endgültiges Löschen bleiben gesperrt | `AuthorizationPolicyMatrixUnitTest::test_poolmaster_policy_checks_ownership_and_denies_restore` |
| Sitzplatzbereich und -reihe | Schreibzugriff auf die Gemeinde des zugehörigen Orts | Kein Schreibzugriff auf diese Gemeinde | `AuthorizationPolicyMatrixUnitTest::test_seating_policy_follows_location_city_access` |
| Predigt | Bearbeiten, wenn alle verknüpften Gottesdienste bearbeitet werden dürfen | Keine verknüpften Gottesdienste oder mindestens ein Gottesdienst außerhalb der eigenen Schreibgemeinden | `AuthorizationPolicyMatrixUnitTest::test_sermon_policy_denies_unlinked_sermons`, `test_sermon_policy_allows_user_with_service_city_access` |
| Benutzerdefinierter Anzeigenkanal | Kein Zugriff vorgesehen | Lesen, Anlegen, Ändern und Löschen sind verweigert | `AuthorizationPolicyMatrixUnitTest::test_custom_advertisement_channel_is_denied_for_all_actions` |
| Gemeinsame Kataloge für Gottesdienstgruppen, Tags und Liturgietexte | Die Policies erlauben angemeldeten Personen die modellbezogenen Aktionen | Rollen- und Gemeindebegrenzungen werden in diesen Policies nicht unterschieden; authentifizierte Routen bleiben Voraussetzung | `AuthorizationPolicyMatrixUnitTest::test_shared_catalogue_policies_allow_authenticated_users` |

Pfarrer:innen können zusätzlich aufgrund einer Dienstzuweisung bearbeiten;
Prädikant:innen nutzen die dafür vorgesehenen Selbstzuweisungsregeln. Diese
Ausnahmen sind ressourcengebunden und vergeben keine allgemeine
Gemeindeschreibberechtigung.

Die Zuordnung einzelner Rollen zu globalen Berechtigungen bleibt ausschließlich
in `roles.php` gepflegt; Tests und Handbuch duplizieren diese Konfiguration
nicht als zweite ausführbare Rollenquelle. Fachliche Capabilities werden als
Spatie-Permissions abgebildet: `predigerdienste-uebernehmen` steuert die
Übernahme offener Predigeranfragen, `urlaubspools-verwalten` den Zugriff auf
Urlaubspools, `wartungspatches-ausfuehren` die Wartungspatches und
`benutzer-duplikate-verwalten` die Duplikatverwaltung. Die fachlichen Rollen
erhalten diese Permissions in `config/roles.php`; dynamische Regeln wie
Gemeinde-Scope, Zeitfenster und Workflow bleiben davon getrennt in den Policies.

### Kontextbezogene Autorisierung

Die Autorisierung bleibt auf Laravel-Policies, Gates und Spatie-Rollen
aufgebaut. Zusätzlich werden sechs Dimensionen ausdrücklich getrennt:

| Dimension | Bedeutung | Umsetzung / Prüfung |
| --- | --- | --- |
| Capability | fachliche Aktion wie `view`, `update`, `delete`, `calendar.month` | Policies/Gates; keine pauschale Rollenabfrage in Controllern |
| Scope | globale, gemeindebezogene oder eigene Zuständigkeit | `city_user` (`r`/`w`/`a`), `user->visibleCities`/`writableCities`, Admin-City-Grenzen |
| Objekt | konkrete Ressource inklusive Eltern-Kind-Zugehörigkeit | Policy-Objektprüfung, verschachtelte Routen über Elternbeziehung, `CalendarAccessService::canView` |
| Feld | Sichtbarkeit einzelner Felder/Metadaten | `$hidden` für Integrationsgeheimnisse, `CityResource`-Whitelist, `CalendarPresentationService` blendet Metadaten/Beteiligte für Gäste aus |
| Zeit | Gültigkeit zum Anfragezeitpunkt, sofortiger Rechteentzug | Kontext wird pro Anfrage neu aufgebaut; keine gecachten Berechtigungsentscheidungen; `CalendarQueryService` prüft Sichtbarkeit bei jedem Abruf |
| Öffentliche Darstellung | Gastzugriff nur auf ausdrücklich öffentliche Inhalte | `CalendarEntryVisibility::PUBLIC`, öffentliche Embeds, signierte Datei-URLs |

Kanalmatrix (jeweils mit erneut aufgebautem Kontext):

| Kanal | Authentifizierung | Autorisierung | Nachweis |
| --- | --- | --- | --- |
| Web | Session, 2FA/Passkey-Onboarding | Gate/Policies der Route, Gemeinde-Scope, Inertia-Props | `AuthorizationPolicyMatrixUnitTest`, `UserWebFeatureTest`, `ServiceFeatureTest` |
| API | Sanctum oder Legacy-Bearer-Token | dieselben Policies plus Resource-Whitelist; `CalendarAccessService` für Kalenderdaten | `ServiceApiFeatureTest`, `CalendarEntryApiFeatureTest`, `CitySecretExposureFeatureTest` |
| Extranet | Sanctum-Gruppe `extranet` | Benutzer-/Gemeindebindung der Endpunkte; Gottesdienstlisten über `CalendarEventQueryService` mit dem Zugriffskontext der angemeldeten Person | `SecurityOnboardingFeatureTest`, `ContextualAuthorizationMatrixFeatureTest`, `CalendarEmbedMigrationFeatureTest` |
| CalDAV | Persönliches Sanctum- oder gültiges Legacy-Token per Basic-Auth; Feed-Tokens und Kontopasswörter werden abgelehnt | Eigentümerbindung, Token-Widerruf, Objektzugehörigkeit zu Kalender und Filter, XML-/Größen-/Komplexitätsgrenzen, private Cache-Header | `CalDavAuthenticationFeatureTest`, `CalDavHttpFeatureTest`, `CalDavProtocolComplianceFeatureTest`, `NativeCalDavFeatureTest`, `CalendarDefinitionFeatureTest` |
| Realtime | privater Broadcast-Kanal | Benutzer-ID bzw. sichtbare Gemeinde am Kanal | `SecurityBroadcastChannelAuthorizationFeatureTest` |

Die Kalender-Read-Model-Schicht (`CalendarAccessService`,
`CalendarQueryService`, `CalendarPresentationService`) ist die Referenz für
neue kontextbezogene Zugriffe: Filter schränken nur ein und können
Autorisierungsgrenzen niemals erweitern; direkte UID-Abfragen nutzen dieselbe
Prüfung wie Listen. Bestehende Policies und Rollen wurden mit dieser Einordnung
nicht pauschal verändert. Die früheren historischen Policy-Sonderfälle sind in
die Matrix überführt: Technische Rollen- und Berechtigungskennungen liegen
zentral in `RoleService`; Controller prüfen Capabilities über Policies und
Accessors statt über direkte Rollenabfragen; die nicht mehr verwendeten
feldbasierten `User`-Prüfungen (`canEdit*`, `canEditFields`) wurden entfernt.
Die Predigerübernahme (Rolle, Zeitpunkt, offener Zustand, Sichtbarkeit) sowie
die Urlaubsregeln (Workflow-Status, Rollen- und Gemeindeausnahmen) sind in
`ServicePolicy` und `AbsencePolicy` zusammengeführt und durch
`ServicePolicyUnitTest`, `AbsencePolicyUnitTest`, `UserPolicyUnitTest`,
`PredicantServicesFeatureTest` und `PeopleApiFeatureTest` abgedeckt. Zeit- und
objektabhängige Ausnahmen bleiben bewusst Policy-Logik und werden nicht zu
statischen Rollen- oder Berechtigungsflags verflacht.

## Wichtige behobene Schwachstellen

### 1. Öffentliche Mutationen

Mehrere spezielle Aktionen waren zwar fachlich intern gedacht, aber nicht ausreichend mit Authentifizierung oder Policy-Prüfungen abgesichert.

Behoben in:

- Dienst-, Streaming- und Kasual-Controller
- öffentliche Dimissorial- und Ministry-Request-Flows

### 2. Objektverwechslung in verschachtelten Routen

Bei Routen wie `service -> block -> item` oder `rite -> attachment` konnten zuvor fremde Kindobjekte über direkte IDs adressiert werden.

Jetzt wird das Kindobjekt jeweils über die Elternbeziehung aufgelöst oder gegen diese geprüft.

### 3. Selbstbedienung und Rechteausweitung

Nachgeschärft wurden:

- Benutzer-Impersonation
- Kontoverwaltung und Benutzerwechsel
- Stadtberechtigungen bei Benutzeränderungen
- Einstellungen und Token-Erzeugung

### 4. Öffentliche Dateipfade

Die generischen Endpunkte `image/{path}` und `files/{path}` waren für `attachments/*` anonym nutzbar. Dadurch waren erratbare oder bekannte Dateinamen öffentlich abrufbar.

Jetzt gilt:

- intern: Zugriff nach Anmeldung
- öffentlich: Zugriff nur mit signierter URL

### 5. Upload- und Archivvalidierung

Die resumierbaren Anhang-Uploads sind nicht mehr nur strukturell geprüft. Beim Start einer
resumierbaren Sitzung werden Dateiendung und gemeldeter MIME-Typ gegen die
Positivliste in `src/config/attachments.php` geprüft. Gefährliche
Doppelendungen wie `gottesdienst.php.jpg` werden unabhängig von der letzten
Endung abgelehnt. Beim Abschluss der Sitzung prüft
`src/app/Support/UploadFileValidator.php` den vollständigen Inhalt gegen die
Endung: Magic Bytes bei Bild-, PDF- und OLE2-Formaten, Pflichtbestandteile
bei Office- und ODF-Paketen, reinen Text bei `txt` und `csv`. Getarnte aktive
Dateien werden dadurch nicht als harmlose Anhänge gespeichert.

`src/app/Services/AttachmentUploadService.php` setzt die Grenzen pro Sitzung
und pro Benutzer:in durch. Eine Sitzung darf die konfigurierte Maximalgröße
nicht überschreiten; die Summe der aktiven, nicht abgelaufenen Sitzungen
einer Person einschließlich der neuen Datei darf das Nutzerkontingent nicht
überschreiten. Die gemeldete Größe wird zusätzlich durch die
Chunk-Längenprüfung und die Gesamtlängenprüfung beim Abschluss erzwungen.

Vor der Verarbeitung von ZIP-Paketen begrenzt
`src/app/Support/UploadArchiveLimits.php` die entpackte Gesamtgröße, die
Anzahl der Einträge und das Kompressionsverhältnis. Die Prüfung liest nur das
zentrale Verzeichnis und läuft sowohl beim Entpacken von IDML-Paketen in
`src/app/FileFormats/IDML.php` als auch bei der Inhaltsprüfung hochgeladener
Archive. Pfadtraversal-Einträge und gefährliche Dateiendungen innerhalb eines
Archivs werden ebenfalls abgelehnt. Damit sind Zip-Bombs beziehungsweise
Slide-Bombs vor Speicher- und Laufzeiterschöpfung eingegrenzt.

Die konkreten Standardwerte, erlaubten Endungen und Umweltvariablen stehen im
Betriebshandbuch unter „Große Datei-Uploads“. Die Inhaltsprüfung ersetzt
keinen Virenscan; ein infiziertes Dokument mit ansonsten erlaubtem Format
wird von ihr nicht erkannt.

### 6. Tabellenformel-Injection in Exporten

Freitexte aus Gottesdiensten, Kasualien und Diensteplänen landen in mehreren
XLSX-Reporten direkt in Zellen. Werte wie `=HYPERLINK(...)` wurden beim Öffnen
der Tabelle als Formel ausgeführt. Der zentrale Helfer
`App\Support\SpreadsheetFormulaSanitizer` maskiert führende `=`, `+`, `-`, `@`,
Tabulator, Wagenrücklauf, Zeilenumbruch und NUL. Er wird von allen
XLSX-Reporten vor `setCellValue` verwendet; bewusst erzeugte Formeln etwa in der
AZE-Statistik bleiben davon ausgenommen. Der CSV-Export nutzt denselben Helfer,
sodass beide Exportwege nicht auseinanderlaufen.

### 7. URL-Schema-Validierung für Links und Redirects

`App\Support\SafeUrl` erlaubt für Linkziele nur absolute `http`- und
`https`-URLs. `javascript:`, `data:`, `vbscript:`, `file:`, protokollrelative und
relative Angaben sowie Benutzerangaben in der URL werden abgelehnt. Die Klasse
ist zugleich eine Laravel-Validierungsregel: Die URL-Felder des Gottesdienstes
werden beim Speichern geprüft. In den öffentlichen Einbettungen werden gespeicherte
Werte zusätzlich beim Rendern gefiltert, damit auch ältere Datensätze keine
ausführbaren Linkziele erzeugen. Die Vue-Oberfläche nutzt das Gegenstück
`safeUrl.js`, bevor Werte an `href` oder `window.open` gelangen.
`SafeRedirectDestination` bleibt unverändert die zuständige Prüfung für
Same-Origin-Redirects und den YouTube-Weiterleitungsflow. Weitere Ausgaben
außerhalb der Einbettungen, etwa Druck-, Podcast- und YouTube-Snippet-Templates,
sowie der Gemeinde-Parameter `default_offering_url` werden derzeit nicht über
diese Ausgabefilter geführt; die Nachrüstung bleibt als eigene Aufgabe
dokumentiert.

### 8. Serialisierte Sitzplatzvergabe

Anmeldungen prüften die Kapazität bisher außerhalb der anschließenden Anlage der
Buchung. Bei zwei parallelen Anfragen konnten deshalb beide denselben Platz oder
das letzte Kontingent vergeben. Die Buchungen speichern keine
`seating_row_id`/`seat_number`; die konkreten Plätze werden aus den Sitzreihen
und der Reihenfolge der Buchungen erst bei der Darstellung berechnet. Ein
Unique-Index auf einzelne Plätze ist daher nicht ohne Änderung des
Sitzplatzmodells möglich und würde die automatische Platzvergabe nicht absichern.

Stattdessen serialisiert `App\Services\Seating\BookingSeatAllocator` die gesamte
Operation je Gottesdienst: Er öffnet eine Transaktion, holt als ersten Lesevorgang
eine `SELECT ... FOR UPDATE`-Sperre auf der Zeile des Gottesdienstes und führt
erst danach Berechtigung, Validierung und Anlegen beziehungsweise Ändern der
Buchung aus. Alle Buchungswege – der geschützte Anmelde- und Bearbeitungsflow,
der feste Platz und die öffentliche Einbettungsanmeldung – nutzen denselben
Dienst. Eine nachgelagerte Anfrage liest dadurch die bereits gespeicherte Buchung
und lehnt die doppelte Vergabe ab. Bei einer abgelehnten Validierung oder einem
Deadlock bleibt die Transaktion ohne Datenänderung; Laravel versucht Deadlocks
bis zu dreimal erneut.

Die Sperre wirkt auf MariaDB als echte Zeilensperre. SQLite übersetzt
`lockForUpdate()` nicht in eine Sperre; dort trägt die Datenbank die
Schreibserialisierung, und der reguläre Testlauf prüft die fachlichen Abläufe.
Die echte Nebenläufigkeit wird deshalb auf der isolierten MariaDB-Testinstanz
mit zwei unabhängigen PHP-Prozessen geprüft.

## Regressionstests

Für den Audit wurden spezielle Sicherheitsprüfungen als Tests ergänzt:

- `tests/Builder/SecurityRouteAuditTest.php`
- `tests/Feature/SecurityPublicAssetAccessFeatureTest.php`
- `tests/Unit/UploadFileValidatorTest.php`
- `tests/Unit/UploadArchiveLimitsTest.php`
- `tests/Unit/UploadIdmlArchiveLimitTest.php`
- `tests/Feature/AttachmentUploadFeatureTest.php`
- `tests/Unit/SpreadsheetFormulaSanitizerUnitTest.php`
- `tests/Unit/XlsxFormulaInjectionUnitTest.php`
- `tests/Feature/XlsxReportFormulaInjectionFeatureTest.php`
- `tests/Unit/SafeUrlUnitTest.php`
- `tests/Feature/ServiceUrlValidationFeatureTest.php`
- `tests/Feature/BookingWebFeatureTest.php`
- `tests/Feature/BookingConcurrencyFeatureTest.php`

Diese Tests prüfen unter anderem:

- entfernte Debug-Routen
- keine sensiblen Zustandsänderungen mehr per `GET`
- keine unerwarteten öffentlichen Mutationsrouten
- Schutz öffentlicher Datei- und Bildpfade
- Endungs-, MIME- und Inhaltsprüfung einschließlich gefährlicher Doppelendungen
- Maximalgröße, Nutzerkontingent und Archivgrenzen bei Uploads und IDML-Paketen
- Formelzeichen in XLSX-Zellen einschließlich echter Export-, Schreib- und Leseläufe
- erlaubte und abgelehnte URL-Schemas in Helfern und Gottesdienst-Validierung
- normale Anmeldungen mit und ohne festen Platz sowie Ablehnung eines doppelten festen Platzes
- zwei parallele Anmeldungen um denselben letzten Platz auf MariaDB

## Verbleibende bewusst öffentliche Schreibpfade

Nach Abschluss des Audits bleiben nur noch fachlich oder technisch begründete öffentliche Schreibpfade übrig:

- `POST dimissoriale/{type}/{id}`: nur mit gültiger signierter Anforderung sinnvoll nutzbar
- `POST anfrage/{ministry}/{user}/{services}/{sender?}`: Diensteauswahl durch signierte Vorgabeliste begrenzt
- `POST kontaktformular`: öffentlicher Kontaktkanal ohne Objektmutation
- `POST _ignition/execute-solution` und `POST _ignition/update-config`: paketbedingt vorhanden, aber ohne aktivierte Runnable-Solutions praktisch stillgelegt
- `GET|POST csrf-cookie`: technischer Bootstrap-Endpunkt

## Restliche Aufgaben nach diesem Audit

Der kritische Härtungsdurchgang ist abgeschlossen. Weitere Prüfungen bleiben normale Weiterentwicklungsarbeit:

- neue Spezialrouten bei künftigen Features wieder gegen diese Checkliste prüfen
- bei neuen öffentlichen Ausgaben immer zwischen offen, signiert und authentifiziert unterscheiden
- bei neuen verschachtelten Routen die Eltern-Kind-Zugehörigkeit explizit absichern

## Nachgelagerte Härtung: Geheimnisse, OAuth-State und API-Tokens

### Integrationsgeheimnisse bleiben serverseitig

Die Gemeindefelder `google_auth_code`, `google_access_token`,
`google_refresh_token`, `communiapp_token`, `konfiapp_apikey`,
`op_customer_key` und `op_customer_token` sind im `City`-Modell über `$hidden`
von jeder Serialisierung ausgenommen. Das betrifft JSON-Antworten,
Inertia-Props und verschachtelte Modelle in Ressourcen gleichermaßen. Der
API-Endpunkt `/api/city` liefert zusätzlich nur die ausdrücklich in der
`CityResource` freigegebenen Felder; Bankverbindungsdaten sind dort ebenfalls
nicht enthalten. Serverseitige Integrationen lesen die Geheimnisse weiterhin
direkt aus dem Modell und sind von der Ausgabesperre nicht betroffen.

Für die Frontend-Auswahl, ob eine Integration konfiguriert ist, stehen die
unbedenklichen booleschen Felder `hasGoogleToken`, `hasKonfiAppKey` und
`hasCommuniAppToken` zur Verfügung. Die tatsächlichen Werte werden nicht
übermittelt. Die Regressionstests prüfen API-Antworten, Inertia-Props und die
Ressource selbst auf das Fehlen der Geheimniswerte.

### OAuth-Callback mit State und PKCE

Der Google-Flow erzeugt bei jedem Start einen kryptografisch zufälligen State
(64 hexadezimale Zeichen) und einen PKCE-Verifier. Beide werden zusammen mit
Gemeinde-ID, Zieladresse, Benutzerkennung und Ablaufzeit in der Benutzersitzung
gespeichert. Die Weiterleitung an Google enthält zusätzlich einen
`code_challenge` nach `S256`. Der Callback vergleicht den übergebenen State in
konstanter Zeit mit dem Sitzungswert, prüft Ablaufzeit und Benutzerkennung,
übernimmt Gemeinde und Ziel ausschließlich aus der Sitzung und tauscht den Code
mit dem gespeicherten Verifier ein. Der State wird nach erfolgreichem Austausch
verbraucht; manipulierte, abgelaufene und fremde States werden abgelehnt.

### Kein Legacy-Token im Query-String

Der Kompatibilitäts-Guard `legacy-api-token` liest das Token ausschließlich aus
dem `Authorization: Bearer …`-Header. Der frühere Query-Parameter `api_token`
wird nicht mehr ausgewertet, weil er in Server-, Proxy- und Browserlogs
landet. Persönliche Sanctum-Tokens im Header und die Sitzungsauthentifizierung
bleiben unverändert nutzbar. Die OpenAPI-Angabe beschreibt den Legacy-Token
ebenfalls als Bearer-Schema.
