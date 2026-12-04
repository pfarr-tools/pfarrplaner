# Evaluation: Open XML SDK Validator

## Absicht

Issue #168 Abschnitt 7 nennt die Prüfung generierter Office-Dokumente auf
Open-XML-Konformität. Naheliegend ist der Microsoft Open XML SDK Validator,
der Pakete gegen die ECMA-376-Schemas prüft. Diese Spec dokumentiert die
Entscheidung, ihn **nicht** in den Pfarrplaner aufzunehmen, und welche
Prüfung stattdessen verbindlich ist.

## Anforderung

- Geprüft werden sollen die von PHPWord, PhpSpreadsheet und PHPPresentation
  erzeugten DOCX-, XLSX- und PPTX-Pakete.
- Die Prüfung muss in der PHP-/Docker-Umgebung reproduzierbar sein, ohne
  zusätzliche Installationen auf dem Hostsystem.
- Neue Abhängigkeiten müssen einen nachvollziehbaren Mehrwert bieten;
  Qualitätsgates dürfen nicht abgeschwächt werden.

## Betrachtete Ansätze

### 1. Microsoft Open XML SDK Validator (`OpenXmlValidator`)

Der Validator bietet die vollständigste Schema-Prüfung gegen ECMA-376 und ist
damit fachlich der strengste Ansatz. Er setzt jedoch zwingend .NET voraus.
Die Pfarrplaner-App ist eine PHP-8.4-/Laravel-Anwendung in einem
Debian-basierten Docker-Image; dort ist keine .NET-Runtime vorhanden. Eine
Nachrüstung würde bedeuten: zusätzliches Runtime-Image oder Monorepo-Build,
zusätzliche Abhängigkeiten mit eigenem Update- und CVE-Zyklus, Brücke
zwischen PHP-Export und .NET-Prüfprozess und einen zweiten Sprach-Stack im
Betrieb. Für einen Prüfschritt, der nur generierte Artefakte nach einem
erfolgreichen Export bewertet, ist das Verhältnis von Aufwand und Nutzen
ungünstig.

Hinzu kommt: Der SDK-Validator prüft primär die Struktur, nicht aber, ob
PowerPoint ein Paket ohne Reparaturdialog öffnet. Auch ein vollständig
schema-konformes Paket kann von PowerPoint Reparatur verlangen. Die
Entscheidung „SDK“ löst das eigentliche Problem also nicht allein.

### 2. .NET-Sidecar nur für die Qualitätsprüfung

Ein separater Container würde die App-Image-Abhängigkeiten nicht belasten.
Er müsste aber zusätzlich zur PHP-Testumgebung gebaut, gepinnt und in den
 CI-Workflow eingebunden werden. Da das Image ohnehin eine externe .NET-
Basis braucht, bleibt der Betriebs- und Supply-Chain-Aufwand deutlich höher
als der Nutzen für einen einzelnen Prüfschritt. Die Radien wären zudem
größer als beim bestehenden, bereits Docker-basierten Dokumentengate.

### 3. Reine In-Repo-Prüfung mit DOMDocument/XMLReader

`src/app/Support/OpenXmlConformanceValidator.php` prüft LibXML-Wohlgeformtheit
aller XML-Parts, Pflichtbestandteile, Content-Types, Relationship-Ziele,
Bildendungen und Makro-Parts. Die Prüfung läuft mit den bereits vorhandenen
PHP-Erweiterungen `dom`, `libxml` und `zip` und ist damit in jeder
Umgebung reproduzierbar, in der auch die Tests laufen. Sie ist pragmatisch
und ehrlich abgegrenzt: keine ECMA-376-XSD-Zertifizierung, sondern eine
Konsistenzprüfung der erzeugten Artefakte. Genau diese Aussage braucht das
Qualitätsgate.

### 4. LibreOffice als Öffnungs-/Konvertierungstest

LibreOffice ist im Host-System vorhanden und kann Office-Dateien im
Headless-Modus konvertieren. Der Importfilter ist deutlich toleranter als
Microsoft PowerPoint und erkennt grobe Beschädigungen, aber keine
reparaturpflichtigen Feinheiten. Deshalb ist LibreOffice eine ergänzende,
optionale Evaluation, kein Ersatz für den Strukturgate. Details stehen in
`2026-12-01-libreoffice-evaluation.md`.

## Entscheidung

**Der Open XML SDK Validator wird nicht eingeführt.** Begründung: Das .NET-
Tool ist in der reinen PHP-/Docker-Umgebung des Pfarrplaners nicht
praktikabel; seine Stärke (vollständige XSD-Prüfung) löst nicht die für den
Betrieb relevante Frage nach PowerPoint-Reparaturen; und der Aufwand für ein
zusätzliches Runtime-Image steht in keinem Verhältnis zum Gewinn für die
generierten Artefakte.

Verbindlich ist stattdessen der In-Repo-Prüfer
`OpenXmlConformanceValidator`, ergänzt um die LibreOffice-Evaluation als
optionalen lokalen Smoke-Test. Die Prüfergebnisse werden in
`2026-12-01-dokumentenvalidierung.md` nachvollziehbar abgegrenzt; es wird
nicht behauptet, die erzeugten Dateien seien nach ECMA-376 zertifiziert.

## Wiedervorlage

Die Entscheidung ist neu zu bewerten, wenn Pfarrplaner einen .NET-basierten
Dienst in den Betrieb aufnimmt, wenn ein PHP-naher, gepflegter ECMA-376-
Schema-Prüfer mit nachweislichem Mehrwert verfügbar wird oder wenn konkrete
PowerPoint-Reparaturfälle auftreten, die der In-Repo-Prüfer nicht erkennt.
Dann ist zuerst ein reproduzierbarer Fall nötig, an dem der SDK-Validator
nachweislich mehr findet als die bestehende Prüfung.
