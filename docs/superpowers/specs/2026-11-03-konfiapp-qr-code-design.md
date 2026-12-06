# KonfiApp-QR-Codes

## Ziel

QR-Codes für die KonfiApp sollen mit dem von der KonfiApp erwarteten Format
erzeugt werden. Die KonfiApp nutzt `node-qrcode`; Pfarrplaner verwendet
denselben Generator, damit die erzeugten Codes exakt übereinstimmen.

## Umfang

- `qrcode` ist bereits als npm-Abhängigkeit vorhanden und wird über ein
  kleines Node-Skript aus dem PHP-Backend aufgerufen.
- Die Einstellungen entsprechen der KonfiApp: SVG, Breite und Höhe 380,
  Ruhezone ein Modul, Fehlerkorrektur M. Für den Beispielcode
  `88c627a6590574182576d6f` entsteht dadurch dieselbe Pfaddarstellung wie im
  Handbuch der KonfiApp.
- Die Standardausgabe ist SVG. Für Word-Dokumente, die keine SVG-Bilder
  einbetten können, bleibt eine PNG-Variante erhalten.
- Der Payload wird weiterhin ohne abschließenden Zeilenumbruch kodiert und
  über eine Datei an das Skript übergeben, damit Sonderzeichen die Shell nicht
  beeinflussen.
- `qrencode` wird als Laufzeitabhängigkeit nicht mehr benötigt.
- Alle QR-Ausgaben (Berichte, öffentliche Ansichten, Downloads) verwenden
  denselben Generator.

## Ansätze

1. `node-qrcode` über ein Skript aus PHP aufrufen. Das ist dieselbe
   Implementierung wie in der KonfiApp und damit die kompatibelste Lösung.
2. `qrencode` mit passenden Parametern nutzen. Die Kodierung weicht zwar nur
   in der Maske ab, die Ausgabe ist aber nicht identisch mit der KonfiApp.
3. Einen eigenen QR-Encoder in PHP schreiben. Das ist unnötiger Aufwand und
   erzeugt weitere Abweichungen.

Gewählt ist Ansatz 1, weil er die Bitmap-Darstellung der KonfiApp exakt
reproduziert.

## Prüfung

Ein Unit-Test prüft die Befehlszeile und vergleicht die Pfaddefinitionen des
erzeugten SVG mit einer Fixture der KonfiApp-Darstellung. Ein Feature-Test
prüft, dass der Download SVG bzw. auf Anfrage PNG liefert.
