# Evaluation: Werkzeuge für Komplexität und Codeduplikation

Datum: 1. Dezember 2026
Grundlage: Issue #168, Abschnitt 9 „Wartbarkeit und Codekomplexität“

## Ziel und Randbedingungen

Die Metriken aus Abschnitt 9 des Tracking-Issues sollen nachvollziehbar erfasst
und als Review-Hinweise nutzbar sein. Sie verstärken weder bestehende Gates
noch führen sie neue blockierende Prüfungen ein. Es werden keine Ignore-Regeln,
Baselines oder Tests abgeschwächt. Die vorhandenen weichen Richtwerte in
`AGENTS.md` bleiben maßgeblich; neue Werte stehen in derselben Größenordnung.

## PHPMD und vergleichbare Werkzeuge zur Komplexitätsanalyse (BOX 27)

| Kandidat | Stärken | Grenzen im Pfarrplaner | Entscheidung |
| --- | --- | --- | --- |
| PHPMD (PHP Mess Detector) | Etablierte Regelsätze für zyklomatische und NPath-Komplexität, lange Methoden, viele Parameter sowie Klassen mit vielen Methoden; Ausgaben als Text oder XML. | Bringt ein eigenes Regel- und Schwellenwertmodell mit, das sich mit den bereits verbindlichen PHPStan-Strict-Rules, Pint und dem vorhandenen Komplexitätsskript überschneidet. Die NPath-Formeln weichen in Detailfragen (Schleifen, `switch`, `catch`) von der hier gewählten, explizit dokumentierten Zählweise ab. Für Laravel-spezifische Konstrukte wären zusätzliche Ausnahmen nötig. | Nicht als neues Gate eingeführt. Die benötigten Werte werden im vorhandenen, direkt testbaren Analysator berechnet. |
| PHP_CodeSniffer mit Complexity-, CyclomaticComplexity- und NPathComplexity-Sniffs | Feinkörnige, pro Datei konfigurierbare Metriken und ein großes Ökosystem. | Deckt vor allem Syntax- und Stilregeln ab; die Metrik-Sniffs würden neben PHPStan, Pint und dem eigenen Skript eine dritte Konfigurationsebene erzeugen. | Kein zusätzlicher Einsatz. |
| PHPStan/Larastan mit Strict-Rules und Shipmonk-Rules | Bereits auf Level 10 mit leerer Baseline verbindlich; findet strukturelle und typbezogene Probleme zuverlässig. | Misst keine NPath-Pfadzahl und keine Anzahl öffentlicher Methoden oder Klassenimports. | Bleibt das verbindliche Analyse-Gate; die weichen Metriken ergänzen es. |
| PHP_Depend / Madeline2 | Klassische NPath- und Kopplungsmetriken auf Basis eines eigenen Dependency-Modells. | Eigenes Parsermodell, zusätzliche Abhängigkeit und kein direkter Anschluss an die bestehenden Unit-Tests. | Nicht eingeführt. |

**Entscheidung:** Es wird kein neues Analysepaket als Pflichtgate aufgenommen.
`App\Support\CodeComplexityAnalyzer` ist bereits Bestandteil des Repositories,
wird über `composer complexity:check` ausgeführt und ist mit Unit-Tests
abgesichert. Die Erweiterung um NPath und Klassenmetriken hält die Auswertung
deterministisch, ohne neue Abhängigkeit, ohne Baseline und ohne neue
Unterdrückungsregeln. PHPMD bleibt eine dokumentierte Alternative, falls sich
später ein eigenständiges, fachlich begründetes Metrik-Gate abzeichnen sollte.

## NPath-Komplexität (BOX 28)

Die NPath-Komplexität zählt die möglichen Ausführungspfade einer Deklaration.
Die Implementierung folgt einer expliziten, in `CodeComplexityAnalyzer`
dokumentierten Regelmenge:

