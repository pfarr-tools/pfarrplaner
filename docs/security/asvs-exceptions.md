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
