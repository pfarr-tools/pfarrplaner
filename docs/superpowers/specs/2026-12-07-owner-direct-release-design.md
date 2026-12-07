# Owner-Direktrelease für `./planer release`

Issue: [#401](https://github.com/pfarr-tools/pfarrplaner/issues/401)

## Ziel und Umfang

`./planer release <major|minor|patch> --direct` soll einem angemeldeten
GitHub-Repository-Admin erlauben, den Release-Commit direkt nach `main` und
anschließend den passenden annotierten Tag nach `origin` zu pushen. Ohne
`--direct` bleibt der vorhandene Branch-/PR-Ablauf unverändert.

## Ansätze

- **Explizites `--direct`-Flag (gewählt):** Der direkte Weg ist absichtlich
  sichtbar und kann nicht versehentlich zum neuen Standard werden.
- **Separater Befehl `release direct`:** Trennt die Abläufe stärker, führt aber
  eine zweite Befehlsform für dieselben Release-Typen ein.

Das explizite Flag wurde gewählt. Es passt zum Wunsch nach einem optionalen
Owner-Ablauf und erhält den bestehenden PR-Standard.

## Ablauf und Grenzen

- Beide Wege verlangen einen sauberen Arbeitsbaum, den Branch `main` und einen
  lokalen `main`, der mit `origin/main` synchron ist.
- Der Direktweg prüft vor jeder Änderung die Admin-Berechtigung des mit `gh`
  angemeldeten Benutzers für dieses Repository.
- Der Direktweg erzeugt denselben Versions-/Changelog-Commit wie bisher,
  aktualisiert `origin/main` ausschließlich per Fast-Forward und pusht danach
  den annotierten Tag auf genau diesen Commit.
- Der Release-Workflow auf dem Tag führt seine Qualitätsgates aus, bevor
  Produktionsimage, Handbuch und Produktionshosts aktualisiert werden.
- Der Direktweg erstellt und pusht keinen Release-Branch und öffnet keinen PR.
  Er verwendet weder Force-Push noch einen allgemeinen Schutzregel-Bypass.
- README, Administratorenhandbuch und technisches Deployment-Handbuch
  beschreiben beide Wege. Release-Prozessprüfungen decken den Admin-Check,
  Argumente, Push-Reihenfolge und unveränderten PR-Standard ab.

## Fehlerverhalten

Fehlende Admin-Rechte, ein unsynchroner Branch, bestehende Tags oder ein
abgewiesener Push brechen den Ablauf mit einer konkreten Meldung ab. Der Tag
wird erst nach erfolgreichem Push des Release-Commits erstellt und veröffentlicht.
Der Produktionsrollout bleibt an den bestehenden erfolgreichen
Release-Workflow gebunden.

## Nichtziele

- Der vorhandene PR-basierte Ablauf wird nicht entfernt oder automatisch
  umgestellt.
- Der Direktweg überspringt keine Qualitätsgates des Release-Workflows.
- Es werden keine Produktionsupdates außerhalb des bestehenden
  Release-Workflows gestartet.