- Aufeinanderfolgende Anweisungen multiplizieren ihre Pfadzahl.
- `if`, `switch`, `match`, `try`/`catch` und Kurzschlussoperatoren addieren die
  Pfadzahl ihrer Alternativen; fehlt bei `switch`/`match` ein Default-Zweig,
  zählt ein weiterer Pfad.
- Schleifen addieren Bedingung, Körper und einen Pfad ohne Iteration.
- Verschachtelte Funktionsdeklarationen zählen nicht zur umgebenden Funktion.
- Die Zählung ist bei einer Million Pfade gesättigt. Damit sind Überläufe
  ausgeschlossen und auch stark verzweigte Deklarationen liefern eine
  nachvollziehbare, endliche Zahl.

Der weiche Richtwert liegt bei **200 Pfaden**. Er wird zusammen mit der
zyklomatischen Komplexität (Richtwert 10) als nicht-blockierender Hinweis
ausgegeben. Ein Wert über dem Richtwert ist ein Review-Anlass, kein
automatisierter Umbau. Die Unit-Tests prüfen exakte Werte für Sequenzen,
Schleifen, `switch`, `try`/`catch`, Ternaries und die Sättigung.

## Klassen mit vielen Verantwortlichkeiten oder Abhängigkeiten (BOX 30)

Ergänzend zu Zeilen und zyklomatischer Komplexität meldet der Analysator je
Klasse:

- die Anzahl der direkt deklarierten öffentlichen Methoden (Richtwert **20**),
- die Anzahl der Klassenimports der Datei (Richtwert **15**).

Imports sind in PHP dateibezogen; alle in einer Datei deklarierten Klassen
erhalten deshalb denselben Importwert. `use function` und `use const` zählen
nicht als Klassenimports, gruppierte `use`-Anweisungen zählen pro importierter
Klasse. Geerbte Methoden und Methoden verschachtelter Klassen werden nicht
mitgezählt. Beide Richtwerte sind Review-Hinweise: Eine Klasse mit vielen
öffentlichen Methoden ist nicht automatisch falsch, sondern ein Anlass, die
Abgrenzung von Verantwortlichkeiten zu prüfen.

## Codeduplikation mit jscpd oder vergleichbarem Werkzeug (BOX 31)

| Kandidat | Stärken | Grenzen | Entscheidung |
| --- | --- | --- | --- |
| jscpd | Sprachübergreifend, konfigurierbare Mindestlänge, HTML-/JSON-Reports, Normalisierung von Tokenarten. | Node-basiert; würde eine weitere npm-Abhängigkeit, Konfigurationsdatei und CI-Einbindung neben dem PHP-Analysator bedeuten. Die mitgelieferten Normalisierungen sind nicht ohne eigene Kalibrierung mit den PHP-Qualitätsregeln vergleichbar. | Evaluation dokumentiert, kein zusätzliches Paket aufgenommen. |
| PMD Copy/Paste Detector (CPD) | Bewährt, tokenbasierend, mehrere Sprachen. | Java-Laufzeit und eigene Konfiguration; keine vorhandene Docker-Basis im Projekt. | Nicht eingeführt. |
| Eigener PHP-Token-Detektor | Nutzt `token_get_all` aus der PHP-Standardbibliothek, ist deterministisch und lässt sich mit PHPUnit direkt prüfen; keine neue Abhängigkeit. | Meldet Rohduplikate, keine Prozentquote; keine Erkennung semantischer Umformulierungen. | Umgesetzt als `App\Support\CodeDuplicationDetector` mit `composer duplication:check`. |

Der Detektor verwirft Leerzeichen, Kommentare und PHP-Tags und normalisiert
Variablennamen, Zeichenketten und Zahlen. Damit werden strukturell gleiche
Blöcke auch bei anderen Namen und Werten gefunden. Dateien werden nach Pfad
sortiert; pro Sequenz wird der früheste Fund je Datei bis zum längsten
gemeinsamen Lauf erweitert und nur der Anfang eines Laufes gemeldet. Ab
**8 normalisierten Token** dateiübergreifend erscheint ein nicht-blockierender
Hinweis mit Datei, Zeile und Länge. Das aus Issue #168 langfristig genannte Ziel
von höchstens 3 % Codeduplikation bleibt offen: Der Detektor liefert bewusst
keine Prozentquote, sondern gezielte Fundstellen.

