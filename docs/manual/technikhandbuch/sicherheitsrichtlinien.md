[//]: # (TOC: 7.2. Sicherheitsrichtlinien)

# Sicherheitsrichtlinien

Dieses Kapitel ergänzt das [Sicherheitsaudit](sicherheitsaudit.md) um verbindliche
Regeln für Entwicklung, Betrieb und Review. Es beschreibt den Stand vom
2. Dezember 2026 im Arbeitsbranch `tasks/code-quality` und nennt für jede Regel
die konkrete Datei, Konfigurationsstelle oder das Qualitätsgate als Beleg.

Die Bewertung ist eine interne, beleggestützte Bestandsaufnahme zu
[Issue #225](https://github.com/pfarr-tools/pfarrplaner/issues/225). Sie ist
**keine Zertifizierung, keine Konformitätsaussage und keine unabhängige
Prüfung**. Abschnitte, die als „geplant“ markiert sind, beschreiben das Ziel
eines offenen Folgeissues; sie sind noch nicht umgesetzt oder durch ein Gate
erzwungen. Die Inventur
[`asvs-5.0.0-l2-checkliste.csv`](asvs-5.0.0-l2-checkliste.csv) wird von diesem
Kapitel nicht verändert; ihre Nachführung ist Teil von #225.

## Behebungsfristen für Drittkomponenten (#255)

**Ausgangslage mit Belegen.** Dependabot prüft in
`.github/dependabot.yml` die Ökosysteme `composer`, `npm` und
`github-actions` wöchentlich; Updates werden nicht automatisch
zusammengeführt und laufen durch die normalen CI-Prüfungen
(`docs/manual/technikhandbuch/codequalitaet-und-workflow.md`). `QUALITY.md`
führt `./planer dev security:audit` (0 Advisories, blockierend),
`./planer dev security:trivy` (0 behebbare kritische Befunde im
Entwicklungsimage, blockierend; behebbare HIGH-/CRITICAL-CVEs im
Produktionsziel ebenfalls blockierend) und `./planer dev secrets:check`
(0 eingecheckte Zugangsdaten, blockierend) als Gates. Die beiden
Momentaufnahmen
[`production-container-scan-2026-12-01.md`](../../security/production-container-scan-2026-12-01.md)
und
[`production-container-scan-2026-12-02.md`](../../security/production-container-scan-2026-12-02.md)
listen die Runtime-Images und ihre Befunde; am 2. Dezember 2026 haben alle
verbleibenden HIGH-/CRITICAL-Befunde keine verfügbare Fix-Version. Die
Nachverfolgung läuft über [#221](https://github.com/pfarr-tools/pfarrplaner/issues/221)
und die dort verlinkten Folgeissues. Die ASVS-Bewertung
[`V13-V15-config-data-architecture.md`](../../security/asvs-evaluations/V13-V15-config-data-architecture.md)
hält V15.1.1 und V15.2.1 ausdrücklich als Lücke fest: Eine risikobasierte
Remediation-Frist fehlt bisher.

**Geplante Regel (Issue [#255](https://github.com/pfarr-tools/pfarrplaner/issues/255)
ist offen; Fristen sind noch nicht durch ein Gate umgesetzt):**

| Klasse | Einordnung | Behebungsziel | Verantwortlich |
| --- | --- | --- | --- |
| Kritisch | behebbar und aktiv ausgenutzt oder CVSS mindestens 9,0 | Merge-Stop sofort; Patch oder dokumentierter Workaround innerhalb von 7 Kalendertagen nach Bekanntwerden | Repository-Team für den Fix, Betreiberumfeld für den zeitnahen Rollout |
| Hoch | behebbar, CVSS 7,0 bis 8,9 | innerhalb von 30 Kalendertagen; mit verfügbarem Fix im Produktionsziel blockiert `security:trivy` den Merge sofort | Repository-Team, Betreiberumfeld für den Rollout |
| Mittel | behebbar, CVSS 4,0 bis 6,9 | innerhalb von 90 Kalendertagen oder im nächsten regulären Update, je nachdem, was früher eintritt | Repository-Team |
| Nicht behebbar | `FixVersion` leer beziehungsweise kein Upstream-Fix | keine Frist, aber Issueseintrag, Inventar im Scan-Dokument und erneute Prüfung bei jedem regulären Scan | Repository-Team prüft, Betreiberumfeld entscheidet über Kompensationen |

Die Einstufung erfolgt nach Produktionsrelevanz und Fix-Verfügbarkeit, nicht
nach der rohen Anzahl von Trivy-Trefferzeilen. Solange ein Fix fehlt, ersetzt
eine Ausnahme keine Behebung: Sie wird mit Ablaufdatum und nächster Prüfung
dokumentiert.

**Verantwortlichkeiten und Ausnahmeprozess (geplant).** Das Repository-Team
ist verantwortlich für Erkennung, Einstufung, Fix, Regressionstest und die
Aktualisierung der Scan-Dokumentation; das Betreiberumfeld ist verantwortlich
für Installation, Rollout und Nachweis im Produktivsystem. Ausnahmen von
einer Frist folgen dem dokumentierten Muster in
[`docs/security/asvs-exceptions.md`](../../security/asvs-exceptions.md):
Entscheidung des Auftraggebers, verknüpftes GitHub-Issue, technische
Begründung, Restrisiko, kompensierende Maßnahmen, Reviewdatum und
Nachführung der Inventur in #225. Pauschale Ignore-Regeln oder neue
Baseline-Einträge sind nach `QUALITY.md` unzulässig; eine Ausnahme darf nicht
dazu führen, dass ein behebbarer Befund aus dem Gate verschwindet.

## Business-Logic-Limits pro Benutzer und global (#257)

**Implementierte Werte (Ist).** Die folgende Tabelle nennt nur Grenzen, die im
Repository tatsächlich konfiguriert oder im Code gesetzt sind.

| Bereich | Grenze | Beleg |
| --- | --- | --- |
| Passkey-Login | 6 Anfragen pro Minute je IP | `src/app/Providers/AppServiceProvider.php`, Rate-Limiter `passkey-login`; `src/routes/web/Auth.php`; `src/config/passkeys.php` (`throttle`) |
| E-Mail-Anmeldelink | 10 Anfragen pro Minute je IP; zusätzlich 3 Anfragen in 5 Minuten je normalisierter Adresse | Rate-Limiter `login-link` in `AppServiceProvider`; `src/app/Http/Controllers/Auth/EmailLoginLinkController.php` |
| Manueller Admin-Anmeldelink | 6 Anfragen pro Minute je handelndem Konto | Rate-Limiter `manual-login-link` in `AppServiceProvider`; `src/routes/web/admin/User.php` |
| TOTP- und Recovery-Prüfung | 5 Prüfungen in 60 Sekunden je Konto beziehungsweise Vorgang | `src/app/Http/Controllers/Auth/LoginController.php`, `src/app/Http/Controllers/UserController.php` |
| Extranet-API | 600 Anfragen pro Minute | `src/bootstrap/app.php`, Middleware-Gruppe `extranet` |
| CSP-Report / Error-Feedback | 30 pro Minute / 5 in 10 Minuten | `src/routes/web.php` |
| Upload je Sitzung | 100 MiB Maximum, 10 MiB Threshold, 5 MiB Chunk, 60 Minuten Ablauf | `src/config/attachments.php`, Abschnitt `upload`; Tabelle in `docs/admin/installation-und-migration.md` |
| Upload je Benutzer:in | 500 MiB Summe aller aktiven, nicht abgelaufenen Sitzungen einschließlich des neuen Uploads | `src/config/attachments.php` (`user_quota`), `src/app/Services/AttachmentUploadService.php`, `docs/admin/installation-und-migration.md` |
| Archivverarbeitung | 256 MiB entpackte Gesamtgröße, 1000 Dateien, Kompressionsverhältnis 1000:1 | `src/config/attachments.php`, Abschnitt `archives`; `src/app/Support/UploadArchiveLimits.php` |
| Sitzplatzkapazität | `min(tatsächliche Kapazität, service.registration_max)`, geprüft durch `Seatable` / `SeatingValidators` | `src/app/Seating/RowBasedSeatFinder.php`, `src/app/Rules/Seatable.php`, `src/app/Actions/Booking/CreateBooking.php` |

**Geplante Regel (Issue [#257](https://github.com/pfarr-tools/pfarrplaner/issues/257)
ist offen).** Jede fachliche Grenze hat genau eine Konfigurationsquelle in
`src/config`, einen deutschen Satz im Betriebs- oder Technikhandbuch und einen
Regressionstest. Für Anmeldungen, Sitzplatzbuchungen und Speicher ist das
bereits der Fall; Tests sind unter anderem `PasskeyLoginFeatureTest`,
`EmailLoginLinkFeatureTest`, `AttachmentUploadFeatureTest`,
`UploadArchiveLimitsTest` und `UploadIdmlArchiveLimitTest`. Für Berichte und
Exporte gibt es derzeit **keine** dokumentierte oder implementierte Grenze pro
Benutzer:in oder global; die entsprechende Regel wird mit
[#284](#ressourcenintensive-funktionen-284) abgestimmt. Werte werden nicht in
Skripten dupliziert, und eine Erhöhung über die Standardwerte hinaus verlangt
eine Prüfung von Speicher und Laufzeitbudget (siehe
`docs/admin/installation-und-migration.md`).

## Eingabevalidierungsregeln (#262)

**Verbindliches Muster (Ist).** Zustandsändernde Endpunkte validieren
serverseitig in Form Requests und arbeiten mit `$request->validated()`;
`src/AGENTS.md` schreibt dedizierte Form Requests vor, keine Inline-Validierung
im Controller. Zusätzliche Regeln liegen in `src/app/Rules` und in
`src/app/Providers/AppServiceProvider.php`. Keine dieser Prüfungen wird durch
Client-Validierung ersetzt.

| Feldgruppe | Regeln | Implementierung |
| --- | --- | --- |
| Gottesdienst | `city_id` mit `exists`, `date` als Datum, `time` und `cc_alt_time` als `date_format:"H:i"`, boolesche Schalter als `in:0,1`, `offering_type` über `Rule::in`, `event_class` als `in:service,event`, `alt_proprium` mit `max:6`; sechs URL-Felder mit der Regel `SafeUrl` | `src/app/Http/Requests/ServiceRequest.php`; `src/tests/Feature/ServiceUrlValidationFeatureTest.php` |
| Abwesenheit | `from` und `to` required mit eigenem Datumsvalidator, `reason` required, `user_id` beim Anlegen `exists:users,id`, `workflow_status` abhängig von Rolle und Status | `src/app/Http/Requests/AbsenceRequest.php` |
| Benutzerkonto | `last_name` required, `email` `email|max:255|unique:users,email` mit Ausnahme der eigenen ID und `required|email` bei Kontoaktivierung, `phone` mit eigener `phone_number`-Regel, `homeCities.*`/`visible_pools.*` mit `exists`, Rollenfilter für nicht-Super-Admins | `src/app/Http/Requests/UserRequest.php`, `getRoles()`; `src/tests/Feature/UserWebFeatureTest.php` |
| Kasualien | `service_id` required und `exists:services,id`, `buried_zip`/`relative_zip`/`candidate_zip` mit `zip`-Regel, Datumsfelder `date_format:d.m.Y`, Termine `date_format:d.m.Y H:i`, Tauf-`city_id` auf schreibbare Gemeinden begrenzt | `src/app/Http/Requests/FuneralStoreRequest.php`, `src/app/Http/Requests/StoreBaptismRequest.php` |
| Zwei-Faktor-Recovery | `code` als 6- bis 8-stellige Ziffernfolge, `support_reference` maximal 100 Zeichen aus ASCII-Buchstaben, Ziffern, Punkt, Unterstrich oder Bindestrich | `src/app/Http/Requests/RecoverTwoFactorRequest.php`; `src/tests/Feature/TwoFactorRecoveryFeatureTest.php` |
| Sitzplatzbuchung | `number`, `fixed_seat`, `override_seats`, `override_split` über `Booking::$validationRules` plus `Seatable` und `SeatableFixed` | `src/app/Actions/Booking/CreateBooking.php`, `src/app/Rules/Seatable.php`, `src/app/Rules/SeatableFixed.php` |
| Uploads | Endung und MIME-Typ gegen die Positivliste, danach Magic Bytes beziehungsweise Paketstruktur gegen den tatsächlichen Inhalt | `src/config/attachments.php`, `src/app/Support/UploadFileValidator.php`, `src/app/Support/UploadArchiveLimits.php`, `src/tests/Unit/UploadFileValidatorTest.php` |

Eigene Validatoren: `phone_number` und `zip` in `AppServiceProvider`, `SafeUrl`
als Laravel-Validierungsregel und Ausgabefilter, `HashMatch`/`NotHashMatch`
sowie `CreatedInLocalAdminDomainRule` in `src/app/Rules`. Psalm-Taint,
Semgrep und die PHPUnit-Suite (`QUALITY.md`: `taint:check`, `security:semgrep`,
`test`) prüfen, dass Eingaben nicht unvalidiert in Datenbank, Dateisystem,
Shell oder Ausgabe gelangen.

**Geplante Regel.** Neue Felder erhalten vor dem Merge eine Regel in einer
Form Request oder einer benannten Regelklasse, einen Test mit gültigen und
ungültigen Werten und einen Eintrag in dieser Tabelle. Bestehende Regeln
dürfen nicht gelockert werden, um ein technisches Problem zu umgehen
(`QUALITY.md`, „Regeln für Entwicklung und KI-Agenten“). Die in
[`sicherheitsaudit.md`](sicherheitsaudit.md#7-url-schema-validierung-für-links-und-redirects)
beschriebene Lücke – URL-Ausgaben außerhalb der Einbettungen laufen noch nicht
alle über `SafeUrl` – bleibt ausdrücklich offen und ist hier nicht als
erfüllte Regel zu verstehen.

## Regeln für kombinierte Datenfelder (#263)

**Implementierte Kombinationen (Ist).**

| Kombination | Regel | Beleg |
| --- | --- | --- |
| Datum + Uhrzeit (Gottesdienst) | `date` wird in `Europe/Berlin` gelesen, die Uhrzeit daraus abgeleitet; `registration_online_start`/`end` werden über `getDateTime()` von `Europe/Berlin` nach UTC konvertiert; bei `event_class=service` wird `end` auf `date + 1 Stunde` gesetzt | `src/app/Http/Requests/ServiceRequest.php`, `validated()` und `getDateTime()` |
| Datum + Uhrzeit (Kasualien) | `appointment` wird von `Europe/Berlin` nach UTC normalisiert; reine Datumsfelder bleiben Kalendertage | `src/app/Http/Requests/FuneralStoreRequest.php`, `src/app/Http/Requests/StoreBaptismRequest.php` |
| Zeitraum (Abwesenheit) | `from` beginnt um 00:00:00, `to` endet um 23:59:59, jeweils in `Europe/Berlin` gelesen und in UTC gespeichert | `src/app/Http/Requests/AbsenceRequest.php`, `normalizePlannerDate()` |
| Ort + Uhrzeit (Gottesdienst) | Bekannte `location_id` liefert `default_time`; unbekannte ID wird zu `special_location`, `location_id` und `time` werden geleert; `exclude_places`/`reserved_places` werden großgeschrieben | `src/app/Http/Requests/ServiceRequest.php`, `validated()` |
| Status + Rolle (Abwesenheit) | Self-Admin, Prüfer:in und Genehmiger:in dürfen jeweils nur bestimmte `workflow_status`-Werte setzen; beim Statuswechsel werden `admin_id`, `approver_id`, `checked_at` und `approved_at` nachgezogen | `src/app/Http/Requests/AbsenceRequest.php`, `rules()` und `validated()` |
| Personenzahl + Sitzplatz + Override | Kapazität inklusive `registration_max`, `fixed_seat` und Overrides werden gemeinsam geprüft | `src/app/Seating/RowBasedSeatFinder.php`, `src/app/Seating/SeatingValidators.php`, `src/app/Rules/Seatable.php` |
| Adresse + PLZ + Ort | Adresse, PLZ und Ort werden gemeinsam erfasst; die PLZ folgt der `zip`-Regel, die Gemeinde bei Taufen ist auf schreibbare Gemeinden begrenzt | `src/app/Http/Requests/FuneralStoreRequest.php`, `src/app/Http/Requests/StoreBaptismRequest.php`, `AppServiceProvider` |
| Betrag + Währung | Keine validierte Kombination: `offering_amount` ist nur `nullable`; der EPC-GiroCode setzt `EUR` fest und formatiert zwei Nachkommastellen | `src/app/Http/Requests/ServiceRequest.php`, `src/app/Services/GiroCodeService.php`, `codeValue()` |

Alle in der Datenbank gespeicherten Datums- und Zeitwerte sind UTC
(`src/AGENTS.md`); die Ausgabe in Oberfläche, Exporten, E-Mails und PDFs
erfolgt in `Europe/Berlin`.

**Geplante Regel (Issue [#263](https://github.com/pfarr-tools/pfarrplaner/issues/263)
ist offen).** Jede fachliche Kombination erhält eine benannte Konsistenzregel
mit Regressionstest. Für Betrag und Währung ist vorgesehen, den Betrag als
nichtnegativen Dezimalwert mit zwei Nachkommastellen zu validieren und `EUR`
weiterhin fest aus dem Ausgabehelfer zu setzen; derzeit ist das **nicht**
implementiert. Für Adressfelder ist eine Plausibilitätsprüfung von PLZ und Ort
vorgesehen, ebenfalls noch offen. Statusübergänge, Ort/Zeit und Sitzplatz-
kombinationen sind bereits als Regeln implementiert und dürfen nicht ohne
Teständerung aufgehoben werden.

## Encoding- und Sanitization-Architektur je Ausgabekontext (#265)

**Verbindliche Zuordnung (Stand der Umsetzung).** Neue Ausgabepfade müssen in
dieser Tabelle einen zuständigen Helfer und einen Testnachweis erhalten.

| Ausgabekontext | Zuständige Kontrolle | Beleg und Test |
| --- | --- | --- |
| HTML-Text | `SafeHtmlText::escape()` mit `htmlspecialchars(..., ENT_QUOTES \| ENT_SUBSTITUTE, 'UTF-8')`; `withLineBreaks()` erst escapen, dann `nl2br`; Blade `{{ }}` für alle übrigen Texte | `src/app/Support/SafeHtmlText.php`, `src/tests/Unit/SafeHtmlTextUnitTest.php`, `src/tests/Feature/FlashMessageEscapingFeatureTest.php`, `ReusableViewEscapingFeatureTest`, `ReadingItemHelperEscapingFeatureTest` |
| HTML-Rich-Text | `SafeRichText::sanitize()` mit `symfony/html-sanitizer`, Element-Allowlist und `href`-Scheme-Allowlist (`http`, `https`, `mailto`, `tel`); im Browser `DOMPurify` über `sanitizeHtml`, kein `v-html` | `src/app/Support/SafeRichText.php`, `src/resources/js/libraries/sanitizeHtml.ts`, `src/resources/js/components/Ui/elements/RichText.vue`, `src/tests/Unit/SafeRichTextUnitTest.php`, `./planer dev lint` |
| HTML-Attribut | Blade-Attribut-Escaping; Linkziele zusätzlich über `SafeUrl` beziehungsweise `safeUrl.js`; keine Inline-Event-Handler; `style-src-attr 'unsafe-inline'` nur als dokumentierte enge Ausnahme | `src/app/Support/SafeUrl.php`, `src/resources/js/libraries/safeUrl.js`, `sicherheitsaudit.md` (CSP-Abschnitt), `src/tests/Unit/SafeUrlUnitTest.php` |
| JavaScript | `Illuminate\Support\Js::from()` für dynamische Werte in Inline-Skripten; keine `eval()`- oder `new Function()`-Pfade | `src/resources/views/app.blade.php`, `src/resources/views/layouts/app.blade.php`, `src/resources/views/reports/*/render.blade.php`, `src/tests/Unit/JavaScriptSerializationUnitTest.php`, `./planer dev security:semgrep` |
| URL | `SafeUrl::isAllowed()`/`sanitize()` nur absolute `http`- und `https`-URLs mit Host, ohne Steuerzeichen und Benutzerangaben; `SafeRedirectDestination` für Redirects; Ausgabefilter in Einbettungen und Vue-Oberfläche | `src/app/Support/SafeUrl.php`, `src/app/Support/SafeRedirectDestination.php`, `src/tests/Unit/SafeUrlUnitTest.php`, `src/tests/Feature/ServiceUrlValidationFeatureTest.php` |
| CSS | Keine aus Benutzerdaten gebauten Stylesheets nachgewiesen; dynamische Style-Werte stammen aus Menükonfiguration, berechneten Kalender- und Sitzdaten und setzen CSS-Eigenschaften | `src/config/csp.php` (`style-src-attr`), `src/resources/views/layouts/app.blade.php`, `src/app/Services/CalendarService.php`, `src/app/Seating/AbstractSeatFinder.php`; Bewertung in `docs/security/asvs-evaluations/V1-encoding-sanitization.md` (V1.3.7) |
| ICS | `IcsText::escapeText()` maskiert Backslash, CRLF, Komma und Semikolon nach RFC 5545; `escapeHtmlDescription()` escapt vor der ICS-Maskierung zusätzlich für HTML | `src/app/Support/IcsText.php`, `src/tests/Unit/IcsTextUnitTest.php` |
| CSV | `fputcsv()` plus `SpreadsheetFormulaSanitizer::escapeFormulaInScalarCell()` für führende `=`, `+`, `-`, `@`, Tabulator, CR, LF und NUL | `src/app/Reports/AbstractCSVReport.php`, `src/app/Support/SpreadsheetFormulaSanitizer.php`, `src/tests/Unit/CsvFormulaInjectionUnitTest.php` |
| XLSX | `SpreadsheetFormulaSanitizer::escapeFormulaInCell()` vor `setCellValue()` in den geprüften Berichten; bewusst erzeugte Formeln bleiben ausgenommen | `src/app/Reports/ServiceTableReport.php`, `ServiceExcelTableReport.php`, `FuneralsRelativesReport.php`, `SingleMinistryReport.php`, `OfferingAmountsReport.php`, `EKDStatsReport.php`, `ServiceThemesReport.php`, `ServicesByWTCCategoryReport.php`; `src/tests/Unit/XlsxFormulaInjectionUnitTest.php`, `src/tests/Feature/XlsxReportFormulaInjectionFeatureTest.php`, `./planer dev documents:check` |
| XML | Eingabe: `SafeXmlParser` mit `LIBXML_NONET`, ohne DOCTYPE und ohne External Entities; Ausgabe: XML wird über DOM-Knoten erzeugt statt über Zeichenketteninterpolation | `src/app/Tools/SafeXmlParser.php`, `src/tests/Unit/SafeXmlParserUnitTest.php`, `src/app/FileFormats/ODP.php`, `src/tests/Unit/ODPUnitTest.php` |

**Geplante Regel.** Für jeden neuen Ausgabekontext ist vor dem Merge ein
Helfer zu benennen und ein Regressionstest zu ergänzen; rohes Einfügen von
Freitext in Markup, Skript, Formel oder Attribut ist unzulässig. Die
Taint-Analyse (`./planer dev taint:check`, 0 Befunde) und die statische
Codeanalyse (`./planer dev security:semgrep`) sind die technischen Gates,
ersetzen aber die Kontextzuordnung nicht. Die in
`docs/security/asvs-evaluations/V1-encoding-sanitization.md` als V1.1.1
beschriebene Dokumentationslücke wird durch diesen Abschnitt geschlossen; die
dort ebenfalls genannten Lücken V1.1.2/V1.3.4 (URL-Ausgaben) bleiben eigene
Nachverfolgungen. Der in der Bewertung genannte Report-Only-Stand ist
zwischenzeitlich abgelöst: `src/config/csp.php` setzt `CSP_ENFORCE` standardmäßig
auf `true`; Details und Rollback stehen im
[Sicherheitsaudit](sicherheitsaudit.md#ausrollung-und-erzwingung).

## Ressourcenintensive Funktionen (#284)

**Inventar (Ist).**

| Funktion | Ausführung | Vorhandene Begrenzung |
| --- | --- | --- |
| PDF-Berichte über `AbstractPDFDocumentReport` und `PDF.php` (Browsershot/Chromium) | synchron im Web-Request | `config/octane.php` (`max_execution_time` 30); kein eigener Browsershot-Timeout und keine messbare Parallelitätsbegrenzung im Anwendungscode |
| Word-, Excel- und CSV-Berichte (`AbstractWordDocumentReport`, `AbstractExcelDocumentReport`, `AbstractCSVReport` und konkrete Reporte) | synchron im Web-Request über `ReportsController::render()` | kein per-User- oder globales Limit; `_dusk`- und Debug-Hilfen bleiben blockiert |
| Importe und Archivformate (`src/app/Imports/EventCalendarImport.php`, `OPEventsImport.php`, `src/app/FileFormats/IDML.php`) | synchron | Archivgrenzen aus `config/attachments.php` (256 MiB, 1000 Dateien, 1000:1) vor der Verarbeitung |
| Bild- und QR-Erzeugung (`ImageService`, `QRService`) | synchron | feste Kommandos beziehungsweise `escapeshellarg`; keine Kapazitätsbegrenzung |
| Mail-intensive Abläufe (`RegulatoryReport.php`, `MinistryRequestReport.php`) | Queue über `Mail::queue()` | `config/horizon.php`: `timeout` 60 Sekunden, `tries` 1, `memory` 128 MB, `maxProcesses` 1 lokal und 10 in Produktion |
| Anmeldelink-Verarbeitung (`ProcessPasswordlessLoginLinkRequest`) | Queue | Rate-Limits aus dem Abschnitt [#257](#business-logic-limits-pro-benutzer-und-global-257); kein eigenes Zeitlimit im Job |

**Geplante Regel (Issue [#284](https://github.com/pfarr.tools/pfarrplaner/issues/284)
ist offen).** Jede aufwendige Funktion erhält einen dokumentierten
Zeitbudget-, Queue- und Parallelitätsplan. Als Arbeitswerte sind vorgesehen:
Berichte mit erwarteter Laufzeit über dem Octane-Zeitbudget wandern in die
Queue, höchstens 2 parallele Exporte pro Benutzer:in und höchstens 10 globale
Exporte; Importe und Archivverarbeitung behalten die config-Grenzen und
erhalten zusätzlich ein Job-Timeout. Diese Werte sind ein Vorschlag und noch
nicht implementiert; es gibt derzeit kein `withoutOverlapping()` und keine
Zählung paralleler Exporte im Anwendungscode. Die Wirksamkeit wird mit
`./planer dev performance:check` (p95 unter 500 ms, Fehlerquote unter 1 %,
keine Worker-Neustarts), dem wöchentlichen k6-Langzeittest und
`./planer dev quality` geprüft; Betriebsgrundlage sind
`docs/manual/technikhandbuch/laufzeit-und-build.md` und
`docs/manual/administratorhandbuch/betrieb.md` (Queue und Scheduler).

## Kryptografische Schlüsselverwaltung und Lebenszyklus (#285)

**Inventar (Ist).**

| Schlüssel / Material | Verwendung und Beleg |
| --- | --- |
| `APP_KEY` | Laravel-Encrypter mit `AES-256-CBC` (`src/config/app.php`); signierte URLs und HMAC-Pseudonyme in `SecurityEventLogger` und `OfferingSettlementFinalizer`; HMAC-Schlüssel für die E-Mail-Ratenbegrenzung. Erzeugung durch `scripts/bootstrap.sh` beziehungsweise `InstallCommand`. |
| `DATABASE_KEY` | Datenbankverschlüsselung mit `DATABASE_CIPHER` (Standard `AES-256-CBC`, `src/config/database.php`); `src/config/database-encryption.php` ist aktiv; `GenerateDatabaseKey` erzeugt den `base64:`-Schlüssel, `EncryptedAttribute` verifiziert den MAC vor der Entschlüsselung. |
| `TOKEN_SALT` | Wird bei der Installation erzeugt (`scripts/bootstrap.sh`, `InstallCommand`) und in `.env.example` vorbereitet. Im Anwendungscode `src/app` gibt es derzeit keinen Verbraucher; die Variable ist daher als reserviertes Geheimnis zu behandeln und nicht stillschweigend zu entfernen oder neu zu verwenden. |
| Passkey-Secrets | `PASSKEYS_USER_HANDLE_SECRET` mit Fallback auf `APP_KEY` für den nicht personenbezogenen WebAuthn-User-Handle; RP-ID und erlaubte Origins aus `PASSKEYS_RELYING_PARTY_ID`/`PASSKEYS_ALLOWED_ORIGINS`; `timeout` 60000 ms und `throttle` 6/1 in `src/config/passkeys.php`. Credentials verwaltet `laravel/passkeys`; die Anwendung implementiert keine eigene Schlüsselerzeugung. |
| TLS-Zertifikate und private Schlüssel | liegen beim externen Reverse Proxy, nicht im Repository (`docs/admin/installation-und-migration.md`, HTTP-Abschnitt). Nachweise und offene Aufgaben stehen in `docs/security/asvs-operator-todos.md` (#293, #299) und `docs/security/asvs-exceptions.md` (#299); `src/config/security.php` steuert HSTS. |
| Hash-Verfahren | `config/hashing.php` nutzt bcrypt mit `BCRYPT_ROUNDS` (Default 10, `.env.example` 12); Legacy-Passworthashes bleiben ungenutzt. WebAuthn-Signaturen liegen beim Paket. |

**Richtlinie (geplant, Issue [#285](https://github.com/pfarr.tools/pfarrplaner/issues/285)
ist offen).** Der Lebenszyklus hat fünf Phasen:

1. **Erzeugung:** nur serverseitig mit CSPRNG, ausschließlich über die
   dokumentierten Befehle (`scripts/bootstrap.sh`, `InstallCommand`,
   `GenerateDatabaseKey`); keine Schlüssel in Quellcode, Logs, Issues oder
   Changelogs.
2. **Ablage und Zugriff:** `.env` wird mit Modus 600 angelegt, Geheimnisse
   werden read-only in Container gemountet und sind per `.dockerignore` vom
   Build ausgeschlossen. `./planer dev secrets:check` muss 0 Funde melden;
   der Zugriff erfolgt ausschließlich durch berechtigte Betreiber:innen mit
   dokumentiertem Audit. Legacy-Schlüssel werden nach `AGENTS.md` nur über
   die dokumentierte Migrationslogik übernommen und niemals geloggt.
3. **Verwendung:** zweckgebunden; `APP_KEY` nicht für neue Zwecke ohne
   Bewertung der Auswirkungen auf signierte URLs und HMAC-Ausweise
   wiederverwenden; `TOKEN_SALT` erst nach Definition eines Verbrauchers
   aktiv nutzen.
4. **Rotation:** bei Verdacht sofort, ansonsten im Rahmen einer geplanten
   Migration. Für `APP_KEY` und `DATABASE_KEY` ist eine Rotation nur mit
   Re-Verschlüsselungs- beziehungsweise Migrationsplan zulässig, weil sonst
   bestehende Chiffretexte, Signaturen und Pseudonyme unlesbar werden. Ein
   dokumentierter Rollback mit verifiziertem Backup ist Voraussetzung.
5. **Archivierung und Entsorgung:** Schlüssel gehören in die separate,
   verschlüsselte Backup-Konfiguration; gelöscht wird nur nach Ablauf der
   dokumentierten Aufbewahrung und ohne Verlust der Audit-Kette. TLS-Zertifikate
   werden vom Betreiber erneuert; das Repository enthält keine privaten Keys.

Diese Phasen sind eine Richtlinienvorgabe, kein Nachweis einer bereits
vollständigen Zertifikatsverwaltung. Die Algorithmen selbst sind in
`QUALITY.md` und der ASVS-Bewertung
[`V10-V12-oauth-crypto-transport.md`](../../security/asvs-evaluations/V10-V12-oauth-crypto-transport.md)
(V11) inventarisiert.

## Schutzklassen für sensible Daten (#286)

**Klassifikation und Anforderungen (geplant; Issue
[#286](https://github.com/pfarr.tools/pfarrplaner/issues/286) ist offen).**
Die Klassen begrenzen den Geltungsbereich der Einzelkontrollen; die rechtliche
Bewertung und die konkreten Aufbewahrungsfristen bleiben nach
`docs/manual/administratorhandbuch/datenschutz.md` bei der jeweiligen
Organisation.

| Klasse | Daten | Vorhandene Kontrollen | Anforderungen |
| --- | --- | --- | --- |
| K1 – öffentlich | bewusst öffentliche Informationsseiten, Podcast-Feed, Kalender- und Einbettungsansichten | Routenmatrix in [`sicherheitsaudit.md`](sicherheitsaudit.md#routenmatrix-nach-schutzklasse), CSP, Caddy-Header | keine Schreibrechte; signierte Links nur dort, wo sie Produktfunktion sind; keine versteckten personenbezogenen Parameter in URLs |
| K2 – personenbezogene Fachdaten | Konten, Personen, Gottesdienste, Kasualien, Abwesenheiten, Anmeldungen, Sitzplätze, Kommentare, Anhänge, Berichte | Dateninventar in `docs/manual/administratorhandbuch/datenschutz.md`, `config/roles.php`, Policies und Tests in `sicherheitsaudit.md`, MinIO statt öffentlichem Webroot (`config/filesystems.php`, Caddy) | Authentifizierung plus Objekt- und Gemeindeberechtigung, TLS im Betreiberumfeld, geschützte Backups, pseudonyme Logverweise, Ausgabe in `Europe/Berlin` |
| K3 – Authentifizierungs-, Zahlungs- und Integrationsgeheimnisse | Anmeldelinks, TOTP-Secrets und Recovery-Codes, Passkey-Credentials, API-Tokens, OAuth- und Integrations-Tokens, IBAN/BIC, Legacy-Hashes, HMAC-signierte Bearer-URLs | `City::$hidden` plus `CityResource`-Feldliste und `CitySecretExposureFeatureTest`; `User::$hidden`, `twoFactorCasts()`, verschlüsselte TOTP-Secrets und gehashte Recovery-Codes; `config/sentry.php` (`send_default_pii` false); `SecurityEventLogger` mit HMAC-Pseudonymen | keine Serialisierung an Browser-JavaScript, keine Klartextwerte in Logs oder `localStorage`, `no-store` auf sensitiven Seiten, Re-Authentifizierung bei Änderungen (siehe [#291](#sitzungs--und-reauthentifizierungsrichtlinie-291)), getrennte Backup-Verwahrung |
| K4 – Betriebsgeheimnisse | `APP_KEY`, `DATABASE_KEY`, `TOKEN_SALT`, Backend-Passwörter, TLS-Private-Keys, Backup-Geheimnisse | `AGENTS.md` (Sicherheit und Daten), `.env` 600, `secrets/`-Mounts, `.dockerignore`, `./planer dev secrets:check`, `docs/admin/installation-und-migration.md` | minimaler Zugriff, keine Logger-Ausgabe, Rotation und Entsorgung nach der Kryptografie-Richtlinie, kein Einchecken von `.env`, Dumps oder Objektbeständen |

Leicht dekodierbare Formate werden nach Inhalt und nicht nach Darstellung
klassifiziert: Die Anwendung verwendet keine aktiven JWTs; HMAC-signierte URLs
tragen lesbare Parameter und sind als übertragbare Bearer-Links K3 zuzuordnen.
Einzelkontrollen wie `send_default_pii = false`, `$hidden`, Resource-Felder und
Anhang-Speicherpfade sind vorhanden, aber erst gegen diese Klassen prüfbar. Die
ASVS-Bewertung V14.1.1, V14.1.2 und V14.2.4 bleibt offen, bis die Klassen im
Administrations- und Technikhandbuch und die organisatorischen Fristen
verabschiedet sind.

## Sitzungs- und Reauthentifizierungsrichtlinie (#291)

**Tatsächliche Konfiguration (Ist).** `src/config/session.php` definiert nur
`lifetime` als Inaktivitätszeit (Default 120 Minuten ohne gesetzte Variable;
`SESSION_LIFETIME` überschreibt ihn) und `expire_on_close = false`. Die Root-`.env.example` setzt
`SESSION_DRIVER=database`, `SESSION_LIFETIME=1500` (25 Stunden) und
`SESSION_COOKIE_PREFIX=__Host-`; die `src/.env.example` setzt ebenfalls 1500
Minuten, dort mit `SESSION_DRIVER=file` als Entwicklungsdefault. Eine absolute
maximale Lebensdauer, ein Limit paralleler Sitzungen und ein
Reauth-Middleware für sensitive Kontoänderungen sind nicht vorhanden. Die
Richtlinie wird in [#291](https://github.com/pfarr-tools/pfarrplaner/issues/291)
nachgehalten; die Teilthemen
[#250](https://github.com/pfarr.tools/pfarrplaner/issues/250) (absolute
Lebensdauer) und [#283](https://github.com/pfarr-tools/pfarrplaner/issues/283)
(Re-Authentifizierung) sind ebenfalls offen.

**Vorhandene Teilkontrollen.** Sitzungs-IDs werden bei Passkey-, E-Mail-Link-
und TOTP-Anmeldung sowie beim Benutzerwechsel rotiert
(`src/tests/Feature/PasskeyLoginFeatureTest.php`, `EmailLoginLinkFeatureTest.php`);
beim Logout wird die Sitzung invalidiert
(`src/app/Http/Controllers/UserController.php`, `Authenticate`); die adminische
Zwei-Faktor-Wiederherstellung widerruft Faktoren, persönliche und OAuth-Tokens,
offene Codes, persönliche Clients, Links, Downloadfreigaben und alle
Datenbanksitzungen und erzwingt danach `RequireTwoFactorRecovery`
(`src/app/Actions/Security/RecoverUserTwoFactor.php`, `src/bootstrap/app.php`).
`PreventImpersonatedSecurityChanges` verweigert Faktoränderungen in
Stellvertretersitzungen (`src/routes/web/User.php`), und die TOTP-Bestätigung
ist auf fünf Prüfungen in 60 Sekunden begrenzt.

**Geplante Regel (noch nicht implementiert).** Als Arbeitswerte sind
vorgesehen: Inaktivitätsgrenze 120 Minuten entsprechend dem
Konfigurationsdefault, absolute Lebensdauer 480 Minuten mit anschließender
Neuanmeldung, und ein Reauth-Fenster von 5 Minuten für E-Mail-Adresse, TOTP,
Passkeys, API-Tokens, Admin-Recovery und Felder für Integrationsgeheimnisse. Die Werte
sind Vorschläge aus der Risikobewertung und müssen mit #250 und #283
abgestimmt sowie in `src/config/session.php`, `.env.example` und den
Handbüchern nachgezogen werden; bis dahin gilt die oben genannte
Ist-Konfiguration. Nach Ablauf oder Reauth werden Sitzungen serverseitig
invalidiert; eine Reauthentifizierung erfolgt ausschließlich über Passkey
oder frischen E-Mail-Link mit TOTP, nicht über ein Passwort. Bei einem
Faktorwechsel sind fremde Sitzungen des Kontos zu beenden; dafür gibt es
heute noch keine benutzerseitige Sitzungsverwaltung.

Diese Regel ist kein Nachweis einer bereits wirksamen Sitzungsbegrenzung und
keine Zertifizierung. Die vorhandenen Tests und Gates
(`./planer dev test tests/Feature/Security*`, `CookieHeadersFeatureTest`,
`TwoFactorRecoveryFeatureTest`) prüfen Rotation, Widerruf und Cookie-Schutz,
nicht aber eine absolute Lebensdauer oder ein Reauth-Fenster.
