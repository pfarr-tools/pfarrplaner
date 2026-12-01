# Evaluation: automatisierte Rendering-/Öffnungstests mit LibreOffice

## Absicht

Issue #168 Abschnitt 7 fragt, ob automatisierte Öffnungs- und Renderingtests
mittels LibreOffice sinnvoll sind. Diese Spec hält die Entscheidung fest und
liefert ein optionales Skript für lokale Sichtprüfungen.

## Betrachtete Ansätze

### LibreOffice Headless als CI-Gate

`soffice --headless --convert-to pdf` kann DOCX, XLSX und PPTX öffnen und
nach PDF konvertieren. Damit lassen sich grobe Lesefehler und beschädigte
Pakete erkennen. Grenzen:

- Der Importfilter ist toleranter als Microsoft PowerPoint. Ein Dokument, das
  LibreOffice öffnet, kann in PowerPoint trotzdem einen Reparaturdialog
  auslösen.
- Konvertierung und Schriftlayout unterscheiden sich von Microsoft Office;
  daraus abgeleitete Pixel- oder Hash-Vergleiche wären nicht mit den
  Nutzerergebnissen vergleichbar.
- Headless-LibreOffice ist ein schwerer, zustandsbehafteter Prozess. Für den
  CI braucht es ein eigenes Profil pro Lauf, Bereinigung bei Fehlern und
  einen gepinnten Bildbestandteil, der derzeit nicht im App-Image vorhanden
  ist.
- Die Konvertierung ist deutlich langsamer als der reine Strukturgate.

Deshalb ist LibreOffice kein verbindliches CI-Gate und ersetzt weder den
In-Repo-Prüfer noch `qpdf --check`.

### LibreOffice als optionaler lokaler Smoke-Test

Für Entwickler:innen ist die Konvertierung nützlich: Sie zeigt, ob ein
exportiertes Paket überhaupt von einem externen Office-Prozess gelesen und
gerendert wird. Das Skript `scripts/documents-validate.sh` macht das ohne
CI-Verdrahtung verfügbar. Es verwendet ein eigenes, temporäres
Benutzerprofil, arbeitet ausschließlich auf übergebenen Dateien und entfernt
seine temporären Dateien auch bei Fehlern.

### Puppeteer-Screenshot-Vergleich

Für PDF-Dokumente wird bereits ein deterministischer Hash-Vergleich
normalisierter Renderings eingesetzt (siehe
`2026-12-01-dokumentenvalidierung.md`). Ein zusätzlicher
Puppeteer-Screenshot-Hash würde dieselbe Renderer-Kette erneut prüfen und
keine neuen Fehlerklassen hinzufügen.

## Entscheidung

LibreOffice wird **nicht in die CI aufgenommen**. Die strukturelle
Konformität wird durch `OpenXmlConformanceValidator` geprüft, die
PDF-Struktur durch `qpdf --check`, die visuelle Stabilität durch den
normalisierten Hash. `scripts/documents-validate.sh` bleibt ein optionales
lokales Werkzeug; seine Ergebnisse sind eine ergänzende Sichtprüfung, kein
Gate.

## Verwendung des optionalen Skripts

```sh
scripts/documents-validate.sh build/export.docx build/export.xlsx build/export.pptx
```

Die Variable `SOFFICE_BIN` kann den Pfad zur Binary überschreiben. Ist `qpdf`
verfügbar, wird zusätzlich jedes erzeugte PDF mit `qpdf --check` geprüft.
Ohne Argumente gibt das Skript einen Hinweis zur Verwendung aus.

## Prüfumfang und Grenzen

Das Skript prüft nur, ob die Konvertierung erfolgreich ist und ein
nichtleeres PDF entsteht. Es behauptet keine Übereinstimmung mit Microsoft
Office, keine visuelle Äquivalenz und keine PowerPoint-Konformität. Ein
manueller Öffnungstest in Microsoft PowerPoint bleibt davon unberührt und
ist nicht automatisierbar.
