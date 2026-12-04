# Design: Systematische Alt-Text-Aufräumung

Datum: 2026-12-01
Issue: #168 (Box 45)

## Ziel

Alle 57 im statischen Barrierefreiheitscheck dokumentierten `alt`-Altlasten an
der Ursache beheben. Die Baseline `src/quality/a11y-baseline.txt` darf nur
kleiner werden; sie bleibt am Ende leer. Der Prüfer
`src/scripts/check-accessibility.php` wird nicht verändert, es werden keine
Ignore-Regeln eingeführt und keine Tests abgeschwächt.

## Entscheidungsregeln

Die Zuordnung erfolgt nach dem Informationswert des Bildes im jeweiligen
Zusammenhang:

1. **Informativ:** Ist das Bild selbst Träger von Information, erhält es einen
   konkreten deutschen Text. Das gilt für Screenshots in Anleitungen,
   Vorschau- und Formatbilder, Profilbilder, QR-Codes, Titelbilder von
   Liederbüchern und die Statussymbole im Gemeindebrief, die eine Eigenschaft
   eines Gottesdienstes anzeigen.
2. **Dekorativ beziehungsweise redundant:** Ist die Information bereits in
   benachbartem Text vorhanden, erhält das Bild `alt=""`, damit Screenreader
   die Aussage nicht doppelt vorlesen. Das betrifft die kleinen
   Liederbuch-Logos neben Titel und Referenz, das CCS-Symbol neben der
   ausformulierten Kinderkirche-Erwähnung, das YouTube- und das
   Kinderkirche-Symbol neben beschreibenden Links, die Symbole der
   Gemeindebrief-Legende mit beschrifteten Tabellenzellen, das
   Ladebalken-Gif neben „Bitte warten, Daten werden geladen...“ sowie das
   Akkordeon-Icon neben dem Titel.
3. **Bilder in Links und Buttons:** Der Text beschreibt die Funktion des Links,
   nicht das Aussehen des Bildes. Das Pfarrplaner-Logo in der Seitenleiste und
   im Hauptlayout erhält daher `alt="Zur Startseite"`.
4. **Dynamische Werte:** Wo der Text von Daten abhängt, wird er über eine
   Blade- beziehungsweise Vue-Expression gebildet, zum Beispiel
   `alt="Bild zum Gottesdienst {{ $event->service->titleText(false) }}"` oder
   `:alt="'Vorschau von ' + attachment.title"`. Es gibt keine Platzhalter wie
   „Bild“ oder Dateinamen.

Bildpfade, Layout, CSS-Klassen und Blade-Direktiven bleiben unverändert; es
werden ausschließlich `alt`-Attribute ergänzt beziehungsweise präzisiert.

## Umgang mit Fehlalarmen des statischen Prüfers

Der Prüfer sucht mit einem einfachen regulären Ausdruck vom `<img>` bis zum
ersten `>`. Bei Blade-Ausdrücken mit `->` (etwa `$event->service->...`) endet
die gefundene Tag-Zeichenkette daher mitten im Attribut. Drei Bilder besaßen
bereits einen Alternativtext, wurden aber deshalb als Altlast gemeldet:

- `adcentral/stories.blade.php` (`alt="Story"` war zudem ein Platzhalter),
- `embed/webbuilder/neo/triple-feature.blade.php`,
- `reports/konfiappqr/render.blade.php` (`alt="QR-Code"` war zu unspezifisch).

In diesen und allen weiteren Tags mit `->` im `src` oder `title` wurde das
`alt`-Attribut vor das erste `>` gesetzt. Das ist eine semantisch neutrale
Umsortierung von Attributen und keine Abschwächung des Prüfers. Der Fund in
`components/Ui/forms/FormFileUpload.vue` stammte aus einem JavaScript-Kommentar
mit dem Literal `<img>`; der Kommentar wurde ohne Änderung der Funktion zu
„dragging a picture or link“ umformuliert.

## Zuordnung der 57 Funde

| Bereich | Funde | Behandlung |
| --- | ---: | --- |
| Vue-Templates unter `resources/js` | 16 | 11 informative Texte, 4 leere Alternativtexte, 1 Kommentar-Fehlalarm |
| `adcentral/stories.blade.php` | 1 | Platzhalter durch Gottesdiensttitel ersetzt |
| `connectwithoutlook.blade.php` | 4 | Vier Screenshots der Outlook-Einrichtung beschrieben |
| `embed/services/table.blade.php` | 2 | Leere Alternativtexte neben beschreibendem Link und Text |
| `embed/webbuilder/neo/services.blade.php` | 1 | Leerer Alternativtext neben „Kinderkirche“ |
| `embed/webbuilder/neo/triple-feature.blade.php` | 1 | Vorhandenen Titeltext vor das `src` gesetzt |
| `layouts/app.blade.php` | 1 | Linkfunktion „Zur Startseite“ |
| `liturgy/sheets/a3songlist/render.blade.php` | 2 | Titelbild des Liederbuchs benannt |
| `partials/service/details.blade.php` | 1 | Hinweis auf die parallele Kinderkirche |
| `reports/bulletinbl/parts/service-logos.blade.php` | 8 | Acht Statussymbole des Gottesdienstes benannt |
| `reports/bulletinbl/render.blade.php` | 9 | Acht Legenden-Symbole leer, ev3-Logo benannt |
| `reports/embedcontactlookup/embed.blade.php` | 1 | Profilbild der Kontaktperson benannt |
| `reports/embedeventstable/embed.blade.php` | 1 | Leerer Alternativtext neben „Kinderkirche“ |
| `reports/embedhtml.blade.php` | 2 | Zwei TYPO3-Screenshots beschrieben |
| `reports/embedstreaming/embed.blade.php` | 1 | Leerer Alternativtext neben der Aussage zum Livestream |
| `reports/embedstreaming/render.blade.php` | 1 | Leerer Alternativtext neben dem Wartehinweis |
| `reports/girocodeqr/render.blade.php` | 1 | QR-Code für die Spende per Überweisung |
| `reports/konfiappqr/render.blade.php` | 1 | QR-Code für den KonfiApp-Termin |
| `reports/newsletter/html.blade.php` | 1 | Bild zum Gottesdienst benannt |
| `reports/newsletter/layouts/image.blade.php` | 1 | Wochenspruch zum Datum benannt |
| `services/ajax/byCityAndDay.blade.php` | 1 | Hinweis auf die parallele Kinderkirche |

## Verbleibende Fälle

Keine. Alle 57 dokumentierten Funde sind behoben; die Baseline enthält keine
Einträge mehr. Es wurden keine neuen Altlasten, Ignore-Regeln oder
Unterdrückungen eingeführt.

## Verifikation

Der Prüfer wurde lokal ohne Docker ausgeführt:

```text
Barrierefreiheitsprüfung bestanden (0 dokumentierte Altlasten).
```

Ein zusätzliches PHP-Snippet mit derselben Erkennungslogik meldet 0 `<img>`-Tags
ohne `alt` in `resources/views` und `resources/js`. `git diff --check` ist
sauber. Die zentralen `./planer dev ...`-Gates einschließlich Formatierung,
`a11y:check` und `quality` laufen durch die übergeordnete Sitzung.

## Folgepflicht außerhalb dieses Dateibereichs

`QUALITY.md` nennt die bisherige Zahl von 57 Altlasten noch an zwei Stellen
(Prüfbeschreibung und Bestandsaufnahme). Diese Angaben sind durch die
übergeordnete Sitzung auf 0 zu aktualisieren; eine Änderung durch diesen
Arbeitspaket-Bericht ist ausdrücklich nicht vorgesehen.
