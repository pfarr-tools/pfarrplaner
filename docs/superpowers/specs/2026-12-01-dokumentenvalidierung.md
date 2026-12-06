# Dokumentenvalidierung für generierte Exporte

## Absicht

Issue #168 Abschnitt 7 fordert, dass technische und inhaltliche Korrektheit
generierter DOCX-, XLSX-, PPTX-, PDF- und ICS-Dateien automatisiert geprüft
werden. Bestehend sind bereits die ZIP-/Inhaltsprüfung in
`GeneratedDocumentValidationUnitTest`, der `qpdf --check`-Lauf in
`GeneratedPdfDocumentValidationFeatureTest` und der zentrale Befehl
`./planer dev documents:check`. Diese Spec ergänzt die offenen Punkte mit
einem In-Repo-Prüfer, echten Exporten in den Tests und klar dokumentierten
Grenzen.

## Ziele

- Alle von Pfarrplaner erzeugten Office-Pakete mit einem nachvollziehbaren,
  locally ausführbaren Prüfer auf strukturelle Fehler prüfen.
- Bekannte Reparaturauslöser von PowerPoint-Dateien mit automatischen
  Äquivalenten abdecken.
- ICS-Exporte auf eindeutige Zeitangaben und gültige Wiederholungsregeln
  prüfen.
- Visuelle Regressionen ausgewählter PDF-Dokumente gegen eine Referenz
  erkennen und die Baseline nachvollziehbar aktualisieren.
- Fachinhalt statt nur Platzhalter in den Tests prüfen.

## Nicht-Ziele

- Keine vollständige ECMA-376-XSD-Zertifizierung und keine Bestätigung, dass
  Microsoft Word, Excel oder PowerPoint ein Dokument ohne jeden Hinweis
  öffnet.
- Kein Ersatz für den manuellen Öffnungstest in Microsoft PowerPoint.
- Keine Änderung an bestehenden ICS-Templates, an `QUALITY.md`, am `planer`
  oder an CI-Workflows; nötige zentrale Verdrahtung wird im Report benannt.
- Keine erfundenen Referenz-Hashes; die PDF-Baseline wird in der Docker-
  Umgebung erzeugt.

## Umsetzung

### OpenXML-Konformitätsprüfer

`src/app/Support/OpenXmlConformanceValidator.php` liefert
`validate(string $path, ?string $packageType = null): array<string>` mit
lesbaren Befunden; eine leere Liste bedeutet „kein Befund“. `src/scripts/check-openxml.php`
macht denselben Prüfer auf der Kommandozeile verfügbar (`--dir=` und `--type=`
werden unterstützt).

Geprüft wird:

1. Das Archiv ist als ZIP lesbar und enthält Pflichtbestandteile:
   `[Content_Types].xml`, `_rels/.rels`, je nach Typ `word/document.xml`,
   `xl/workbook.xml` plus mindestens ein Arbeitsblatt oder
   `ppt/presentation.xml`. `[Content_Types].xml` muss der erste Part im Archiv
   sein; PowerPoint meldet bei abweichender Reihenfolge Reparaturbedarf.
2. **Alle** XML-Parts einschließlich `.rels` werden mit `DOMDocument` und
   `libxml_use_internal_errors()` geparst; LibXML-Meldungen werden mit
   Partname und Zeilennummer übernommen. `LIBXML_NONET` verhindert das Laden
   externer Entitäten.
3. `[Content_Types].xml` wird geparst. `Default`-Elemente dürfen kein leeres
   `Extension` haben, `Override`-Elemente keinen leeren oder relativen
   `PartName`. Jeder Part ohne Override braucht einen passenden Default für
   seine Endung; Overrides dürfen nicht auf fehlende Parts zeigen.
4. Jede nicht-externe Relationship braucht eine nichtleere `Id`, einen
   nichtleeren `Type` und ein `Target`, das nach Auflösung relativ zur
   `.rels`-Datei als Part im Archiv existiert. Absolute Ziele, `../`,
   Prozentkodierung und `TargetMode="External"` sind berücksichtigt; Ids
   müssen innerhalb einer `.rels`-Datei eindeutig sein.
