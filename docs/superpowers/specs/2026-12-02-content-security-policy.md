# Design: Content Security Policy für die Pfarrplaner-Oberfläche

## Ziel und Geltungsbereich

Issue #223 fordert eine vollständige CSP auf Grundlage eines Quelleninventars.
Sie darf Anmeldung, Inertia/Vue, Dokumente, Streaming und WebSockets nicht
brechen. Es werden keine pauschalen Wildcards und keine neuen
`unsafe-inline`/`unsafe-eval`-Ausnahmen eingeführt. Der finale Modus ist
**erzwungen** (`CSP_ENFORCE` standardmäßig `true`).

## Inventur

Die Quellen wurden in `src/resources/views`, `src/resources/js`, `src/config`
und den Caddyfiles erhoben. Maßgeblich sind tatsächlich geladene
Subressourcen, nicht URLs aus Kommentaren oder Lizenzheadern.

| Bereich | Gefundene Quellen | Direktive |
| --- | --- | --- |
| Vite-Bundles, Blade-Layouts, lokale Bilder | `/build/*`, `/js/*`, `/img/*` | `'self'` in allen Ressourcendirektiven |
| Vite-Entwicklungsserver (nur mit `public/hot`) | `http://localhost:5273` für Skripte, Styles, Fonts und Bilder, `ws://localhost:5273` für HMR | Nonce auf den `@vite`-Tags, `<meta property="csp-nonce">` für vom Client injizierte Styles, HTTP-Origin in `style-src`/`img-src`/`font-src`, WebSocket-Origin in `connect-src`; ohne Hot-File entfallen alle Einträge |
| Legacy-Layouts und öffentliche Ansichten | `code.jquery.com`, `cdnjs.cloudflare.com`, `cdn.jsdelivr.net`, `maxcdn.bootstrapcdn.com`, `use.fontawesome.com`, `code.ionicframework.com` | `script-src`, `style-src`, `font-src` |
| Entwicklungs-Log-Viewer | `cdn.datatables.net`, `code.jquery.com`, `maxcdn.bootstrapcdn.com`, `use.fontawesome.com` | `script-src`, `style-src` (nur Entwicklung, global gleiche Policy) |
| Kontaktformular | `www.google.com/recaptcha/api.js`, Skripte und Rahmen von `www.gstatic.com` | `script-src`, `connect-src`, `frame-src` |
| Soketi/Echo | `ws(s)://<Host>:<PUSHER-Clientport>`, `/broadcasting/auth` | `connect-src` mit dynamischer Origin, `'self'` |
| Externe Bilder | `backend.online-geplant.de`, `cdn.pixabay.com`, `wochenspruch.pfarr.tools`, `www.kirchenjahr-evangelisch.de`, `www.pfarrplaner.de`, `data:`, `blob:` | `img-src` |
| Streaming | `www.youtube.com/embed`, alternativ `www.youtube-nocookie.com`, benutzerdefinierte `recording_url` | `frame-src`, `media-src`-Ausnahme auf Einbettungsrouten |
| Inline-Code | `@routes()`, `window.Laravel`, Legacy-Skripte und `<style>`-Blöcke, Vue-Style-Attribute | Nonce in `script-src`/`style-src`; `style-src-attr 'unsafe-inline'` und `style-src 'unsafe-hashes'` mit festen Hashes als zwei eng begrenzte Ausnahmen |

Verworfen wurden `www.recaptcha.net`, `i.ytimg.com` und `img.youtube.com`,
weil keine ausgelieferte Stelle sie lädt. `media-src` enthält nur die im
DemoBuilder tatsächlich gesetzte Origin `demo.pfarrplaner.de`; alle weiteren
Aufzeichnungs-URLs sind benutzerdefiniert und haben keine feste Origin.

## Entscheidung

Die Policy liegt in `src/config/csp.php` und wird von der globalen Middleware
`ContentSecurityPolicyReportOnly` auf HTML-Antworten gesetzt. Gründe:

- Die Soketi-Browser-Origin hängt vom Request-Host und von
  `PUSHER_SCHEME`/`SOKETI_PORT` ab; Caddy kennt diese Werte nicht.
- Der Modus und die Nonce sind Laravel-Zustand; die Nonce muss vor dem Rendern
  an alle Views gegeben werden.
- Der datenschutzkonforme Report-Endpunkt liegt in der Anwendung.
- Die Middleware speichert keine anfrageübergreifenden Daten und ist unter
  Octane sicher.

Der Caddy setzt keinen `Content-Security-Policy`-Header mehr: ein solcher
Header würde die vollständige Anwendungspolicy überschreiben. Er behält
`X-Content-Type-Options` und `X-Frame-Options`, entfernt Letzteres aber über
einen Pfad-Matcher auf den bewusst einbettbaren Endpunkten. Die
ZAP-Test-Caddyfile spiegelt diese Konfiguration.

## Inline-Ausführung