## Konkret reduzierte Duplikation (BOX 32)

Die Methoden `parseDate()` und `parseDateTime()` waren in
`NormalizesBaptismData`, `NormalizesWeddingData` und
`NormalizesFuneralData` dreifach nahezu identisch implementiert. Sie sind nun
in `App\Traits\ParsesGermanDatesTrait` zusammengefasst; die drei
Normalisierungs-Traits nutzen diesen Trait. Der einzige textuelle Unterschied
war `empty($value)` gegenüber `! (bool) $value`, was in PHP für alle Werte
dieselbe Wahrheitsprüfung ist. Die gemeinsame Fassung übernimmt die Variante
der beiden Tauf-/Trauungs-Traits. Formate, Zeitzonen (`Europe/Berlin` → UTC),
Durchreichung vorhandener `Carbon`-Instanzen und Nullverhalten bleiben
unverändert und sind durch `ParsesGermanDatesTraitUnitTest` abgesichert.
Historische Migrationsdateien wurden nicht angefasst.

## Rector-Evaluation (BOX 33)

Rector bietet regelbasierte, automatisierte Modernisierung und Vereinheitlichung
von PHP-Code, einschließlich Laravel- und PHP-Version-Rulesets, und kann
Änderungen vorab als Dry-Run anzeigen. Das ist fachlich nützlich, würde aber im
aktuellen Stand mehr Risiko als Nutzen bringen:

- Ein flächiger Lauf erzeugt große Diffs, die fachliche Reviews erschweren und
  die getrennt nachvollziehbaren Qualitätsänderungen aus Issue #168 vermischen.
- Die Umstellung auf neuere Sprach- oder Framework-Konstrukte verändert
  Gewohnheiten im Projekt, die derzeit bewusst beibehalten werden (etwa
  Legacy-Accessors und die bestehende Laravel-Struktur).
- PHPStan auf Level 10, Pint und die Architekturtests erzwingen bereits die
  verbindlichen Regeln; Rector würde diese nicht ersetzen, sondern ergänzen.
- Ohne abgestimmte Rule-Auswahl drohen automatische Umbauten in fachkritischer
  Logik; ein Dry-Run muss daher zuerst in einem eigenen Issue ausgewertet
  werden.

**Entscheidung:** Rector wird aktuell nicht als Composer-Abhängigkeit oder
verbindlicher Qualitätsbefehl eingeführt. Eine spätere, eng begrenzte
Dry-Run-Evaluation ist in einem eigenen Issue denkbar; jede Übernahme von
Rector-Änderungen erfordert ein fachliches Review und die üblichen Tests.
Automatisierte Migrationen werden ohne ausdrückliche Freigabe nicht durchgeführt.

## Geltende Richtwerte

| Metrik | Richtwert | Art |
| --- | ---: | --- |
| Zeilen je Funktion | 50 | Review-Hinweis |
| Zeilen je Klasse beziehungsweise Komponente | 400 | Review-Hinweis |
| Parameter je Funktion | 5 | Review-Hinweis |
| Verschachtelungstiefe | 3 | Review-Hinweis |
| Zyklomatische Komplexität | 10 | Review-Hinweis |
| NPath-Komplexität | 200 | Review-Hinweis |
| Öffentliche Methoden je Klasse | 20 | Review-Hinweis |
| Klassenimports je Datei | 15 | Review-Hinweis |
| Duplizierte Token dateiübergreifend | ab 8 | Review-Hinweis |

Keiner dieser Werte ist ein blockierendes Gate. Eine rein mechanische
Optimierung von Kennzahlen auf Kosten der Verständlichkeit ist unzulässig.