5. Eingebettete Medien unter `ppt/media`, `word/media` und `xl/media` werden
   per `finfo` erkannt; die Dateiendung muss zum tatsächlichen MIME-Typ
   passen (bekannte Bildformate). Unbekannte Formate werden nicht geraten.
6. Ein `ppt/vbaProject.bin` braucht einen VBA-Content-Type und eine
   VBA-Relationship; eine VBA-Relationship ohne Makro-Part wird gemeldet.

**Ehrlicher Prüfumfang:** Das ist eine pragmatische Konformitätsprüfung für
die erzeugten Artefakte, keine ECMA-376-XSD-Zertifizierung. Nicht geprüft
werden Schema-Validierung einzelner Markup-Elemente, Versionsspezifika der
Office-Namespaces, Style- und Layout-Semantik, Zip-Kompressionseinstellungen,
digitale Signaturen und die tatsächliche Darstellung in Microsoft Office.
Ein bestandener Lauf bedeutet: Die erzeugten Pakete sind intern konsistent
und enthalten keine der bekannten strukturellen Fehlerquellen.

Verdrahtet ist der Prüfer in `src/tests/Unit/Quality/OpenXmlConformanceValidatorTest.php`
mit echten, zur Laufzeit erzeugten DOCX-, XLSX- und PPTX-Dateien sowie
synthetischen Fehlerfällen. `src/tests/Unit/PowerPointUnitTest.php` und
`src/tests/Feature/SongPPTLiturgySheetFeatureTest.php` prüfen echte,
über die Produktionslogik reparierte PPTX-Exporte.

### PowerPoint-Reparaturauslöser

Folgende Auslöser sind automatisch abgedeckt: fehlende oder falsche
Bildendungen (Erkennung der Bytes und Abgleich mit Endung und Content-Type),
fehlende Relationship-Ziele und doppelte Ids, unvollständige Content-Types
und leere `Extension`-Attribute, nicht wohlgeformtes XML sowie fehlende oder
unvollständige Makro-Parts. Ergänzend wird die OPC-Reihenfolge geprüft: Das
Neuschreiben von XML-Parts mit `ZipArchive` hängt `[Content_Types].xml` sonst
ans Archivende, wodurch PowerPoint Bilder nicht mehr auflösen kann. Die
Paket-Fixes schreiben den Content-Types-Stream deshalb wieder an die erste
Position. `test_image_type_fix_produces_conform_presentation` zeigt den Fehler
vor dem Fix und den bestandenen Prüfer danach.

Ein **manueller Öffnungstest in Microsoft PowerPoint ist nicht automatisierbar**:
PowerPoint ist nicht Teil der PHP-/Docker-Umgebung, die Reparaturlogik ist
proprietär und ein „Reparaturdialog“ ist kein maschinell auslesbares Ergebnis.
Die automatischen Äquivalente sind der Innensicht-Prüfer des Pakets,
`unzip -t` beziehungsweise das Öffnen als `ZipArchive`, `xmllint`-äquivalente
LibXML-Prüfung, der `qpdf --check` für PDF-Exporte und der optionale
LibreOffice-Konvertierungslauf (siehe `2026-12-01-libreoffice-evaluation.md`).

### ICS-Validierung

`src/app/Support/IcsValidator.php` prüft eine ICS-Datei auf:

- vollständige `BEGIN:`/`END:`-Paare, `VERSION:2.0`, `PRODID`, `UID`,
  `DTSTAMP`, `DTSTART` und `DTEND` je `VEVENT`,
- UTC-Zeitangaben mit abschließendem `Z` oder `TZID` mit zugehöriger
  `VTIMEZONE` inklusive `STANDARD`/`DAYLIGHT`; reine Lokalzeiten ohne Zonen-
  angabe werden zurückgewiesen; `VALUE=DATE` bleibt für Ganztagstermine
  zulässig,
