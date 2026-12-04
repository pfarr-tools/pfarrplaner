# Gezielte PHPStan-Strict-Rules Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Gezielte zusätzliche PHPStan-Regeln mit konkretem Fehlervermeidungswert einführen, ohne PHPStan-Level 10 oder die leere Baseline zu verändern.

**Architecture:** `phpstan/phpstan-strict-rules` wird als Entwicklungsabhängigkeit ausgewertet. Die Regeln werden einzeln aktiviert; nur begründete Kandidaten bleiben in `src/phpstan.neon` und laufen über den vorhandenen Docker-Befehl `./planer dev analyse`.

**Tech Stack:** PHP 8.4, PHPStan 2.3.5, Larastan, PHPUnit 12, Composer, Docker.

**Spec:** `docs/superpowers/specs/2026-11-28-phpstan-strict-rules-design.md`

## Global Constraints

- PHPStan-Level 10 und die leere Baseline unverändert beibehalten.
- Neue Findings werden an der Ursache behoben und nicht ignoriert.
- Alle Qualitätswerkzeuge laufen ausschließlich über Docker mit `./planer dev ...`.
- Nur Regeln mit erkennbarem Nutzen übernehmen; `strictRules.allRules` bleibt deaktiviert.
- Keine nicht relevanten Refactorings oder Verhaltensänderungen.

## Review Focus

- Nicht-strikte Array-Suchen können bei `0`, `'0'`, `false` und `null` andere Treffer liefern; jede korrigierte Suche braucht Tests für relevante Grenzwerte.
- `base64_decode()` kann ungültige Eingaben mit `false` beantworten; Aufrufer müssen diesen Fall erhalten und testen.
- Ein expliziter `array_filter()`-Callback muss bisher beabsichtigte Falsy-Werte gleich behandeln; bestehende Filtertests prüfen.
- Rechenoperationen können numerische Strings oder optionale Werte verarbeiten; geänderte Konvertierungen müssen Eingabe und Fehlerpfad absichern.
- `switch`-Fälle können mit Enums, Integern und Strings vermischt sein; Typanpassungen müssen alle tatsächlichen Fälle abdecken.

---

### Task 1: Regelkandidaten evaluieren und tragfähige Regeln aktivieren

**Files:**
- Modify: `src/composer.json`
- Modify: `src/composer.lock`
- Modify: `src/phpstan.neon`
- Modify: konkrete PHP-Implementierungen und Regressionstests, falls Findings Änderungen erfordern
- Modify: `QUALITY.md`

**Interfaces:**
- Consumes: bestehende PHPStan-Level-10-Konfiguration in `src/phpstan.neon` und Composer-Skript `analyse`.
- Produces: ausgewählte `phpstan-strict-rules`-Optionen, die `./planer dev analyse` ohne Findings und ohne Baseline-Erweiterung prüft.

- [ ] **Schritt 1: Ausgangszustand prüfen**

  `./planer dev analyse` ausführen und den Level-10-Erfolg sowie `ignoreErrors: []` in `src/phpstan-baseline.neon` bestätigen.

  Erwartet: Analyse erfolgreich; Baseline leer.

- [ ] **Schritt 2: Strict-Rules-Paket als Entwicklungsabhängigkeit ergänzen**

  `./planer dev composer require --dev phpstan/phpstan-strict-rules` ausführen. Composer muss die Abhängigkeit mit dem installierten PHPStan 2.3.5 auflösen; Lockdateiänderungen bleiben auf die notwendige Paketauflösung beschränkt.

- [ ] **Schritt 3: Kandidaten einzeln auf den Bestand anwenden**

  `rules.neon` in `src/phpstan.neon` einbinden, `strictRules.allRules: false` setzen und jeweils einzeln folgende Optionen prüfen: `strictFunctionCalls`, `strictArrayFilter`, `switchConditionsMatchingType`, `numericOperandsInArithmeticOperators` und `booleansInConditions`.

  Für jeden Kandidaten `./planer dev analyse` ausführen und Findings getrennt erfassen. Kandidaten ohne konkreten Nutzen oder mit unverhältnismäßigen Stiländerungen deaktivieren und die Entscheidung in `QUALITY.md` knapp begründen.

- [ ] **Schritt 4: Findings durch Regressionstests absichern und beheben**

  Für jede fachliche Änderung zuerst einen fokussierten Regressionstest schreiben und ausführen; der Test muss den bisherigen Fehler reproduzieren. Dann den PHP-Code korrigieren und den Test erneut ausführen.

  Erwartet: Jeder relevante Regressionstest schlägt vor der Korrektur fehl und besteht danach; die aktivierten Regeln melden keine unbehandelten Findings.

- [ ] **Schritt 5: Regelset und Qualitätsdokumentation abschließen**

  Nicht ausgewählte Regeloptionen entfernen. In `QUALITY.md` jede aktive Regel mit ihrem Zweck benennen. PHPStan-Level und Baseline unverändert lassen.

- [ ] **Schritt 6: Relevante Prüfungen ausführen**

  `./planer dev analyse`, fokussierte Tests, `./planer dev test --no-browser --no-js`, `./planer dev format:check`, `./planer dev docs:check`, `./planer dev quality` und `git diff --check` ausführen.

  Erwartet: PHPStan, fokussierte Tests, isolierte PHP-Suite, Format-, Dokumentations- und Diff-Prüfungen bestehen. Ein bereits vorhandener ESLint-Fehler im Branch wird als externer Gate-Blocker festgehalten und diesem Issue nicht durch sachfremde Änderungen zugerechnet.

- [ ] **Schritt 7: Änderungen committen und Issue aktualisieren**

  Nur die geprüften Dateien stagen und mit einer deutschen Conventional-Commit-Nachricht committen, die `Fixes #174` sowie `Refs #168` enthält. Im Issue Umsetzung, Commit und Prüfung dokumentieren, Kommentar zurücklesen und #174 nach erfolgreicher Prüfung schließen.
