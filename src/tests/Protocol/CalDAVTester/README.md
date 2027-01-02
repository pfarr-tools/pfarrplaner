# CalDAVTester-Suite für den Read-only-CalDAV-Dienst

Diese Beispieldateien sind eine auf die implementierte Read-only-Teilmenge
zugeschnittene CalDAVTester-Suite. CalDAVTester ist ein archiviertes
Python-2.7-Werkzeug und keine Pflichtabhängigkeit der Anwendung; die regulären
Protokolltests liegen als PHPUnit-Tests unter `tests/Feature/`.

## Voraussetzung

- Ein isoliertes Testsystem mit einem offiziellen Testkonto und genau einer
  Kalenderverbindung, die unter dem in `serverinfo.example.xml` erwarteten
  Collection-Pfad erreichbar ist. Keine Produktionsdaten verwenden.
- Ein gültiges persönliches Token in `serverinfo.xml` (nicht im Repository
  speichern).
- Eine Kalenderobjekt-URI, die in `$calendarobject1:` eingetragen wird. In einer
  frischen Testdatenbank mit erstem Gottesdienst ist das
  `App-Models-Service--1.ics`; bei abweichender ID den Wert anpassen.
- Der Collection-Pfad in `$calendarpath1:` endet **ohne** abschließenden
  Schrägstrich, weil die Testfälle den Schrägstrich selbst anhängen.
- `ccs-caldavtester` (geprüft mit Commit `bed21e5924275552c1561febc8203a9f194cf737`)
  und `ccs-pycalendar` (Commit `a12dd4e1ce8822b022d4abf2cfe6cc93902ff03f`)
  als Quellstände.

## Beispielaufruf

```sh
rm -rf /tmp/caldavtester/run
mkdir -p /tmp/caldavtester/run
cp serverinfo.example.xml /tmp/caldavtester/run/serverinfo.xml
cp -R tests data /tmp/caldavtester/run/
# Host, Port, Token und ggf. Kalenderpfad/Objekt-URI in serverinfo.xml anpassen

docker run --rm --network host \
  -v /pfad/zu/ccs-caldavtester:/src \
  -v /pfad/zu/ccs-pycalendar:/pycalendar \
  -v /tmp/caldavtester/run:/run \
  -w /src python:2.7-slim sh -lc \
  'PYTHONPATH=/src:/pycalendar/src python testcaldav.py --basedir /run pfarrplaner.xml'
```

Hinweis: CalDAVTester erwartet bei `--basedir` eine `serverinfo.xml`,
`tests/pfarrplaner.xml` und `data/*.xml` im Basisverzeichnis. Die
Beispieldatei `serverinfo.example.xml` enthält keinen echten Token. Die Suite
wurde am 2027-01-02 mit 11 Testfällen vollständig bestanden. Die vollständigen
Upstream-Suiten sind wegen ihrer schreibenden, Scheduling-, ACL- und
Sharing-Anforderungen nicht Teil dieser Auswahl.