- syntaktische Gültigkeit von `RRULE` (FREQ, COUNT, INTERVAL, UNTIL, BYDAY,
  WKST und numerische BY\*-Teile mit Wertebereichen; COUNT und UNTIL
  schließen sich aus) sowie `EXDATE`/`RDATE` mit gültigen Daten und
  vorhandenen Zeitzonen,
- gefaltete Content-Lines werden vor der Prüfung korrekt aufgelöst.

Auch hier gilt: pragmatische Prüfung der erzeugten Exporte, keine vollständige
RFC-5545-Zertifizierung (keine Alarm-DTD, keine Anhänge, keine semantische
Auswertung mehrerer Regeln). Die echten Exporte werden in
`ICalFeatureTest` geprüft, syntaktische Sonderfälle in `IcsTextUnitTest`.
Die bestehenden Templates bleiben unverändert.

### Visuelle PDF-Regression

`GeneratedPdfVisualRegressionFeatureTest` rendert einen ausgewählten Report,
normalisiert das PDF mit `qpdf --qdf --object-streams=disable`, entfernt
flüchtige Metadatenzeilen (`CreationDate`, `ModDate`, `ID`, `Producer`,
`Creator`) und vergleicht den SHA-256 mit
`src/tests/Fixtures/visual-regression/bulletin-bl.sha256`. Ohne Baseline wird
der Test übersprungen; mit `PFARRPLANER_UPDATE_PDF_BASELINE=1` schreibt er die
Datei. Die genaue Vorgehensweise steht in der `README.md` im Fixture-
Verzeichnis. Die Baseline ist an die Chromium- und qpdf-Version des Docker-
Images gebunden und wird bei einer Toolchain-Änderung bewusst neu erzeugt.

### Fachliche Korrektheit

`GeneratedDocumentValidationUnitTest` und der Konformitätstest prüfen echte
Termintitel, Datum und Uhrzeit in `Europe/Berlin`, Ort und Gemeindename in
DOCX-, XLSX- und PPTX-Parts. `GeneratedPdfDocumentValidationFeatureTest`
verwendet ein echtes `Service`-Modell und prüft Datum im Format `d.m.Y`
(Europe/Berlin), Opferzweck, Betrag und Zählerinnen im gerenderten HTML und
anschließend die PDF-Struktur mit `qpdf --check`.

## Zentrale Verdrahtung (außerhalb dieses Änderungsumfangs)

- `./planer dev documents:check` sollte die neuen Testdateien
  `tests/Unit/Quality/OpenXmlConformanceValidatorTest.php`,
  `tests/Feature/GeneratedPdfVisualRegressionFeatureTest.php`,
  `tests/Feature/SongPPTLiturgySheetFeatureTest.php`,
  `tests/Unit/PowerPointUnitTest.php`, `tests/Feature/ICalFeatureTest.php`
  und `tests/Unit/IcsTextUnitTest.php` zusätzlich ausführen.
- `PFARRPLANER_UPDATE_PDF_BASELINE` muss durch `run_dev test` in den
  App-Container weitergereicht werden, damit die Baseline im Docker-Container
  erzeugt werden kann.
- Optional: `src/scripts/check-openxml.php` in `documents:check` mit den
  erzeugten Artefakten aufrufen. Das Skript ist bewusst nicht implizit an
  `storage/app` gebunden, damit keine Nutzerdateien geprüft werden.
- Das optionale Skript `scripts/documents-validate.sh` gehört nicht in die CI.

## Prüfung und Abnahme

- `php -l` für alle neuen und geänderten PHP-Dateien.
- `bash -n scripts/documents-validate.sh`.
- `git diff --check`.
- Zentral: `./planer dev documents:check` und die reguläre PHPUnit-Suite
  grün; Baseline für die visuelle PDF-Regression einmalig erzeugt und
  eingecheckt.
