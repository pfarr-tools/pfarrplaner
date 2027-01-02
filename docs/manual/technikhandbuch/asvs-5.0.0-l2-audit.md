[//]: # (TOC: 7.1. OWASP ASVS 5.0.0)

# OWASP ASVS 5.0.0: Level-2-Prüfliste

Pfarrplaner verwendet OWASP ASVS als versionierte Grundlage für eine systematische Prüfung der Anwendungssicherheit. Für die Anwendung wird Level 2 als projektspezifisches Zielprofil gewählt, weil Pfarrplaner personenbezogene und andere schützenswerte Daten verarbeitet. Level 2 umfasst die Anforderungen aus Level 1 und Level 2.

Diese Auswahl ist eine interne Risikoeinschätzung. Sie ist weder eine unabhängige Prüfung noch eine Konformitäts- oder Zertifizierungsaussage.

## Stand und Umfang

- Standard: [OWASP ASVS 5.0.0](https://github.com/OWASP/ASVS/tree/v5.0.0), offizieller CSV-Export unter `5.0/docs_en/OWASP_Application_Security_Verification_Standard_5.0.0_en.csv`.
- Prüfumfang: alle 253 Anforderungen, die der offiziellen Quelle Level 1 oder 2 zuordnet, einschließlich Weboberfläche und API. Betriebs- und Deployment-Anforderungen werden einbezogen, soweit sie die Sicherheitskontrollen der Anwendung betreffen.
- Inventur erstellt am: 2026-12-01, systematisch bewertet am 2026-12-02.
- Matrix: [`asvs-5.0.0-l2-checkliste.csv`](asvs-5.0.0-l2-checkliste.csv).
- Kapitelweise Bewertungen mit Belegen: [`docs/security/asvs-evaluations/`](../../security/asvs-evaluations/).
- Stand der Matrix: 253 Anforderungen bewertet, davon 120 `erfüllt`, 128 `geprüft`, 5 `lücke` und 0 `offen`; Anwendbarkeit: 196 `anwendbar`, 53 `nicht anwendbar` und 4 `zu prüfen`. Bestätigte Lücken haben eigene Folge-Issues; die vier extern nicht bewertbaren TLS-Anforderungen sind mit Prüfauftrag #299 dokumentiert.
- Umsetzung der Bewertung: [GitHub-Issue #225](https://github.com/pfarr-tools/pfarrplaner/issues/225).

OWASP veröffentlicht ASVS unter CC BY-SA 4.0. Die Matrix übernimmt nur IDs, Level und Kapitel-/Abschnittsbezeichnungen, keine Anforderungstexte. Quelle ist der fest versionierte OWASP-Tag `v5.0.0`; die offizielle Projektseite nennt 5.0.0 als stabile Ausgabe und das GitHub-Repository als maßgebliche Quelle.

## Statusbegriffe

| Feld | Bedeutung |
| --- | --- |
| `applicability=zu prüfen` / `anwendbar` / `nicht anwendbar` | Die Anwendbarkeit ist offen, bestätigt oder technisch begründet ausgeschlossen. |
| `review_status=offen` / `geprüft` / `lücke` / `erfüllt` | Der Review steht aus, die Nichtanwendbarkeit ist begründet, eine Lücke ist bestätigt oder die Anforderung ist für den geprüften Umfang belegt. |
| `evidence` | Konkrete Dateien, Tests, Konfigurationen oder Prüfergebnisse belegen Status und Umfang. Leere Werte sind kein Erfüllungsnachweis. |
| `gap_issue` | Issue zur Bewertung und Nachverfolgung; bestätigte Implementierungslücken erhalten daraus konkrete Folge-Issues. |

Ungeprüfte Einträge werden nicht als erfüllt oder nicht anwendbar interpretiert. Ein Status darf erst nach Prüfung mit einem konkreten, reproduzierbaren Beleg geändert werden. Nicht anwendbare Anforderungen brauchen eine technische Begründung. Gaps brauchen eine Beschreibung der Auswirkung, Priorität und ein eigenes Issue, sobald sie bestätigt sind.

## Aktualisierung

Vor einem größeren Sicherheitsrelease und nach wesentlichen Änderungen an Authentifizierung, Sitzungen, Berechtigungen, APIs, Dateiverarbeitung oder Infrastruktur wird die Matrix erneut geprüft. Bei einem ASVS-Update wird die neue Anforderungsliste in einem eigenen Änderungsschritt übernommen; Versionswechsel dürfen IDs und Nachweise nicht stillschweigend vermischen.

Die bewertete Bestandsaufnahme und ihre Folge-Issues sind in [#225](https://github.com/pfarr-tools/pfarrplaner/issues/225) nachverfolgt; neue Abweichungen werden dort ergänzt. Der allgemeine Sicherheitsaudit und konkrete vorhandene Kontrollen stehen im [Sicherheitsaudit](sicherheitsaudit.md).
