# ASVS 5.0.0: Dokumentierte Ausnahmen

Diese Datei sammelt ASVS-Anforderungen, für die im Rahmen der internen
[Level-2-Bewertung](../manual/technikhandbuch/asvs-5.0.0-l2-audit.md) bewusst
eine Ausnahme festgehalten wurde. Es werden zwei Fälle unterschieden:

- **Ausnahme bewusst gewollt:** Die Kontrolle wird aus fachlichen Gründen nicht
  wie vom ASVS beschrieben umgesetzt; das Restrisiko wird vom Auftraggeber
  ausdrücklich akzeptiert.
- **Ausnahme außerhalb des Repo-Umfangs:** Die Kontrolle liegt bei externer
  Infrastruktur oder im Betreiberumfeld und ist aus diesem Repository heraus
  nicht bewertbar. Die Aufgaben dafür stehen in
  [`asvs-operator-todos.md`](asvs-operator-todos.md).

Die Bewertung ist eine interne, beleggestützte Bestandsaufnahme zu
[#225](https://github.com/pfarr-tools/pfarrplaner/issues/225). Sie ist
**keine Zertifizierung, keine Konformitätsaussage und keine unabhängige
Prüfung**. Eine hier dokumentierte Ausnahme ändert weder die Statuswerte in
`docs/manual/technikhandbuch/asvs-5.0.0-l2-checkliste.csv` noch behauptet sie,
dass eine Kontrolle in der Produktion vorhanden oder wirksam ist.

## Übersicht

| Requirement-IDs | Issue | Entscheidung | Grundrichtung |
| --- | --- | --- | --- |
| V6.5.5 | [#249](https://github.com/pfarr-tools/pfarrplaner/issues/249) | Ausnahme bewusst gewollt | Anwendung |
| V6.3.3 | [#295](https://github.com/pfarr-tools/pfarrplaner/issues/295) | Ausnahme bewusst gewollt | Anwendung |
| V12.1.1, V12.1.2, V12.2.1, V12.2.2 | [#299](https://github.com/pfarr-tools/pfarrplaner/issues/299) | Ausnahme außerhalb des Repo-Umfangs | Externer Reverse Proxy |
| V5.4.3 | [#253](https://github.com/pfarr-tools/pfarrplaner/issues/253) | Ausnahme außerhalb des Repo-Umfangs | Infrastruktur des Betreibers |
| V13.2.4, V13.2.5 | [#264](https://github.com/pfarr-tools/pfarrplaner/issues/264) | Ausnahme bewusst gewollt | Anwendung und Betreiberumfeld |
| V13.3.1 | [#287](https://github.com/pfarr-tools/pfarrplaner/issues/287) | Ausnahme außerhalb des Repo-Umfangs | Infrastruktur des Betreibers |
| V12.3.1, V12.3.3 | [#293](https://github.com/pfarr-tools/pfarrplaner/issues/293) | Ausnahme außerhalb des Repo-Umfangs | Interne Netze und Mail-Relay des Betreibers |

## V6.5.5 — Gültigkeit des manuellen Anmeldelinks

- **Issue:** [#249 — Ablauf des manuellen Anmeldelinks auf maximal zehn Minuten
  begrenzen](https://github.com/pfarr-tools/pfarrplaner/issues/249)
- **Entscheidung des Auftraggebers:** Die 60-minütige Gültigkeit des manuell
  erzeugten Super-Admin-Anmeldelinks bleibt bewusst bestehen. Das Issue ist mit
  `wontfix` markiert. Der kommentierte Wortlaut ist
  [„This is intentional and needs to be documented as a ASVS exception."](https://github.com/pfarr-tools/pfarrplaner/issues/249#issuecomment-7345290086)
- **Technische Begründung:** Der reguläre E-Mail-Link läuft nach zehn Minuten
  ab (`src/app/Jobs/ProcessPasswordlessLoginLinkRequest.php:65`,
  `src/tests/Feature/EmailLoginLinkFeatureTest.php:100-101`). Der manuell von
  einer Administratorin oder einem Administrator erzeugte Link ist dagegen ein
  gezielter Supportweg und wartet nach
  `src/app/Actions/Security/CreateManualLoginLink.php:47-49` 60 Minuten. Er
  wird in `docs/manual/administratorhandbuch/sicherheit.md:87-93` als
  Ausnahmeweg beschrieben. Die Überschreitung der ASVS-Höchstdauer für
  Out-of-Band-Authentifizierung ist damit bekannt und gewollt.
- **Fachliche Begründung und Restrisiko:** Der Weg wird nur von berechtigten
  Admin-Konten ausgelöst und soll eine einmalige, begleitete Anmeldung
  ermöglichen, bei der die Zustellung und Annahme zeitlich auseinanderfallen
  können. Ein abgefangener oder weitergegebener Link bleibt dadurch bis zu einer
  Stunde nutzbar. Kompensierend wirken die 256-Bit-Nonce, die Speicherung nur
  ihres Hashwerts, die Einmalverwendung, die Invalidierung älterer Links
  desselben Kontos sowie die Ratenbegrenzung des Erzeugungswegs. Diese
  Kompensationen beseitigen die Abweichung von der ASVS-Höchstdauer nicht.
- **Umgang:** Keine Code-Änderung in diesem Schritt. Die Inventur wird im
  Rahmen der Nachführung zu #225 aktualisiert; der Status des GitHub-Issues wird
  erst nach dieser Nachführung und der Verifikation geändert.

## V6.3.3 — Zweiter Faktor für E-Mail-Link-Konten

- **Issue:** [#295 — Verpflichtenden Zweitfaktor für E-Mail-Link-Konten
  umsetzen](https://github.com/pfarr-tools/pfarrplaner/issues/295)
- **Entscheidung des Auftraggebers:** Ein verpflichtender zweiter Faktor für
  E-Mail-Link-Konten wird nicht eingeführt. Das Issue ist mit `wontfix`
  markiert. Der kommentierte Wortlaut ist
  [„This is intentional. Document as ASVS exception."](https://github.com/pfarr-tools/pfarrplaner/issues/295#issuecomment-7345360972)
- **Technische Begründung:** Die Sicherheits-Onboarding-Erinnerung in
  `src/app/Http/Middleware/RequireSecurityOnboarding.php:32-73` lässt mit
  `security.onboarding.later` den Normalzugriff für die aktuelle Sitzung zu;
  `src/tests/Feature/SecurityOnboardingFeatureTest.php:194-202` bildet dies
  ab. `docs/manual/administratorhandbuch/sicherheit.md:46-54` beschreibt die
  Erinnerung nach vier Logins und frühestens 14 Tagen ausdrücklich als
  Empfehlung ohne Durchsetzung. Passkey-Anmeldungen erzwingen zwar User
  Verification, ersetzen aber keinen zweiten Faktor für E-Mail-Link-Konten.
- **Fachliche Begründung und Restrisiko:** Der E-Mail-Link ist der bewusst
  niedrigschwellige Zugang für Konten ohne Passwort. Ein kompromittiertes
  Postfach kann nach dem Aufschieben der Erinnerung allein vollen
  Anwendungszugriff gewähren. Die Ausnahme gilt ausdrücklich nur für diesen
  Zugangsweg; TOTP, Passkeys und Recovery-Verfahren bleiben dokumentiert und
  für Konten nutzbar, die sie einsetzen.
- **Umgang:** Keine Code-Änderung in diesem Schritt. Die Inventur wird im
  Rahmen der Nachführung zu #225 aktualisiert; der Status des GitHub-Issues wird
  erst nach dieser Nachführung und der Verifikation geändert.

## V12.1.1, V12.1.2, V12.2.1, V12.2.2 — TLS des externen Reverse Proxy

- **Issue:** [#299 — TLS-Konfiguration des externen Reverse Proxy
  prüfen](https://github.com/pfarr-tools/pfarrplaner/issues/299)
- **Entscheidung des Auftraggebers:** Die vier Anforderungen werden für den
  Repository-Umfang als Ausnahme markiert. Das Issue ist mit `wontfix`
  markiert. Der kommentierte Wortlaut ist
  [„Not auditable in repo. Mark as ASVS exception."](https://github.com/pfarr-tools/pfarrplaner/issues/299#issuecomment-7345377167)
- **Technische Begründung:** TLS-Versionen, Cipher-Suites, HTTPS-Zugang und
  die öffentlich vertrauenswürdigen Zertifikate werden vom externen Reverse
  Proxy bereitgestellt, der nicht in diesem Repository konfiguriert ist. Die
  Bewertung in
  [`V10-V12-oauth-crypto-transport.md`](asvs-evaluations/V10-V12-oauth-crypto-transport.md)
  führt die vier Anforderungen daher als `offen` beziehungsweise `zu prüfen`:
  `docker/caddy/Caddyfile.production:8` lauscht nur auf HTTP, und
  `docs/admin/installation-und-migration.md:202-206` dokumentiert die
  TLS-Terminierung außerhalb von Pfarrplaner. Es gibt keinen bestätigten
  Implementierungsfehler im Anwendungscode.
- **Fachliche Begründung und Restrisiko:** Ohne Zugriff auf die
  Betreiberkonfiguration sind weder die aktivierten TLS-Versionen noch die
  Cipher-Auswahl, die HTTP-zu-HTTPS-Weiterleitung oder die
  Zertifikatsvertrauenswürdigkeit nachweisbar. Die Ausnahme ist eine
  Scope-Entscheidung: Sie besagt nicht, dass die Kontrollen fehlen, und nicht,
  dass sie erfüllt sind. Der Nachweis muss im Betreiberumfeld geführt werden.
- **Umgang:** Schritte und Verifikation stehen in
  [`asvs-operator-todos.md`](asvs-operator-todos.md). Die Inventur wird nach
  Vorlage eines Betreibernachweises im Rahmen der Nachführung zu #225
  aktualisiert.

## V5.4.3 — Antivirenprüfung hochgeladener Anhänge

- **Issue:** [#253 — Antivirenprüfung für hochgeladene Anhänge
  ergänzen](https://github.com/pfarr-tools/pfarrplaner/issues/253)
- **Entscheidung:** Die Antivirenprüfung wird als Anforderung an die externe
  Infrastruktur des Betreibers eingeordnet und für das Anwendungsrepository als
  Ausnahme dokumentiert. Ein Scanservice wird nicht im Anwendungscode
  eingeführt.
- **Technische Begründung:** Die Bewertung in
  [`V2-V5-validation-frontend-api-files.md`](asvs-evaluations/V2-V5-validation-frontend-api-files.md)
  findet in `src/`, `docker/`, `scripts/` und `docs/` keine Antivirenkomponente;
  der einzige Treffer ist ein UI-Icon
  (`src/resources/js/components/Calendar/Element/ControlledAccess.vue:75`).
  Anhänge werden aus dem Objektspeicher ausgeliefert
  (`src/app/Http/Controllers/DownloadController.php:100,132`). Ein
  Malware-Scan gehört nach dieser Entscheidung in die Upload- beziehungsweise
  Objektspeicher-Infrastruktur, nicht in die Laravel-Anwendung: das Repo
  enthält keinen Scan-Dienst, keine Scan-Queue und keine dokumentierte Stelle
  für Signaturaktualisierung und Quarantäne.
- **Fachliche Begründung und Restrisiko:** Ohne einen Scan in der
  Infrastruktur können bekannte Schaddateien gespeichert und als Download oder
  E-Mail-Anhang an andere Nutzer verteilt werden. Die Ausnahme enthält keine
  Aussage darüber, ob ein solches Gateway in der Produktion tatsächlich
  betrieben wird. Andere Upload-Kontrollen des Repositorys (etwa Chunk- und
  Pfadbehandlung) ersetzen einen Virenscan nicht.
- **Umgang:** Der Betreiber dokumentiert, ob und wo ein Antivirenscan
  durchgeführt wird. Bleibt er aus, gilt das Restrisiko als mit dieser Ausnahme
  akzeptiert. Die Inventur wird im Rahmen der Nachführung zu #225 aktualisiert.

## V13.2.4, V13.2.5 — Egress-Allowlist für ausgehende Verbindungen

- **Issue:** [#264 — Egress-Allowlist für ausgehende Verbindungen
  definieren](https://github.com/pfarr-tools/pfarrplaner/issues/264)
- **Entscheidung des Auftraggebers:** Eine feste Allowlist für ausgehende
  Verbindungen wird weder in der Anwendung noch als Repository-Vorgabe für das
  Betreiberumfeld eingeführt. Das Issue ist mit `wontfix` markiert. Der
  kommentierte Wortlaut ist
  [„This is intentional. Document as ASVS exception."](https://github.com/pfarr-tools/pfarrplaner/issues/264#issuecomment-7456517826)
- **Technische Begründung:** Die Bewertung in
  [`V13-V15-config-data-architecture.md`](asvs-evaluations/V13-V15-config-data-architecture.md)
  weist V13.2.4 und V13.2.5 als Lücken aus. `SafeRemoteFileFetcher` prüft in
  `src/app/Tools/SafeRemoteFileFetcher.php:71-88` Schema, Zugangsdaten und
  Adressbereich, erlaubt aber jeden öffentlichen Host; sequentielle
  Weiterleitungen sind ausgeschlossen, TLS wird verifiziert und die Antwort ist
  auf 10 MiB begrenzt. Die Datei wird von
  `src/app/Traits/HandlesAttachmentsTrait.php:85` und
  `src/app/Traits/HandlesAttachedImageTrait.php:85` für nutzerkontrollierte
  Import-URLs verwendet. `compose.production.yaml:24,34,199-209` trennt interne
  Netze, beschränkt `sentry-egress` und `mail-egress` aber nicht auf konkrete
  Hosts; `docker/caddy/Caddyfile.production:26-31` leitet ohne
  Outbound-Allowlist an Octane weiter. Proxy-, Firewall- und Docker-Netzwerkregeln
  liegen außerhalb der Anwendungsrepository-Konfiguration.
- **Fachliche Begründung und Restrisiko:** Anhänge und Bilder können aus
  beliebigen öffentlichen Quellen nach Pfarrplaner importiert werden. Eine
  feste Host-, Port- und Pfadliste würde diesen dokumentierten Importweg
  verhindern oder bei neuen Quellen fortlaufend Pflege erfordern. Die
  vorhandenen Prüfungen begrenzen SSRF auf öffentliche Ziele, ersetzen aber
  keine Allowlist. Auf Betreiberseite bleibt der Egress-Pfad breit: Ein
  kompromittierter Dienst kann interne oder externe Ziele kontaktieren, soweit
  die Infrastruktur keine eigenen Einschränkungen setzt. Die Ausnahme ist keine
  Aussage darüber, dass eine Allowlist in der Produktion vorhanden ist.
- **Umgang:** Keine Code-Änderung in diesem Schritt. Die betrieblichen Schritte
  bleiben als optionaler Hinweis in
  [`asvs-operator-todos.md`](asvs-operator-todos.md) dokumentiert, sind aber
  nicht Voraussetzung für den Abschluss dieses Issues. Die Inventur wird im
  Rahmen der Nachführung zu #225 aktualisiert.

## V13.3.1 — Secret-Management für Backend-Geheimnisse

- **Issue:** [#287 — Secret-Management für Backend-Geheimnisse
  einführen](https://github.com/pfarr-tools/pfarrplaner/issues/287)
- **Entscheidung des Auftraggebers:** Ein verwalteter Secret-Store wird nicht
  eingeführt; die Geheimnisverwaltung bleibt Sache des Betreiberumfelds. Das
  Issue ist mit `wontfix` markiert. Der kommentierte Wortlaut ist
  [„This is intentional. Document as ASVS exception."](https://github.com/pfarr-tools/pfarrplaner/issues/287#issuecomment-7456542429)
- **Technische Begründung:** Die Bewertung in
  [`V13-V15-config-data-architecture.md`](asvs-evaluations/V13-V15-config-data-architecture.md)
  weist V13.3.1 als Lücke aus. Backend-Werte liegen in `.env`
  (`.env.example:110-125,133-134,170-171,193-196`) und in den read-only
  `secrets/`-Mounts (`compose.production.yaml:136,170,175`). Das Repository
  sichert diese Ablage durch Modus 600
  (`scripts/bootstrap.sh:256`), den Ausschluss aus dem Docker-Build
  (`.dockerignore:2-6`) und die Historienprüfung mit
  `./planer dev secrets:check`
  (`docs/manual/technikhandbuch/codequalitaet-und-workflow.md:102-113`). Ein
  Secret-Store mit zentraler Erstellung, Zugriffskontrolle, Audit, Rotation und
  Zerstörung existiert nicht. [#197](https://github.com/pfarr-tools/pfarrplaner/issues/197)
  und [#300](https://github.com/pfarr-tools/pfarrplaner/issues/300) betreffen
  ausschließlich CI-Secrets in GitHub-Environments.
- **Fachliche Begründung und Restrisiko:** Pfarrplaner wird als selbst
  betriebenes Docker-Projekt ausgeliefert; die Wahl eines Stores, die
  Zugriffsidentitäten und die Rotationsverantwortung hängen von der
  Betreiberinfrastruktur ab und lassen sich nicht im Anwendungsrepository
  festlegen. Ohne verwalteten Store gibt es keine zentrale Auditspur und keine
  erzwungene Rotation; wer Zugriff auf `.env` oder die `secrets/`-Mounts des
  Hosts erhält, kann alle Backend-Geheimnisse lesen. Die genannten
  Teilmaßnahmen verhindern versehentliche Veröffentlichung, ersetzen aber
  keine Geheimnisverwaltung. Die Ausnahme behauptet nicht, dass ein Store in
  der Produktion vorhanden ist.
- **Umgang:** Keine Code-Änderung in diesem Schritt. Die betrieblichen Schritte
  bleiben als optionaler Hinweis in
  [`asvs-operator-todos.md`](asvs-operator-todos.md) dokumentiert. Die Inventur
  wird im Rahmen der Nachführung zu #225 aktualisiert.

## V12.3.1, V12.3.3 — Transportverschlüsselung intern und Mail-Relay

- **Issue:** [#293 — Transportverschlüsselung für interne Dienste und das
  Mail-Relay erzwingen](https://github.com/pfarr-tools/pfarrplaner/issues/293)
- **Entscheidung des Auftraggebers:** Die Transportverschlüsselung innerhalb
  des Docker-Netzes und zum Mail-Relay wird nicht vom Anwendungsrepository
  erzwungen. Das Issue ist mit `wontfix` markiert. Der kommentierte Wortlaut
  ist
  [„This is intentional. Document as ASVS exception."](https://github.com/pfarr-tools/pfarrplaner/issues/293#issuecomment-7456542572)
- **Technische Begründung:** Die Bewertung in
  [`V10-V12-oauth-crypto-transport.md`](asvs-evaluations/V10-V12-oauth-crypto-transport.md)
  weist V12.3.1 und V12.3.3 als Lücken aus. MariaDB, Redis und MinIO laufen
  ohne TLS (`compose.production.yaml:79-108`), der MinIO-Client nutzt HTTP
  (`:118-120`), Soketi ist ohne TLS konfiguriert (`:138-145`), und die
  MySQL-Verbindung hat keine SSL-Optionen
  (`src/config/database.php:76-94`). Caddy leitet per HTTP an Octane weiter
  (`docker/caddy/Caddyfile.production:27-31`,
  `compose.production.yaml:31-35,43`), der Healthcheck nutzt HTTP, und
  `MAIL_RELAY_TLS_LEVEL` steht auf `may` (`.env.example:101,130,177,200,316`).
  `docs/admin/installation-und-migration.md:188-192,202-206` beschreibt die
  TLS-Terminierung außerhalb von Pfarrplaner.
- **Fachliche Begründung und Restrisiko:** Das interne Docker-Netz gilt als
  Vertrauensbereich der Betreiberumgebung; Zertifikate, TLS-Versionen und die
  Zustellungsrichtlinie des Mail-Relays werden dort festgelegt. Die Anwendung
  bietet Konfigurationsmöglichkeiten, kann aber eine Infrastrukturentscheidung
  nicht ersetzen. Ohne interne TLS-Absicherung können Datenbank-, Cache-,
  Objektstore-, Push- und Mail-Verkehr innerhalb des Netzes im Klartext
  laufen; bei `may` kann die SMTP-Zustellung unverschlüsselt erfolgen. Die
  Ausnahme ist keine Aussage darüber, dass die Produktion unverschlüsselt
  betrieben wird oder dass die Kontrollen erfüllt sind.
- **Umgang:** Keine Code-Änderung in diesem Schritt. Die betrieblichen Schritte
  bleiben als optionaler Hinweis in
  [`asvs-operator-todos.md`](asvs-operator-todos.md) dokumentiert. Die Inventur
  wird im Rahmen der Nachführung zu #225 aktualisiert.

## Nachweise und Grenzen

- Bewertungsgrundlagen:
  [`V6-V9-auth-session-authz-tokens.md`](asvs-evaluations/V6-V9-auth-session-authz-tokens.md),
  [`V10-V12-oauth-crypto-transport.md`](asvs-evaluations/V10-V12-oauth-crypto-transport.md),
  [`V2-V5-validation-frontend-api-files.md`](asvs-evaluations/V2-V5-validation-frontend-api-files.md).
- Übergeordnete Nachverfolgung:
  [#225](https://github.com/pfarr-tools/pfarrplaner/issues/225). Betreiberliche
  Maßnahmen: [`asvs-operator-todos.md`](asvs-operator-todos.md).
- Diese Datei enthält keine Zugangsdaten und keine produktiven Host- oder
  Netzwerkadressen. Sie ersetzt keine Risikoentscheidung im Einzelfall und
  keine unabhängige Sicherheitsprüfung. Es wird keine ASVS-Zertifizierung
  behauptet.
