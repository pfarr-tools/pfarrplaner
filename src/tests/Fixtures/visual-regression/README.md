# Referenzen für visuelle PDF-Regressionstests

`GeneratedPdfVisualRegressionFeatureTest` vergleicht den SHA-256 einer
normalisierten PDF-Darstellung mit einer hier eingecheckten Referenzdatei.
Die Normalisierung läuft mit `qpdf --qdf --object-streams=disable`; Zeilen mit
`/CreationDate`, `/ModDate`, `/ID`, `/Producer`, `/Creator`, `%%CreationDate`
und `%%ModDate` werden vor dem Hashing entfernt. Damit bleiben flüchtige
Metadaten und die Chromium-Versionskennzeichnung außer Betracht, während
Seiteninhalt, Schrifteinbettung und Layout in den Hash eingehen.

## Baseline erzeugen

Die Baseline muss in der Docker-Umgebung erzeugt werden, weil dort die
gepinnte Chromium- und qpdf-Version des Qualitätsgates läuft:

```sh
./planer dev test tests/Feature/GeneratedPdfVisualRegressionFeatureTest.php --no-browser --no-js
```

Mit gesetzter Umgebungsvariable schreibt der Test die Datei
`bulletin-bl.sha256` und besteht den Lauf ohne Vergleich. `./planer dev test`
setzt die Testumgebungsvariablen ausdrücklich und übernimmt die Variable nicht
vom Host; der zentrale Einstiegspunkt muss sie daher durchreichen oder der
Lauf erfolgt direkt im App-Container:

```sh
PFARRPLANER_UPDATE_PDF_BASELINE=1 ./planer dev test tests/Feature/GeneratedPdfVisualRegressionFeatureTest.php --no-browser --no-js
```

Danach ist die erzeugte Datei im Repository einzuchecken und der Test ohne
die Umgebungsvariable erneut auszuführen. Fehlt die Datei, wird der Test
übersprungen und weist in der Skip-Nachricht auf diesen Weg hin. Ändert sich
die Renderer- oder qpdf-Version im Docker-Image, ist die Baseline bewusst neu
zu erzeugen; der Hash ist an diese Umgebung gebunden.

Es werden absichtlich keine Hash-Werte von Hand erfunden. Ein fehlgeschlagener
Vergleich ist ein Hinweis auf eine echte Layoutänderung oder auf eine
geänderte Werkzeugkette und ist vor dem Aktualisieren der Baseline zu prüfen.
