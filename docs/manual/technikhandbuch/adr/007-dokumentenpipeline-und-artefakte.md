[//]: # (TOC: 3.7 ADR 007 – Dokumentenpipeline und unveränderliche Artefakte)

# ADR 007: Dokumentenpipeline und unveränderliche Artefakte

- Status: Angenommen, umgesetzt; schrittweise Migration bestehender Berichte
- Bezug: #323, #344, #346, #154, #170

## Bestand

- Berichte unter `App\Reports` und einzelne Controller erzeugen PDF-, DOCX-,
  XLSX-, CSV- und ICS-Dateien überwiegend direkt beim HTTP-Aufruf und liefern
  sie als temporären Download aus. PDFs entstehen über Browsershot
  (`App\Documents\PDF`), Word-Dateien über PhpWord, Excel-Dateien über
  PhpSpreadsheet.
- `OfferingSettlementFinalizer` archiviert bereits signierte Opferurkunden
  atomar mit Snapshot, Manifest, Prüfsummen und privater Ablage (#154), nutzt
  dafür aber noch kein allgemeines Dokumentartefakt.
- Das Sitzungsmodul (#170) benötigt später unveränderliche Einladungs-,
  Protokoll- und Archiv-PDFs mit Eigentümerbezug, Zugriffsschutz und
  Aufbewahrung; diese Infrastruktur muss vorbereitet sein, ohne eigene
  Sonderwege zu schaffen.
- `DocumentArtifact` und `DocumentArtifactService` speichern Artefakte bereits
  mit UUID, Eigentümerbezug, Typ, MIME-Typ, Objektspeicherpfad, Größe,
  SHA-256-Prüfsumme und Metadatensnapshot; Aktualisierung und Löschung über das
  Modell sind gesperrt.

## Entscheidung

1. **Datenprovider** liefern normalisierte, typisierte Dokumentdaten über
   `DocumentDataProvider` (`key()` und `provide()`). Konkrete Provider wie
   `ArrayDocumentDataProvider` kapseln die Datenbeschaffung; sie enthalten
   keine Transport- oder Darstellungslogik.
2. **Renderer** erzeugen kanalspezifische Bytes über `DocumentRenderer`
   (`kind()`, `mimeType()`, `render()`). Neben HTML und Blade stehen
   spezialisierte Renderer für PDF (`PdfDocumentRenderer`), DOCX
   (`WordDocumentRenderer`), XLSX (`ExcelDocumentRenderer`), CSV
   (`CsvDocumentRenderer`) und ICS (`IcsDocumentRenderer`) bereit. Sie können
   bestehende Berichtslogik über eine Builder-Funktion nutzen und schreiben
   ihre Ausgabe in Bytes statt in öffentliche Dateipfade.
3. **Pipeline** verbindet Provider und Renderer über
   `DocumentPipelineService`. Der Snapshot protokolliert Provider-Schlüssel,
   Renderer-Klasse, Parameter und gelieferte Daten. Prüfsumme und Größe werden
   beim Speichern aus den tatsächlichen Bytes berechnet.
4. **Storage** erfolgt ausschließlich über den privaten Laravel-Objektspeicher
   (`DOCUMENT_ARTIFACT_DISK`, ohne Angabe der Standarddisk; in Produktion
   MinIO). Artefakte liegen unter `document-artifacts/{uuid}.{ext}` und sind
   nie öffentlich verlinkt. Dateisystem- und Datenbankfehler werden beim
   Speichern bereinigt.
5. **Zugriff** läuft über `DocumentArtifactPolicy` und den authentifizierten
   Download-Endpunkt `GET /dokumente/artefakte/{artifact}`. Berechtigt sind
   Ersteller:innen, Super-Administrator:innen sowie bei Gemeinde-/Service-/
   Opferurkunden-Bezug Benutzer:innen mit Zugriff auf die zugehörige Gemeinde;
   fremde oder unbekannte Artefakte bleiben gesperrt. Der Download liest nur
   nach erneuter Prüfsummenkontrolle aus und antwortet bei Manipulation mit
   HTTP 409.
6. **Aufbewahrung** erfolgt über `DocumentArtifactService::prune()`/
   `pruneExpired()` und den täglichen Befehl `documents:prune`; die Frist wird
   über `DOCUMENT_ARTIFACT_RETENTION_DAYS` (Standard 90 Tage) gesteuert.
   Bereinigung entfernt Datei und Datenbankeintrag und protokolliert UUID und
   Artefakttyp ohne Inhalte oder personenbezogene Daten.
7. **Kompatibilität**: Bestehende Berichte können ihre synchronen Downloads
   behalten und schrittweise auf Provider/Renderer umgestellt werden.
   `OfferingSettlementFinalizer` speichert die Opferurkunde zusätzlich als
   Artefakt mit Eigentümerbezug `offering_settlement` und prüft dessen
   Integrität bei der Verifikation (#154). Künftige Sitzungsdokumente (#170)
   verwenden Artefakte mit eigenen fachlichen Besitzertypen und Policies.

## Konsequenzen

Dokumente sind nachvollziehbar, prüfbar und unveränderlich gespeichert;
Renderer und Datenbeschaffung sind getrennt testbar. Bestehende synchrone
Exporte bleiben erhalten, während neue oder migrierte Dokumente denselben
Artefakt-, Zugriffs- und Aufbewahrungspfad nutzen. Aufbewahrungsfristen sind
betreiberseitig zu konfigurieren und die MinIO-Objekte bleiben Teil der
Backups.
