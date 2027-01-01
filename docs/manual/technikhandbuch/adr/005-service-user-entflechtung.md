[//]: # (TOC: 3.5 ADR 005 – Service- und User-Modell weiter entflechten)

# ADR 005: Service- und User-Modell nach der Kalenderrevision entflechten

- Status: Entscheidung angenommen, Migration umgesetzt; Event/Worship-Trennung weiterhin zurückgestellt
- Bezug: #323, #329, #332, #333, #313, #337

## Bestand

`Service` ist heute das zentrale Fachmodell für Gottesdienste und Veranstaltungen
und bündelt zugleich:

- Stammdaten, Zeit/Ort, Liturgiebezug, Werbung (`adConfigs`), Anhänge,
  Kommentare, Sitzplätze/Buchungen,
- Teilnehmer:innen und Dienstanfragen (`participants`, `pastors`,
  `organists`, `sacristans`, `ministryRequests`),
- Kalendererzeugung (`HasDAVCalendarItems`, `Occurence`,
  `EventRecurrenceObserver`, `getCalendarItems`, `rrule`),
- Integrationen und Versandpfade (KonfiApp, YouTube-Konfiguration,
  Benachrichtigungen).

`User` bündelt Profil/Sicherheit, Rollen und Gemeinderechte, Urlaubs-
zuständigkeiten, Sitzplatz-/Benachrichtigungseinstellungen sowie
Kalenderverbindungen (`calendarConnections`) und Kalender-Abonnements. Die
bestehenden Architektur-Baselines dokumentieren die gewachsenen Kanten
zwischen `Models`, `Services`, `Events` und Ausgabemodulen.

## Entscheidung

1. **Keine vorschnelle Event/Worship-Schema-Trennung.** Vor einer
   Datenanalyse, die Beziehungen zu Kasualien, Liturgie, Werbung, Sitzplätzen
   und Serien berücksichtigt, wird `Service` nicht in getrennte führende
   Tabellen aufgeteilt. Die Entscheidung wird als eigener ADR-Nachtrag nur bei
   nachweisbarem Nutzen getroffen.
2. **Lesemodelle und Projektionen bleiben abgeleitet.** Kalenderdaten laufen
   über `CalendarProjector`/`CalendarEntry`; `Service` bleibt führend und
   verliert langfristig die DAV-/Occurrence-Erzeugungslogik zugunsten der
   Projectors und Adapter.
3. **Fachliche Verantwortlichkeiten werden als Services extrahiert:**
   - Präsentation/Ausgabe (Titel-, Orts-, Beschreibungstexte) in einen
     `ServicePresentationService`,
   - Publikation/Werbung in eine Publikationsschicht (ADR 006),
   - Sitzplätze/Buchungen über bestehende `Seating`-Services,
   - Liturgie über `LiturgyService`/`Liturgy`-Module,
   - Zuständigkeiten/Teilnehmende über `CalendarAccessEvaluator` und
     Organisationsmodelle.
4. **`User` wird auf Identität/Sicherheit und Zugriffsscope reduziert.**
   Kalenderverbindungen, Benachrichtigungswünsche und fachliche Zuständigkeiten
   werden über dedizierte Services/Beziehungen angesprochen. Policies bleiben
   die Autoritätsquelle.
5. **Baseline-Kanten gezielt abbauen.** Jede Migration ergänzt zuerst
   Charakterisierungstests, reduziert dann genau eine Kante in der
   Architektur-Baseline und aktualisiert die Dokumentation.

## Umsetzungsstand

Die schrittweise Migration ist abgeschlossen, ohne die API- und Datenverträge zu
brechen. Die bisherigen Modellmethoden bleiben als dünne Delegationen erhalten;
die Verantwortlichkeiten liegen in injizierbaren Diensten:

1. `ServicePresentationService` kapselt Titel-, Beschreibungs-, Orts-, Zeit- und
   Kasualienformatierung.
2. `ServiceBroadcastService` und `ServiceQrCodeService` kapseln
   YouTube-/Streaming-Metadaten sowie die nachträgliche KonfiApp-QR-Erzeugung.
3. `ServicePublicationService` synchronisiert Werbeeinstellungen über die
   expliziten AdConfig-Verträge; `AdScheduleService` löst zeitliche
   Werbeläufe aus `Occurence` heraus. Die Baseline-Kante `Calendar -> Ads`
   entfällt.
4. `ServiceParticipantService` verwaltet Mitwirkende, Dienste, Credits und
   Predigtbedarf; `ServiceOfferingService` ermittelt Standard- und
   Sonderopfer; `ServiceSeatingService` wählt Sitzplatzmodelle und
   Kapazitätswerte; `ServiceLiturgyService` löst liturgische Informationen und
   Prediger:innen auf; `ServiceRelatedCityService` synchronisiert zusätzliche
   Gemeinden.
5. `UserSubscriptionService` verwaltet Gemeinde-Abonnements und
   Benachrichtigungsabfragen; `UserLeaveService` kapselt Abwesenheiten,
   Vertretungen, Poolverantwortung und Verfügbarkeit; `UserAccessService`
   bündelt Gemeindeberechtigungen und Schreibzugriffe; `UserMergeService`
   überträgt Konten und Zuordnungen; `UserCalendarConnectionService`,
   `UserCommentService` und `UserParishService` kapseln die
   Kompatibilitätsbeziehungen; `SettingsService` stellt die
   Einstellungsbeziehung bereit.
6. Die Event/Worship-Schemaentscheidung bleibt wie beschrieben zurückgestellt:
   Vor einer Datenanalyse mit Kasualien-, Liturgie-, Werbe-, Sitzplatz- und
   Serienbeziehungen wird keine führende Event-Tabelle eingeführt.

Die Charakterisierungs- und Regressionstests liegen in
`ServicePresentationServiceFeatureTest`, `ServiceBroadcastServiceFeatureTest`,
`ServiceParticipantServiceFeatureTest`, `ServiceOfferingServiceFeatureTest`,
`ServiceSeatingServiceFeatureTest`, `ServicePublicationServiceFeatureTest`,
`ServiceQrCodeIntegrationFeatureTest`, `ServiceLiturgyServiceFeatureTest`,
`ServiceRelatedCityServiceFeatureTest`, `UserSubscriptionServiceFeatureTest`,
`UserLeaveServiceFeatureTest`, `UserAccessServiceFeatureTest`,
`UserRelationServicesFeatureTest` und den bestehenden Aktions-, Merge- und
CRUD-Tests.

## Konsequenzen

Die Migration bleibt inkrementell und testbar; Datenmodelle und APIs bleiben
kompatibel. Der größte Nutzen entsteht durch klarere Verantwortlichkeiten und
reduzierte zyklische Abhängigkeiten, nicht durch eine vorschnelle
Tabellenaufteilung.
