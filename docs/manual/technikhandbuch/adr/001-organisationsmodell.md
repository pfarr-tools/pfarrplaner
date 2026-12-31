[//]: # (TOC: 3.1 ADR 001 – Organisationsmodell)

# ADR 001: Organisationsmodell und historische Zuordnungen

- Status: angenommen (Konzept)
- Bezug: #323, #334, #335, #336, #337

## Kontext und Bestandsaufnahme

Der Pfarrplaner verwendet heute mehrere Modelle, die organisatorische,
räumliche und personelle Sachverhalte vermischen:

| Bestand | Aktuelle Rolle | Problematische Vermischung |
| --- | --- | --- |
| `City` (`cities`) | Kirchengemeinde, Organisation (`is_org`, `parent_id`), Ort, Träger von Orten (`locations`), Pfarrämtern (`parishes`), Werbekanälen (`ad_channels`), Personenrechten (`city_user`) und Sitzplätzen | Eine Zeile trägt gleichzeitig Identität, Hierarchie, Standort, Rechtsträger und Zugriffsgrenze |
| `Parish` (`parishes`) | Pfarramt / Pfarramt mit Anschrift, Kontakt, Gemeindename, Straßenbereichen (`street_ranges`) und Benutzerzuordnung (`parish_user`) | Pfarrbezirk (Zuständigkeitsraum) und Büro/Verwaltungseinheit sind nicht getrennt |
| `Location` (`locations`) | Kirche, Raum oder Veranstaltungsort mit Sitzplan, Standardzeit, Alternativort und Zusatztexten | Gebäude und Veranstaltungsort sind eine Zeile; Umzüge/Renovierungen sind nicht historisierbar |
| `City.parent_id` / `cities.is_org` | Hierarchie für Organisationen und Gemeinden | Nur eine aktuelle Baumkante, keine Gültigkeitszeiträume oder Fusionen |
| `city_user`, `parish_user` | Berechtigungen und Zuordnungen | Keine zeitlichen Zuständigkeiten; Änderungshistorie nur über allgemeines Change Tracking |
| `Pool`, `Poolmaster`, `pool_user`, `pool_user_visibility` | Personaleinsatz und Sichtbarkeit | Fachliche Einsatzplanung, keine Organisationszugehörigkeit; `groupable` ist reine Darstellung |
| `AdChannel`, Integrationen | Kanäle und Zugangsdaten hängen an `City` | Konfiguration haftet an der Gemeindeidentität statt an einem konfigurierbaren Träger |

Schreibpfade sind im Wesentlichen die CRUD-Aktionen für `City`, `Parish`,
`Location` und `Pool`, die Benutzerzuordnung in `UserController` sowie die
Adress-/Importpfade in `Parish` und `City`. Kalenderrelevante Pfade sind
Gemeindezuordnung von Gottesdiensten, Ortszuordnung, `city_service`-Pivot,
Gemeindefilter in `CalendarConnection`/`CalendarDefinition` und die
Sichtbarkeitsfilter in `Service::scopeInCities`.

## Entscheidung

1. **Organisation, Pfarrbezirk, Ort und Gebäude werden fachlich getrennt.**
   - `Organization` trägt eine stabile Identität (UUID, Typ, Name, rechtlicher
     Träger, Status) für Kirchengemeinde, Gesamtkirchengemeinde, Kirchenbezirk
     und Verbund. Hierarchie und Fusionen werden über datierte Zuordnungen und
     Nachfolgerbeziehungen abgebildet.
   - `District`/`PastoralDistrict` beschreibt einen Pfarrbezirk bzw.
     Zuständigkeitsraum mit zeitlich gültigen Grenzen und Zuordnungen zu
     Organisationen. `Parish` bleibt als Anschrift/Kontaktstelle des
     Pfarramts erhalten und verweist auf Bezirk und Träger.
   - `Location` bleibt der Ort für Veranstaltungen. Gebäude- und Raumdaten
     (Adresse, Bauzustand, Umzug) werden als eigene `Building`/`Room`-Sicht
     oder als historisierte Ortsattribute geführt; die bestehende
     `locations`-Tabelle bleibt in der Übergangszeit kompatibel.
2. **Zeitliche Zuständigkeiten sind eigene, datierte Beziehungen.**
   Zuordnungen zwischen Organisationen, Bezirken, Orten und Personen erhalten
   `valid_from`/`valid_to` (Laravel-Pivots mit Zeitfenster, keine
   konkurrierenden domäneneigenen Verknüpfungstabellen). Eine Fusion schließt
   alte Zuordnungen und verweist über `successor_organization_id` auf die neue
   Identität; historische Termine, Dokumente und Kalenderfilter bleiben den
   alten Identitäten zugeordnet.
3. **Zugriffsschutz bleibt eine eigene Schicht.**
   Die heute an `city_user`/`parish_user` hängenden Rechte werden in #337 als
   kontextbezogene Autorisierung (Capability, Scope, Objekt, Feld, Zeit und
   öffentliche Darstellung) modelliert. Pools bleiben Einsatzplanung und
   erzeugen keine Organisationsrechte.
4. **Integrationen werden an Konfigurationsträger gebunden.**
   Werbekanäle, YouTube-/KonfiApp-/CommuniApp-Zugänge hängen an einer
   Organisation oder einem Ort als Konfigurationsträger, nicht an einer
   austauschbaren Anzeigezeile. Geheimnisse bleiben in geschützten Feldern und
   werden nicht in Historien oder Kalenderprojektionen übernommen.
5. **Kalender und andere Lesemodelle konsumieren stabile Identitäten.**
   Kalenderdefinitionen, Kalendereinträge und Exporte referenzieren
   Organisations-/Orts-IDs langfristig als stabile Schlüssel; Anzeigenamen
   werden bei Bedarf aus dem aktuellen oder historischen Stand aufgelöst.

## Datenmodell-Skizze (Ziel)

```text
organizations (id, uuid, type, name, legal_name, valid_from, valid_to,
               successor_organization_id, ...)
organization_relations (id, parent_organization_id, child_organization_id,
                        relation_type, valid_from, valid_to)
districts (id, uuid, name, type, ...)
district_organization (district_id, organization_id, valid_from, valid_to, role)
parishes (id, district_id, organization_id, contact fields, ...)  # Pfarramt
locations (id, organization_id, building_id, name, ...)
buildings (id, uuid, address, ...)                               # optional, schrittweise
organization_user (organization_id, user_id, role, valid_from, valid_to)
district_user (district_id, user_id, role, valid_from, valid_to)
pools / pool_user (bleiben Einsatzplanung; optional zeitliche Mitgliedschaft)
ad_channels / Integrationen: owner_type/owner_id oder explizite Fremdschlüssel
```

## Migrationsplan (schrittweise, ohne Big-Bang)

1. **Phase A – Schattenmodell:** Neue Tabellen `organizations`, `districts`,
   `organization_relations`, `district_organization`, `organization_user`,
   `district_user` anlegen; bestehende Tabellen und APIs bleiben unverändert.
2. **Phase B – Backfill:** Jede `City` erzeugt eine `Organization`
   (`legacy_city_id` für Rückverfolgbarkeit), jede `Parish` einen `District`
   plus Pfarramtszuordnung, jede `Location` einen Organisationsverweis.
   Bestehende `city_user`/`parish_user` werden mit offenem `valid_from` und
   dokumentiertem `valid_to` übernommen; Konflikte werden geloggt und manuell
   entschieden.
3. **Phase C – Kompatibilität:** Adapter/Accessoren lesen bei fehlenden neuen
   Datensätzen den Legacy-Bestand; neue Schreibpfade schreiben in beide
   Strukturen (Dual-Write in Transaktion), mit Vergleichsjob für Abweichungen.
4. **Phase D – Umstellung der Leser:** Kalenderdefinitionen, Kalender-Query,
   Filter, Verwaltungsansichten, Benutzerverwaltung und Integrationen stellen
   schrittweise auf die neuen Identitäten um. Feature-Flags erlauben
   Rückfall auf Legacy-Lesen.
5. **Phase E – Historie und Fusionen:** Fusionen/Umbenennungen werden über
   Nachfolgerbeziehungen und datierte Zuordnungen abgebildet; ein Werkzeug
   prüft, dass keine Termine, Dokumente oder Kalenderdefinitionen auf
   gelöschte Identitäten zeigen.
6. **Phase F – Ablösung:** Erst wenn alle Verbraucher umgestellt und
   Regressionstests grün sind, werden Legacy-Felder (`cities.is_org`,
   `parent_id`) und alte Pivots nach dokumentierter Übergangsfrist entfernt.

Jede Phase ist rückwärtskompatibel, einzeln deploybar und durch Tests für
Fusion, Vertretung, historische Zuordnung, Berechtigungsentzug und
Kalenderfilter abzusichern. Bestehende Datenbankmigrationen werden nicht
umgeschrieben; neue Migrationen sind vorwärts- und rückwärtsgerichtet.

## Konsequenzen und offene Punkte

- Die Trennung beseitigt die Doppelrolle der Gemeindezeile, erhöht zunächst
  die Anzahl der Tabellen und erfordert einen sauberen Backfill.
- Kalenderrelevante Teile (Organisationszuordnung, Ortszuordnung, Zuständigkeit)
  werden in #336 vor der Kalenderrevision umgesetzt; #337 definiert die
  Autorisierungsmatrix und setzt die Trennung von öffentlicher Darstellung
  und internen Rechten um.
- Die genaue Ausgestaltung von Gebäuden/Räumen sowie eine eventuelle
  Zusammenführung von Bezirks- und Pfarramtsmodellen wird in einem Folge-ADR
  geklärt, sobald die Schattenmodelle mit Echtdaten verglichen wurden.
