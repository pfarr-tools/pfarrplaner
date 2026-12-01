# Isolierte Playwright-E2E-Testumgebung

`scripts/e2e-test.sh` startet dieses Compose-Projekt mit einem eigenen Namen,
einem eigenen Netz `e2e` und einem eigenen MariaDB-Volume. Es gibt keine
Host-Ports und keine Verbindung zur Entwicklungs- oder Produktionsdatenbank.
Nach dem Lauf entfernt das Trap-Skript ausschließlich dieses Projekt, seine
Volumes und sein temporäres Verzeichnis.

## Dienste

| Dienst | Zweck |
| --- | --- |
| `mariadb` | Frische Datenbank `pfarrplaner_e2e_test` mit eigenem Benutzer. |
| `assets` | Dockerfile-Target `node` mit `./src`-Bind-Mount; führt `npm run build` aus, damit die isolierte Instanz immer frische Vite-Artefakte unter `src/public/build` ausliefert. Der Dienst läuft vor `app` einmalig durch. |
| `app` | Dockerfile-Target `development` mit `laravel/dusk`, `APP_ENV=dusk` und `DUSK_ENABLED=true`; `php artisan serve` mit mehreren PHP-CLI-Workern. |
| `soketi` | WebSocket-Broadcasting ohne Host-Port; identische Pusher-Zugangsdaten wie in `app` und `playwright`. |
| `web` | Caddy-Reverse-Proxy: Port 8000 → `app:8000`, Port 6001 → `soketi:6001`. Er sorgt dafür, dass der vom Layout ausgegebene WebSocket-Host `request()->getHost()` denselben Host wie `PLAYWRIGHT_BASE_URL` verwendet. |
| `playwright` | Dockerfile-Target `node`, führt `npm run test:e2e -- "$@"` aus und schreibt den HTML-Bericht nach `src/build/playwright-report/`. |

## Fixtures

`seed.php` läuft im App-Container ausschließlich gegen die frische Testdatenbank
und legt einen synthetischen Benutzer mit `gd-bearbeiten` und Schreibrecht auf
der Testgemeinde, einen Gottesdienst mit Slug, zwei Sitzplatzreihen sowie eine
pro Lauf neu signierte Opfer-URL an. Die Werte werden als JSON an das Skript
zurückgegeben und dort in `PLAYWRIGHT_E2E_*` übersetzt. Es werden keine
personenbezogenen Daten und keine Produktionswerte verwendet.

## Bekannte Einschränkungen

- Der Node-Build-Target enthält bewusst keinen Browser. `playwright-entrypoint.sh`
  installiert Debian-Chromium beim ersten Lauf nach, weil
  `PLAYWRIGHT_SKIP_BROWSER_DOWNLOAD=1` gesetzt ist. Dafür ist während des Baus
  beziehungsweise des ersten Laufs Netzwerkzugriff auf die Debian-Paketquellen
  nötig. Der Container läuft dafür als Root; die erzeugten Berichtsdateien können
  daher hostseitig root gehören.
- Der Echtzeittest setzt voraus, dass der Datenbank-Commit den Broadcast über
  `ServiceRealtimeObserver` auslöst und der Fixture-Benutzer den privaten Kanal
  `services.city.{cityId}` abonnieren darf. Beides ist in der Anwendung
  vorgesehen, muss aber im echten Lauf verifiziert werden.
- Ein Dokumenten-Download-Test bleibt offen, weil dafür ein Anhang-Fixture und
  ein signierter Download-Code nötig wären.
