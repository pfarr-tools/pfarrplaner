[//]: # (TOC: 5.1. Barrierefreiheits-Prüfliste)

# Barrierefreiheits-Prüfliste

Diese Prüfliste ergänzt die automatisierten Kontrollen um die Abläufe, die nur
mit Keyboard, Bildschirmlesegerät und echter Browsergröße zuverlässig
beurteilt werden können. Sie ist Teil des technischen Handbuchs und wird bei
jeder fachlichen Änderung an Oberflächen sowie vor jedem Release angewendet.

## Verhältnis zu den automatisierten Prüfungen

`./planer dev a11y:check` prüft statisch unter anderem fehlende `alt`-Attribute
und das `lang`-Attribut. Die verbleibenden Altlasten stehen einzeln in
`src/quality/a11y-baseline.txt`; neue Verstöße brechen den Lauf ab. Die Baseline
ist keine Freigabe für neue Fehler.

Die Playwright-Suite ergänzt eine echte `axe`-Analyse auf repräsentativen Seiten
sowie Browserabläufe auf mobiler Bildschirmgröße. Kontrastwerte im gerenderten
DOM, Fokusreihenfolge nach Inertia-Hydration, Tastaturbedienung und die
Lesereihenfolge von Dialogen lassen sich damit immer noch nicht vollständig
beurteilen. Genau dafür dient die folgende manuelle Prüfung.

## Prüfliste

| Bereich | Manueller Prüfschritt | Erwartetes Ergebnis |
| --- | --- | --- |
| Tastatur | Die Seite von oben nach unten mit `Tab` und `Shift+Tab` durchgehen, danach mit `Enter` und `Leertaste` bedienen. | Alle interaktiven Elemente sind erreichbar, in sinnvoller Reihenfolge und klar erkennbar; keine Falle ohne Ausweg. |
| Tastatur | Dialoge, Menüs und Akkordeons öffnen, bedienen und mit `Escape` schließen. | Der Fokus bleibt im Dialog beziehungsweise kehrt nach dem Schließen an den Auslöser zurück. |
| Tastatur | Formulare der betroffenen Abläufe vollständig per Tastatur ausfüllen und absenden. | Pflichtfelder, Fehlermeldungen und Erfolgsmeldungen sind ohne Maus erreichbar. |
| Kontrast | Text, Symbole, Rahmen und Zustandsmarkierungen bei hellem und dunklem Schema prüfen, auch im Hover- und Fokuszustand. | Texte und Bedienelemente bleiben deutlich lesbar; die gemessenen Werte entsprechen den angestrebten WCAG-AA-Kontrasten. |
| Kontrast | Deaktivierte Felder, Platzhalter und Hinweistexte prüfen. | Statusmeldungen sind erkennbar und nicht nur über Farbe unterscheidbar. |
| Screenreader | Betroffene Seite mit einem aktuellen Screenreader vorlesen lassen und die Überschriften-, Listen- und Formularnavigation nutzen. | Struktur und Beschriftungen ergeben Sinn; grafische Bedienelemente haben einen eindeutigen Namen. |
| Screenreader | Dynamische Meldungen, Fehler und Echtzeitaktualisierungen vorlesen lassen. | Änderungen werden angekündigt, ohne die laufende Aufgabe zu unterbrechen. |
| Zoom | Die Ansicht auf 200 % vergrößern und zusätzlich die Schriftart vergrößern. | Inhalte bleiben vollständig lesbar, es entsteht kein horizontales Scrollen, und keine Bedienelemente werden abgeschnitten. |
| Fokus | Nach Seitenaufbau, Inertia-Navigation und asynchronen Aktualisierungen die Fokusposition prüfen. | Der Fokus bleibt auf dem erwarteten Element; nach Fehlern steht er bei der ersten relevanten Meldung oder dem betroffenen Feld. |
| Bewegung und Zeit | Animationen und automatische Weiterleitungen mit reduzierter Bewegung beziehungsweise langsamer Bedienung prüfen. | Inhalte sind auch ohne Animation verständlich; Zeitfenster sind ausreichend oder verlängerbar. |
| Mobile Darstellung | Relevante Abläufe auf einem schmalen Viewport und mit Touch-Bedienung durchführen. | Bedienelemente sind groß genug, nicht überdeckt und ohne horizontales Scrollen erreichbar. |

## Vorgehen und Nachweis

1. Die betroffenen Abläufe vor dem Test in einer isolierten Testumgebung
   öffnen. Niemals die Entwicklungs- oder Produktionsdatenbank für manuelle
   Prüfungen mit Testdaten überschreiben.
2. Zuerst die automatisierten Prüfungen ausführen: `./planer dev a11y:check`
   und die Playwright-Suite. Manuelle Schritte erst danach, damit bereits
   gefundene Verstöße nicht übersehen werden.
3. Jede Zeile der Prüfliste als bestanden, fehlerhaft oder nicht zutreffend
   markieren. Bei „nicht zutreffend“ kurz begründen, welcher Bereich auf der
   geprüften Seite nicht vorkommt.
4. Gefundene Verstöße mit Seite, Schritt, Screenreader und Browserversion
   dokumentieren und an der Ursache beheben. Die manuelle Prüfung anschließend
   wiederholen.
5. Das Ergebnis gemeinsam mit dem Änderungsnachweis ablegen. Bei Altlasten nur
   die vorhandene, einzeln begründete Baseline verwenden; neue Verstöße dürfen
   nicht durch Ignore-Regeln oder pauschale Ausnahmen verdeckt werden.

## Verwandte Dokumente

- [Laufzeit, Build und Hintergrundprozesse](laufzeit-und-build.md)
- [Codequalität und Entwicklungsworkflow](codequalitaet-und-workflow.md)
- [Sicherheitsaudit und Härtung](sicherheitsaudit.md)
- [Technisches Handbuch](index.md)
