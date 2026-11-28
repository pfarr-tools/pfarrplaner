# Gezielte zusätzliche PHPStan-Regeln

## Absicht

Pfarrplaner verwendet PHPStan 2.3.5 mit Larastan auf Level 10. Die Baseline ist
leer. Issue #174 soll zusätzliche, nützliche Prüfungen einführen, ohne neue
Verstöße zu verstecken oder das bestehende Projekt pauschal einem stark
meinungsgeprägten Regelsatz zu unterwerfen.

## Ziele

- Einige zusätzliche Regeln mit klar erkennbarem Nutzen für Laufzeitsicherheit
  und Typsicherheit dauerhaft in `./planer dev analyse` aufnehmen.
- Jede neu erkannte Stelle an der Ursache beheben und nötige Regressionstests
  ergänzen.
- PHPStan-Level 10 und die leere Baseline unverändert beibehalten.
- Aktivierte und bewusst verworfene Regelkandidaten in `QUALITY.md`
  nachvollziehbar festhalten.

## Nicht-Ziele

- Alle Regeln von `phpstan-strict-rules` ungeprüft aktivieren.
- PHPStan-Level, Analysepfade oder vorhandene Baseline-Einträge ändern.
- Bestehenden Code mechanisch an Stilvorgaben anpassen, die keinen konkreten
  Fehler vermeiden.
- Eine eigene PHPStan-Regelsammlung oder ein allgemeines Refactoring beginnen.

## Betrachtete Ansätze

1. **Alle Regeln des Strict-Rules-Pakets aktivieren.** Das bietet den größten
   Prüfungsumfang in einem Schritt, bringt aber auch bewusste Stilverbote wie
   für `empty()`, lockere Vergleiche und Kurz-Ternaries mit. Das kann große,
   fachlich nicht notwendige Änderungen auslösen.
2. **Einzelne Regeln des Pakets auswählen.** Kandidaten werden einzeln auf den
   Bestand angewendet. Übernommen werden nur Regeln, die ein konkretes
   Fehlerrisiko reduzieren; alle dadurch neuen Findings werden behoben. Dieser
   Ansatz wurde ausgewählt, weil er die Analyse schrittweise erweitert und
   unnötige Verhaltensänderungen vermeidet.
3. **Eigene Pfarrplaner-Regeln schreiben.** Das könnte projektspezifische
   Invarianten ausdrücken, erfordert aber eigene AST-Regeln, Tests und
   Wartung. Das ist für diesen Einstiegsschritt zu groß.

## Vorgesehene Umsetzung

Das Paket `phpstan/phpstan-strict-rules` ist derzeit nicht installiert. Nach
Freigabe des Entwurfs wird es als Entwicklungsabhängigkeit ergänzt und seine
Regeln einzeln geprüft. Zunächst werden diese Kandidaten untersucht:

- strikte Flags bei sicherheitsrelevanten Funktionsaufrufen (`in_array`,
  `array_search`, `array_keys`, `base64_decode`),
- explizite Callbacks für `array_filter`,
- übereinstimmende Typen in `switch`-Bedingungen,
- numerische Operanden für Rechenoperationen,
- boolesche Werte in Bedingungen.

Die Paketoption `strictRules.allRules` bleibt deaktiviert. Eine Regel wird nur
aktiviert, wenn ihre Findings gesichtet, ihr Nutzen bestätigt und alle
betroffenen Stellen korrigiert werden können. Stilregeln wie das generelle
Verbot von `empty()`, lockeren Vergleichen oder Kurz-Ternaries werden nur dann
berücksichtigt, wenn eine konkrete Fehlerklasse und ein angemessener
Änderungsumfang belegt sind. Gibt es keine geeignete Regel, wird das vor einer
Konfigurationsänderung im Issue dokumentiert.

## Betroffene Bereiche

- `src/composer.json` und `src/composer.lock`: Entwicklungsabhängigkeit,
  sofern die Prüfung den Paketansatz bestätigt.
- `src/phpstan.neon`: gezielte Aktivierung ausgewählter Regeln.
- konkret betroffene PHP-Dateien und fokussierte Tests: Korrekturen der
  Findings und Schutz des beobachteten Verhaltens.
- `QUALITY.md`: dokumentierte aktive Regeln und deren Ziel.

## Prüfung und Abnahme

- `./planer dev analyse` läuft mit Level 10 und leerer Baseline fehlerfrei.
- Jede übernommene Regel ist durch die PHPStan-Konfiguration aktiv und in
  `QUALITY.md` benannt.
- Neue Findings werden behoben; keine Baseline- oder Ignore-Erweiterung.
- Geänderte Fachlogik ist mit relevanten Regressionstests abgesichert.
- Formatprüfung, Dokumentationsprüfung, relevante PHP-Tests und
  `git diff --check` sind erfolgreich.
