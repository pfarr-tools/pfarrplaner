[//]: # (TOC: 3. Anmeldung und Benutzerkonto)

# Anmeldung und Benutzerkonto

Dieses Kapitel erklärt, wie Sie sich mit einem Passkey oder einem einmaligen Anmeldelink anmelden und sich wieder abmelden.

Pfarrplaner ist nicht öffentlich zugänglich wie eine normale Website. Sie benötigen ein persönliches Konto, damit sichtbar ist, wer welche Gottesdienste, Dienste oder Daten bearbeiten darf. Eine eigene Registrierung ist nicht möglich; Ihre Administration richtet Ihr Konto ein.

---

## Anmelden

Wenn Sie die Adresse von Pfarrplaner in Ihrem Browser aufrufen, erscheint zunächst die Anmeldeseite. Dort gibt es zwei Möglichkeiten:

1. **Mit Passkey anmelden**: Wählen Sie diese Schaltfläche. Bestätigen Sie die Anmeldung mit der Geräte-PIN, dem Fingerabdruck, der Gesichtserkennung oder einer anderen Geräteverifikation. Eine E-Mail-Adresse müssen Sie dafür nicht eingeben.
2. **Anmeldelink per E-Mail erhalten**: Geben Sie Ihre Konto-E-Mail-Adresse ein und fordern Sie den Link an. Prüfen Sie Ihr Postfach und gegebenenfalls den Spam-Ordner. Öffnen Sie den Link in der E-Mail und wählen Sie auf der Bestätigungsseite **Jetzt anmelden**.

Nach dem Absenden der E-Mail-Adresse zeigt Pfarrplaner eine Bestätigung mit den nächsten Schritten. Sie können dort auch die Anmeldung mit einer anderen E-Mail-Adresse beginnen. Aus Sicherheitsgründen erhalten bekannte und unbekannte Adressen dieselbe Rückmeldung.

Ein Anmeldelink ist zehn Minuten gültig und kann nur einmal verwendet werden. Wenn er abgelaufen ist oder bereits verwendet wurde, fordern Sie einen neuen an. E-Mail-Programme prüfen Links manchmal automatisch. Die Anmeldung wird deshalb erst abgeschlossen, wenn Sie auf der Bestätigungsseite ausdrücklich **Jetzt anmelden** wählen.

Passkeys funktionieren nur über eine sichere HTTPS-Verbindung. Falls Ihr Browser oder Gerät die Passkey-Anmeldung nicht unterstützt, können Sie den Anmeldelink per E-Mail verwenden.

### Anmeldung mit Authenticator-App

Wenn für Ihr Konto eine Authenticator-App eingerichtet ist, erscheint nach dem E-Mail-Link eine zusätzliche Abfrage. Geben Sie den aktuellen sechsstelligen Code aus Ihrer App ein. Alternativ können Sie einen Recovery-Code verwenden; jeder Recovery-Code gilt nur einmal. Die Codeabfrage läuft nach fünf Minuten ab. Danach fordern Sie einen neuen Anmeldelink an.

Eine Passkey-Anmeldung benötigt keine zusätzliche Codeabfrage aus der Authenticator-App.

Nach erfolgreicher Anmeldung werden Sie zu der Startansicht weitergeleitet, die für Ihr Konto eingestellt ist. Häufig ist das die [Startseite](startseite.md), manchmal auch direkt der [Kalender](kalender.md) oder ein anderes Modul.

### Zusätzliche Kontosicherung

Wenn Sie sich per E-Mail-Link anmelden und noch keinen Passkey oder keine Authenticator-App eingerichtet haben, führt Pfarrplaner Sie zu einer Seite, die beide Möglichkeiten erklärt und die Einrichtung direkt startet. Sie können **Später erinnern** wählen; dann ist die Anwendung bis zum Ende der aktuellen Sitzung nutzbar. Der Hinweis erscheint bei einer späteren passenden Anmeldung erneut: bei den ersten vier Anmeldungen und danach frühestens 14 Tage nach der letzten Anzeige.

Ein Passkey oder eine bestätigte Authenticator-App genügt, damit dieser Hinweis nicht mehr erscheint. Sie können die Einrichtung jederzeit im Profil unter **Einstellungen → Sicherheit** beginnen.

Wenn Ihre Administration eine wichtige Mitteilung hinterlegt hat, erscheint direkt nach der Anmeldung zusätzlich ein Hinweisfenster über der eigentlichen Seite. So können Änderungen angekündigt werden, die alle Benutzerinnen und Benutzer oder nur bestimmte Gruppen betreffen.

Das Hinweisfenster enthält diese Schaltflächen:

- **Später**: Blendet die Mitteilung für die aktuelle Anmeldung aus. Nach einer späteren Anmeldung kann sie erneut erscheinen.
- **Nicht wieder anzeigen**: Versteckt diese Mitteilung dauerhaft für Ihr Benutzerkonto, sofern diese Option angeboten wird.

> **Tipp:** Schützen Sie Ihr Gerät mit einer Bildschirmsperre und melden Sie sich auf gemeinsam genutzten Computern nach der Nutzung ab.

---

## Abmelden

Melden Sie sich ab, wenn Sie Pfarrplaner nicht mehr nutzen – besonders auf gemeinsam genutzten Computern.

1. Klicken Sie oben rechts auf Ihren **Namen**.
2. Klicken Sie im Dropdown-Menü auf **Abmelden**.

Sie werden dann zurück zur Anmeldeseite weitergeleitet. Lokal im Browser gespeicherte, noch nicht synchronisierte Entwürfe aus den Kasualieneditoren werden dabei entfernt.

---

## Probleme beim Anmelden?

Wenn Sie keinen Zugriff mehr auf Ihr E-Mail-Postfach, Ihre Passkeys und Ihre Recovery-Codes haben, wenden Sie sich über einen bereits bekannten Kontaktweg an Ihre Administration. Sie muss Ihre Identität außerhalb von Pfarrplaner prüfen. Teilen Sie Anmeldelinks und Recovery-Codes niemals mit anderen Personen.

---

## Verwandte Kapitel

- [Persönliche Einstellungen](einstellungen.md): Profil, Sicherheit und Benachrichtigungen verwalten
- [Startseite](startseite.md): Persönliche Übersicht nach der Anmeldung
- [Kalender](kalender.md): Gottesdienste und Veranstaltungen im Monatsüberblick
- [Administration](administration.md): Benutzerkonten verwalten, falls Sie Administratorrechte haben

## Wenn die Passkey-Einrichtung scheitert

Die Fehlermeldung zeigt, ob die Vorbereitung, die Abfrage auf dem Gerät oder die anschließende Serverprüfung gescheitert ist. Bei Abbruch oder Zeitüberschreitung können Sie im geöffneten Dialog erneut **Einrichten** wählen. Bestätigen Sie die Geräteabfrage möglichst innerhalb einer Minute.

Prüfen Sie bei Geräteproblemen die Bildschirmsperre und den eingerichteten Passkey-Anbieter. Unter Windows können Sie im Systemdialog gegebenenfalls **Auf andere Weise speichern** wählen. Bietet Android nur USB oder NFC an, prüfen Sie den Passkey-Anbieter in den Geräteeinstellungen und versuchen Sie einen anderen aktuellen Browser. Die verfügbaren Möglichkeiten bestimmt Ihr Browser zusammen mit dem Gerät.

Wenn das Problem bleibt, geben Sie Ihrer Administration die angezeigte **Diagnose-ID** und den ungefähren Zeitpunkt weiter. Teilen Sie keine PIN, Anmeldelinks oder Recovery-Codes. Die Anmeldung per E-Mail bleibt verfügbar. Auf der Einrichtungsseite können Sie **Später erinnern** wählen und die Einrichtung später im Profil erneut starten.
