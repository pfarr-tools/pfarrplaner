[//]: # (TOC: 0. Technisches Handbuch)

# Technisches Handbuch

Dieses Handbuch beschreibt die technische Seite von Pfarrplaner: Architektur, Verzeichnisstruktur, Laufzeit, Deployment und API.

## Schnellzugriff

- [Technischer Überblick](ueberblick.md)
- [Installation und Erstbetrieb mit Docker](installation-docker.md)
- [Architektur und Domänen](architektur.md)
- [ADR 001 – Organisationsmodell und historische Zuordnungen](adr/001-organisationsmodell.md)
- [ADR 002 – Datenintegrität und Upgrade-Pfade](adr/002-datenintegritaet-und-upgrades.md)
- [ADR 003 – Audit-Log und fachliche Historie](adr/003-audit-und-historie.md)
- [ADR 004 – Gemeinsame Bausteine für fachliche Workflows](adr/004-workflow-bausteine.md)
- [ADR 005 – Service- und User-Modell weiter entflechten](adr/005-service-user-entflechtung.md)
- [ADR 006 – Publikation und Delivery entkoppeln](adr/006-publikation-und-delivery.md)
- [ADR 007 – Dokumentenpipeline und unveränderliche Artefakte](adr/007-dokumentenpipeline-und-artefakte.md)
- [ADR 008 – Externe Read-only-GraphQL-API](adr/008-externe-graphql-api.md)
- [ADR 009 – OAuth 2.0, Tokens und signierte Dateidownloads](adr/009-oauth-tokens-und-dateidownloads.md)
- [Dateien und Verzeichnisse](dateien-und-verzeichnisse.md)
- [Laufzeit, Build und Hintergrundprozesse](laufzeit-und-build.md)
- [Barrierefreiheits-Prüfliste](barrierefreiheit-pruefliste.md)
- [Codequalität und Entwicklungsworkflow](codequalitaet-und-workflow.md)
- [Deployment und Betrieb](deployment.md)
- [GitHub-Environments für Release und Deployment](https://github.com/pfarr-tools/pfarrplaner/blob/main/docs/admin/github-environments.md)
- [Sicherheitsaudit und Härtung](sicherheitsaudit.md)
- [Sicherheitsrichtlinien](sicherheitsrichtlinien.md)
- [OWASP ASVS 5.0.0: Level-2-Prüfliste](asvs-5.0.0-l2-audit.md)
- [API-Authentifizierung](api-authentifizierung.md)
- [API-Endpunkte](api-endpunkte.md)
- [Externe GraphQL-API v1](graphql-api.md)
- [GraphQL-API-Changelog](graphql-api-changelog.md)
- [Kalender-Client-Kompatibilität](kalender-client-kompatibilitaet.md)
- [OpenAPI und Schnittstellenpflege](openapi.md)
- [Stichwortverzeichnis](stichwortverzeichnis.md)
- [PDF-Ausgabe dieses Handbuchs](technikhandbuch.pdf)

## Dieses Handbuch ist richtig für Sie, wenn ...

- Sie Pfarrplaner technisch betreiben oder weiterentwickeln.
- Sie verstehen möchten, wo welche Logik liegt.
- Sie mit der API arbeiten oder sie erweitern möchten.

## Andere Handbücher

Für tägliche Bedienung gibt es das [Benutzerhandbuch](https://handbuch.pfarrplaner.de/benutzerhandbuch/).

Für Installation, Wartung und Updates gibt es das [Administratorhandbuch](https://handbuch.pfarrplaner.de/administratorhandbuch/).
