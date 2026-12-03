# Sicherheitsprotokollierung: Design und Umsetzung

Stand: 2. Dezember 2026

## Ausgangslage und Ziel

Die ASVS-Bewertung in `docs/security/asvs-evaluations/V16-V17-logging-webrtc.md`
hielt vier bestätigte Lücken fest: fehlende Anmeldeprotokolle (V16.3.1,
[#252](https://github.com/pfarr-tools/pfarrplaner/issues/252)), erlaubte
Inline-Zeilenumbrüche im Log-Formatter (V16.4.1,
[#273](https://github.com/pfarr-tools/pfarrplaner/issues/273)), ein fehlendes
Log-Inventar (V16.1.1,
[#274](https://github.com/pfarr-tools/pfarrplaner/issues/274)) und einen
fehlenden Sicherheitsereignis-Katalog samt Bypass-Logging (V16.3.3,
[#289](https://github.com/pfarr-tools/pfarrplaner/issues/289)).

Ziel ist ein zentraler, datensparsammer Schreibweg für Sicherheitsereignisse,
eine verbindliche Normalisierung aller geloggten Werte und eine dokumentierte
Inventur. Die mit [#225](https://github.com/pfarr-tools/pfarrplaner/issues/225)
verknüpfte Inventur-CSV wird von einem gesonderten Schritt nachgezogen; dieses
Dokument ändert sie nicht.

## Entscheidungen

### Zentrale Normalisierung statt einzelner Aufrufstellen

Laravel 13 erzeugt den Standard-Formatter mit
`LineFormatter(null, $dateFormat, true, true, true)`. Bei
`allowInlineLineBreaks=true` wandelt Monolog 3.13 escapte `\n`- und `\r`-Folgen
in JSON-Kontexten wieder in echte Zeilenumbrüche zurück. Unvertrauenswürdige
Werte wie `user_agent`, `referer` oder `x-forwarded-for` können damit zusätzliche
Protokollzeilen erzeugen.

Statt jede Logaufrufstelle einzeln zu ändern, wird die Normalisierung im
Formatter verankert. `LoggingSafeLineFormatter` deaktiviert Inline-Zeilenumbrüche
und Stacktraces und ruft für Nachricht, Kontext und Extra
`LoggingValueNormalizer::normalize()` auf. Der Normalizer überführt CR, LF, CRLF,
NEL (U+0085), die Unicode-Zeilentrenner U+2028/U+2029 sowie weitere C0-Steuerzeichen
in sichtbare Escape-Sequenzen und begrenzt Textwerte auf 512 Zeichen. Die
Konfiguration in `config/logging.php` weist allen genutzten Kanälen mit Ausnahme
des nicht konfigurierten `errorlog`-Kanals diesen Formatter zu. Ein explizit
gesetztes `LOG_STDERR_FORMATTER` bleibt respektiert; ein leerer Wert fällt auf
den sicheren Formatter zurück.

Diese Lösung wirkt auch für bestehende Aufrufstellen in `Handler.php`,
`CspReportController` und `CorrelatePasskeyRegistration`, ohne deren Redaktionslogik
zu verändern.

### Ereigniskatalog und pseudonyme Verweise

`SecurityEventLogger` schreibt ausschließlich:

- feste Ereigniscodes (`auth.login.success`, `auth.login.failure`,
  `auth.logout`, `auth.admin.recovery`, `control.rate_limit`,
  `control.validation`, `control.authorization`, `control.business_logic`),
- feste Ergebnisse (`success`, `failure`, `blocked`) und feste Gründe,
- das Anmeldeverfahren (`passkey`, `email_link`, `totp`, `admin_link`, `demo`,
  `session`, `unknown`), den Routennamen und den HTTP-Status,
- HMAC-verkürzte Verweise auf Akteur, Ziel und Quelle statt Benutzerkennung,
  E-Mail-Adresse oder IP-Adresse.

Der HMAC-Schlüssel ist `APP_KEY`; er wird nicht protokolliert. Die Verweise sind
je Zweck getrennt (`actor`, `target`, `source`), über Ereignisse hinweg stabil
und ohne Schlüssel nicht auf eine Person zurückführbar. Zugangsdaten, Tokens,
TOTP-Codes, Supportfall-Referenzen, vollständige URLs und übernommene
Ausnahmetexte werden nicht geschrieben. `Failed::$credentials` wird im Listener
bewusst nicht gelesen.

### Ereignisquellen ohne Controller-Änderungen

Erfolgreiche Anmeldungen laufen in allen Verfahren über
`Auth::guard()->login()` und lösen damit `Illuminate\Auth\Events\Login` aus. Die
Listener `LogSuccessfulLogin`, `LogFailedLogin` und `LogLogout` werden über die
bestehende Event-Discovery in `app/Listeners` registriert; der Anmeldeweg wird
aus dem Routennamen abgeleitet (`LoggingSecurityEventMap::mechanismForRoute()`).
Damit bleiben Passkey, E-Mail-Link, TOTP und Demo-Modus unterscheidbar, ohne
Authentifizierungscontroller zu verändern.

Controller liefern Ablehnungen primär als HTTP-Status zurück. Der Listener
`LogSecurityRelevantResponse` nutzt `RequestHandled` und ordnet Status 429
allgemein sowie 403/422/413 auf ausgewählten Routen dem Katalog zu. Eine
erfolgreiche administrative Faktorwiederherstellung wird anhand des
Weiterleitungsstatus und des gesetzten Erfolgs-Flashes auf
`user.two-factor.recover` erkannt. HTTP 419 bleibt im gesonderten `csrf419`-Kanal
des `Handler`; dort wird es nicht doppelt geschrieben.

### Abgrenzung

- Die persistente Audit-Tabelle `two_factor_recovery_audits` bleibt die fachliche
  Beweiskette für administrative Wiederherstellungen; das Log ergänzt sie um
  pseudonyme Korrelation, nicht um personenbezogene Daten.
- Der optionale Papertrail-Kanal, Sentry-Logs und der Datei-Kanal `csrf419`
  werden vom selben Formatter normalisiert.
- Der nicht verwendete `errorlog`-Kanal erhält über die Laravel-Konfiguration
  keinen eigenen Formatter und ist deshalb nicht Teil der Zusage.
- V16.4.2 (Manipulationsschutz der Dateilogs) ist ein eigenes Folgeissue und
  wird hier nicht gelöst.

## Tests

- `LoggingValueNormalizerUnitTest`: Escape-Sequenzen, Unicode-Trenner,
  Längengrenze, verschachtelte Werte und Ausnahmen.
- `LoggingSafeLineFormatterUnitTest`: eine einzige physikalische Zeile trotz
  Zeilenumbrüchen in Nachricht, `user_agent` und `referer`.
- `LoggingConfigurationUnitTest`: sicherer Formatter auf allen relevanten
  Kanälen, einschließlich eines leeren `LOG_STDERR_FORMATTER`-Overrides.
- `SecurityLoggingFeatureTest`: successful E-Mail-Link-Anmeldung ohne
  personenbezogene Daten, `Failed`-Ereignis ohne Zugangsdaten, Rate-Limit und
  Link-Ablehnung, administrative Wiederherstellung ohne TOTP-Code.

Die Tests laufen wie die übrige PHP-Suite ausschließlich in der isolierten
Docker-Testumgebung mit SQLite `:memory:`.
