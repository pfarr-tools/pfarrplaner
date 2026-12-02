[//]: # (TOC: 7. Sicherheitsaudit)

# Sicherheitsaudit

Dieses Kapitel beschreibt den Stand eines vollständigen Sicherheitsdurchgangs auf Web-, API- und Download-Oberflächen von Pfarrplaner.

Die versionierte [OWASP-ASVS-5.0.0-Level-2-Prüfliste](asvs-5.0.0-l2-audit.md) dokumentiert den Anforderungskatalog und den offenen Reviewstand. Die Inventur ist keine Konformitätsaussage; konkrete Evidenz und Gaps werden dort gepflegt.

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
| `script-src` | `'self'`, `nonce-<pro Antwort>`, `cdnjs.cloudflare.com`, `cdn.datatables.net`, `cdn.jsdelivr.net`, `code.jquery.com`, `maxcdn.bootstrapcdn.com`, `use.fontawesome.com`, `www.google.com`, `www.gstatic.com`, `matomo.pfarrplaner.de` | jQuery, Moment und Tempusdominus in den Legacy-Layouts, Bootstrap auf der öffentlichen Liturgieseite, reCAPTCHA auf `was-ist-der-pfarrplaner`, Matomo nur bei gesetztem `MATOMO_SITE`, DataTables im Entwicklungs-Log-Viewer. Die Nonce gilt nur für die von der Middleware freigegebenen Inline-Skripte. |
| `style-src` | `'self'`, `nonce-<pro Antwort>`, `'unsafe-hashes'` mit festen Hashes und dieselben CDN-Hosts wie `script-src` ohne Such- und Tracking-Hosts | Stylesheet-Links in den Legacy-Layouts, öffentlichen Ansichten und eingebetteten Berichten sowie `@import`-Regeln in SCSS. `'unsafe-hashes'` ist auf wenige feste, aus dem Vue-Bundle stammende Inline-Style-Ausdrücke begrenzt und erlaubt keine beliebige Inline-Ausführung; der ZAP-Hinweis `CSP: style-src unsafe-hashes` ist erwartet und dokumentiert. |
| `style-src-attr` | `'unsafe-inline'` | Bewusst begrenzte Ausnahme für datengetriebene Inline-Style-Attribute in Vue-Komponenten; kein `unsafe-inline` für `script-src` oder `style-src`. |
| `img-src` | `'self'`, `data:`, `blob:`, `backend.online-geplant.de`, `cdn.pixabay.com`, `wochenspruch.pfarr.tools`, `www.kirchenjahr-evangelisch.de`, `www.pfarrplaner.de` | Veranstaltungsbilder in Einbettungen, Pixabay-Vorschau im Datei-Uploader, Wochenspruch in Newsletter-Vorschauen, Liturgiebilder und der Lade-Spinner der Streaming-Einbettung. |
| `font-src` | `'self'`, `data:`, `cdnjs.cloudflare.com`, `code.ionicframework.com`, `maxcdn.bootstrapcdn.com`, `use.fontawesome.com` | Icon-Fonts der extern geladenen Stylesheets. |
| `connect-src` | `'self'`, Soketi-Origin aus `PUSHER_SCHEME`/`SOKETI_PORT` und aktuellem Host, `matomo.pfarrplaner.de`, `www.google.com` | Inertia- und API-Anfragen, private Broadcast-Kanäle, Matomo-Tracking und reCAPTCHA-Anfragen. Die Origin wird aus der Anfrage berechnet, weil Caddy sie nicht kennt. |
| `frame-src` | `'self'`, `www.google.com`, `www.gstatic.com`, `www.youtube.com`, `www.youtube-nocookie.com` | reCAPTCHA-Rahmen und die YouTube-Einbettung der Streaming-Ausgabe. |
| `media-src` | `'self'`, `data:`, `blob:`, `demo.pfarrplaner.de` | `demo.pfarrplaner.de` ist die im DemoBuilder tatsächlich gesetzte Aufzeichnungs-Origin; auf Einbettungsrouten entfällt die Direktive (siehe unten). |
| `worker-src` | `'self'`, `blob:` | Aus Blobs erzeugte Worker. |

Nicht mehr aufgenommen wurden `www.recaptcha.net` und die YouTube-Thumbnail-Hosts
`i.ytimg.com`/`img.youtube.com`, weil sie in keinem ausgelieferten Template oder
Vue-Pfad vorkommen. Sie werden bei entsprechenden Meldungen gezielt ergänzt.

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
`app.blade.php`, die Sitzungs- und Matomo-Bootstrap-Skripte in
`layouts/app.blade.php` sowie ältere Formular- und Einbettungsvorlagen.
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
Anwendung kennt die konfigurierte Soketi-Origin, den `MATOMO_SITE`-Schalter und
die Nonce der Antwort, und nur dort liegen der Report-Endpunkt und der
Modus-Umschalter (`CSP_ENFORCE`). Die Middleware ist pro Anfrage zustandslos und
damit auch unter Octane sicher. Der Caddy setzt keinen eigenen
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

`SESSION_DRIVER=database` ist erforderlich; eine gesetzte `SESSION_CONNECTION` muss `database.default` entsprechen. Bei Erfolg werden Faktor und Recovery-Codes des Zielkontos, offene E-Mail-Links, API-Tokens und Datenbank-Sitzungen widerrufen und ein Audit-Datensatz angelegt. `RequireTwoFactorRecovery` schützt danach Web-, API- und Extranet-Routen. Erlaubt bleiben Recovery-Seite, TOTP-Setup/-Bestätigung, Logout, kontrollierter Admin-Rückweg und CSRF-Keepalive. Nur die erfolgreiche TOTP-Bestätigung hebt die Sperre auf.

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

## Sicherheitsmodell nach dem Audit

### Routenmatrix nach Schutzklasse

Die Routen wurden nicht nur stichprobenartig, sondern nach Schutzklassen durchgegangen. Für den laufenden Betrieb ist die Einteilung wie folgt relevant:

| Schutzklasse | Typische Routenfamilien | Ergebnis |
| --- | --- | --- |
| authentifiziert | Verwaltung, Bearbeitung, Admin, Profil, Tokens, Berichte, Inputs, Liturgie-Editor, Gottesdienste, Kasualien, API, Extranet, DAV | auf Anmeldung begrenzt; kritische Sonderaktionen zusätzlich mit Objektprüfung nachgeschärft |
| signiert oder authentifiziert | `image/{path}`, `files/{path}`, signierte Liedblatt-Downloads, signierte öffentliche Anfrage-Links | anonym nur mit gültiger Signatur; angemeldete Downloads eines Attachment-Datensatzes zusätzlich nach Elternobjekt-Policy; signierte URLs sind übertragbare Bearer-Links |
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
nicht als zweite ausführbare Rollenquelle.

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

## Regressionstests

Für den Audit wurden spezielle Sicherheitsprüfungen als Tests ergänzt:

- `tests/Builder/SecurityRouteAuditTest.php`
- `tests/Feature/SecurityPublicAssetAccessFeatureTest.php`

Diese Tests prüfen unter anderem:

- entfernte Debug-Routen
- keine sensiblen Zustandsänderungen mehr per `GET`
- keine unerwarteten öffentlichen Mutationsrouten
- Schutz öffentlicher Datei- und Bildpfade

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