Die Middleware erzeugt pro Antwort eine Base64-Nonce, gibt sie per
`View::share('cspNonce', …)` an alle Views und ergänzt `script-src` und
`style-src` um `'nonce-<Wert>'`. Alle ausgelieferten Inline-`<script>`- und
`<style>`-Elemente tragen `nonce="{{ $cspNonce ?? '' }}"`. `@routes()`
wurde durch den direkten `BladeRouteGenerator`-Aufruf mit Nonce-Argument
ersetzt, damit die Ziggy-Routen nicht unerlaubt inline bleiben. Die Middleware
ruft zusätzlich `Vite::useCspNonce()` auf, damit auch die von `@vite` erzeugten
Tags die Nonce tragen; ein `<meta property="csp-nonce" ...>` in den vier
Vite-Layouts gibt sie an den Vite-Client weiter. Das ist die einzige
Entwicklungsausnahme: sie erlaubt die gesonderte Dev-Server-Origin über die
Nonce beziehungsweise über aus dem Hot-File berechnete Origin-Einträge, ohne
`unsafe-inline` oder Wildcards einzuführen.

Inline-Event-Handler wurden entfernt: Logout-Links wurden zu Formular-Buttons,
Bestätigungs- und Kopieraktionen nutzen `data-*`-Attribute mit delegierten
Listenern in `layouts/app.blade.php` und `attachments.js`, und die
Kontakt-Einbettung registriert ihren Listener direkt. Damit bleibt
`script-src-attr` ohne `unsafe-inline`.

## Enge Ausnahmen

- `style-src-attr 'unsafe-inline'` ist weiterhin nötig, weil Vue-Komponenten
  Style-Attribute datengetrieben setzen. Die Ausnahme gilt nur für Attribute,
  nicht für `style-src` oder `script-src`.
- `frame-ancestors` entfällt auf `/services/embed/*`, `/user/embed/*`,
  `/mitfeiern/*` und `/report/*/embed`. Diese Endpunkte sind öffentliche
  Widgets und werden in fremden Seiten eingebettet. Statt einer Wildcard wird
  die Direktive nur auf diesen Pfaden weggelassen; Caddy entfernt dort auch
  `X-Frame-Options`.
- `media-src` entfällt auf `/services/embed/*` und `/report/*/embed`, weil
  `recording_url` ein benutzerdefinierter Audio-Link ohne feste Origin ist.
  Ein `https:`- Platzhalter wäre eine pauschale Wildcard.

## Tests

- `src/tests/Feature/ContentSecurityPolicyHeaderFeatureTest.php` prüft die
  vollständige Direktivenmenge, keine Wildcards, Nonce in Header und HTML,
  Nonce auf den Vite-Tags und am Meta-Element, die aus dem Hot-File
  berechneten Entwicklungs-Origins, Soketi-Origin, den Moduswechsel,
  Nicht-HTML-Antworten und die Einbettungsausnahmen.
- `src/tests/Feature/ContentSecurityPolicyReportOnlyFeatureTest.php` bleibt für
  die datensparsame Berichtverarbeitung zuständig und erzwingt den
  Report-Only-Modus lokal per Konfiguration.
- `src/tests/e2e/csp.spec.js` prüft im Browser den Header auf der Anmeldeseite,
  Anmeldung und angemeldete Kernansicht mit geladenen Vue-Bundles sowie im
  Erzwingungsmodus das Fehlen von CSP-Verstößen.

Die E2E-Suite und der ZAP-Scan laufen zentral.

## Ausrollung und Rollback

1. `CSP_ENFORCE=true` ist der Default; die Middleware sendet
   `Content-Security-Policy`.
2. E2E-Suite im Erzwingungsmodus und ZAP-Baseline ausführen; CSP-Meldungen
   gegen die dokumentierten Ausnahmen bewerten.
3. Rollback: `CSP_ENFORCE=false` in der `.env` setzen und App-, Horizon- und
   Scheduler-Dienste neu erstellen. Die Middleware sendet dann
   `Content-Security-Policy-Report-Only`; keine Datenbankänderung und kein
   Image-Rollback nötig.

Die Betriebsdokumentation dafür steht in
`docs/admin/installation-und-migration.md`.

## Risiken und offene Punkte

- `style-src-attr 'unsafe-inline'` bleibt bewusst bestehen; eine Entfernung
  würde die datengetriebenen Vue-Styles brechen und ist nicht Teil dieses
  Rollouts.
- Externe `recording_url`-Werte sind nur auf Einbettungsrouten ungeprüft; eine
  spätere Härtung könnte eine Origin-Allowliste oder einen Same-Origin-Proxy
  einführen.
- Ein fremd eingebetteter Widget-Endpunkt hat bewusst keine
  `frame-ancestors`-Direktive; dies ist fachlich erforderlich und gilt nur für
  die genannten Pfade.

## Geänderte Dateien

`src/config/csp.php`, `src/app/Http/Middleware/ContentSecurityPolicyReportOnly.php`,
`docker/caddy/Caddyfile.production`, `docker/caddy/Caddyfile`,
`docker/security/zap/test/Caddyfile`, die Blade-Vorlagen mit Inline-Code
(unter anderem `resources/views/app.blade.php`, `layouts/app.blade.php`,
`whatis.blade.php`, Einbettungs- und Berichtsvorlagen),
`src/resources/scripts/pfarrplaner/attachments.js`,
`src/tests/Feature/ContentSecurityPolicyHeaderFeatureTest.php`,
`src/tests/Feature/ContentSecurityPolicyReportOnlyFeatureTest.php`,
`src/tests/e2e/csp.spec.js`,
`docs/manual/technikhandbuch/sicherheitsaudit.md`,
`docs/admin/installation-und-migration.md`, diese Datei.
