[//]: # (TOC: 3.3 ADR 003 – Audit-Log und fachliche Historie)

# ADR 003: Audit-Log und fachliche Historie differenzieren

- Status: Angenommen, umgesetzt; Security-Log, Historie, Change Tracking und Archiv getrennt
- Bezug: #323, #347, #349, #252, #273, #274, #289

## Bestand

Im Pfarrplaner existieren heute mehrere historienähnliche Mechanismen mit
unterschiedlichen Zwecken:

| Mechanismus | Zweck | Daten | Aufbewahrung/Zugriff |
| --- | --- | --- | --- |
| `SecurityEventLogger` + Listener/Log-Kanäle | Sicherheitsnachweis (Anmeldung, Kontrolle, CSRF, Admin-Recovery) | pseudonyme Referenzen, feste Codes, kein Freitext | Log-Kanäle gemäß Log-Inventar; Sentry/Daily optional, keine HTTP-Auslieferung |
| `two_factor_recovery_audits` | fachliche Beweiskette administrativer Faktor-Wiederherstellungen | Benutzer-/Akteurbezug, Grund, Zeit | persistente Tabelle, Adminbereich |
| `TracksChangesTrait` (`dataBeforeChanges`, `changed`, `diff`) | Änderungsprotokoll eines Modellvorgangs für Benachrichtigungen/Anzeige | normalisierte Attribut-/Beziehungsdiffs | an den Vorgang gebunden, nicht als dauerhaftes Audit archiviert |
| `calendar_entry_changes` | inkrementelle Kalenderprojektion/Synchronisation | Quelle, UUID, Revision, geänderte Feldnamen, Tombstones | append-only, Pruning nach Aufbewahrungsfenster |
| Soft Delete/`deleted_by`/Papierkorb | fachliche Wiederherstellung und löschbezogene Nachvollziehbarkeit | Datensatz, Löschzeit, Akteur | 30 Tage Papierkorb bzw. modellabhängig |
| Fachliche Statuswerte (z. B. Abwesenheits-Workflow, Opferabrechnung) | Entscheidung und Freigabe | Status, Prüfer:in, Zeit | dauerhaft am Datensatz |

## Entscheidung

Die Begriffe werden getrennt und nicht als ein Universal-Log vermischt:

- **Security Audit:** ausschließlich sicherheitsrelevante Ereignisse mit
  pseudonymisierten Referenzen und festem Katalog; keine personenbezogenen
  Free-Texte, keine fachlichen Feldwerte. Zugriff nur über Log-/Monitoring-
  Betreiber, nicht über Anwendungsoberflächen.
- **Fachliche Historie:** nachvollziehbare fachliche Entscheidungen
  (Freigabe, Absage, Korrektur, Wiederherstellung) mit Akteur, Zeit, Grund und
  Bezug zum Datensatz. Sie wird in fachlichen Tabellen/Modellen geführt und
  über Policies geschützt.
- **Change Tracking:** kurzlebige Diff-Erfassung für Benachrichtigungen,
  Realtime-Invalidierung und Kalender-Neuprojektion; keine Aufbewahrungsquelle
  für Auditzwecke.
- **Projektionshistorie:** `calendar_entry_changes` ist ein technischer,
  rekonstruierbarer Stream mit Tombstones und eigenem Pruning; sie ersetzt
  keine fachliche Historie.

## Migrationsplan

1. Bestehende Nutzungen von `TracksChangesTrait` inventarisieren und klar
   dokumentieren, welche Listener die Diffs nur kurzfristig konsumieren.
2. Für neue fachliche Workflows (zuerst Abwesenheits-/Opferabrechnungsfälle)
   ein einheitliches fachliches Historienmodell mit `actor_id`, `decided_at`,
   `decision`, `reason` und `subject`-Bezug einführen, ohne bestehende
   Feldspalten zu duplizieren.
3. Security-Log-Katalog und Aufbewahrung unverändert beibehalten; neue
   sicherheitsrelevante Ereignisse nur mit pseudonymen Codes ergänzen.
4. Kalender-Änderungshistorie weiterhin getrennt halten und mit
   `calendar:sync:prune` bereinigen; keine fachlichen Langzeitdaten darin
   speichern.
5. Regressionstests: bestehende `SecurityLoggingFeatureTest`-Fälle bleiben
   Pflicht; neue Historienmodelle erhalten Zugriffs-, Lösch- und
   Aufbewahrungstests.

## Umsetzungsstand

- `DomainHistoryService` validiert Subjekttyp, Subjektkennung und Entscheidung
  und protokolliert Akteur, Vorher-/Nachherzustand, Grund, strukturierten
  Kontext und Zeitpunkt in `domain_history_entries`. Die Einträge sind über
  das Modell unveränderlich und werden ausschließlich über
  `history:prune`/`pruneExpired()` bereinigt; die Frist steuert
  `DOMAIN_HISTORY_RETENTION_DAYS` (Standard 90 Tage).
- `DomainHistoryPolicy` schützt den lesenden Zugriff anhand des jeweiligen
  Fachobjekts (Abwesenheit, Opferabrechnung, Gottesdienst) bzw. eigener
  Entscheidungen; eine globale Auflistung bleibt verweigert.
- Abwesenheitsstatus, Abwesenheitsübergänge und opferabrechnungsbezogene
  Korrekturen schreiben ihre fachlichen Entscheidungen in die Historie;
  Security-Log, `TracksChangesTrait`, Kalenderprojektionshistorie und
  Papierkorb bleiben davon getrennt.
- Das Dokumentenarchiv mit unveränderlichen Artefakten und Prüfsummen ist in
  ADR 007 beschrieben und ergänzt die Historie um archivierte Ergebnisse, ohne
  Historieneinträge damit zu vermischen.

## Konsequenzen

Sicherheitsforensik, fachliche Nachvollziehbarkeit und technische
Synchronisation bleiben getrennt prüf- und löschbar. Eine spätere
Datenschutz-Auskunft kann fachliche Historie gezielt adressieren, ohne
Security-Logs offenzulegen.
