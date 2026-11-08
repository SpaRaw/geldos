# Geldos – Anforderungen

Stand: 2026-11-08. Die Verweise `(R…)` beziehen sich auf die Nummern der ursprünglichen Anforderungsliste.

## 1. Ziel & Rahmen

- **Zweck:** Private Finanz-App: eigene Konten und Budget verwalten, Ausgaben mit Freunden teilen und ausgleichen.
- **Zielgruppe:** Privat / Freundeskreis, kleine Nutzerzahl, selbst gehostet.
- **Sprache der Oberfläche:** Deutsch und Englisch (i18n von Anfang an).
- **Währung:** Nur EUR, Beträge mit 2 Nachkommastellen.

## 2. Stack & Architektur

| Bereich       | Entscheidung |
|---------------|--------------|
| Backend       | PHP 8.5, Laravel, REST-API |
| Auth (API)    | Laravel Sanctum (SPA-Cookie-Auth) |
| Datenbank     | MySQL (bei Hetzner gehostet) |
| Frontend      | React-SPA, getrennt von Laravel, UI mit **shadcn/ui** (R37) |
| App-Typ       | **PWA**: installierbar auf Handy und Desktop, eine Codebasis |
| Mail          | Hetzner-SMTP |
| Hosting       | Hetzner Managed Server (siehe Kapitel 9) |

- Die SPA wird lokal gebaut und als statische Seite unter `app.sparaw.de` ausgeliefert, die API läuft unter `api.sparaw.de` (Entscheidung 2026-11-05). Beide liegen auf derselben Site `sparaw.de`: Die Sanctum-Cookie-Auth läuft per CORS mit Credentials (nur für die App-Origin) und dem Cookie-Domain `.sparaw.de`.
- Keine native App und keine Bankanbindung.

## 3. Begriffe

| Begriff | Bedeutung |
|---------|-----------|
| **Privatkonto** | Virtuelles Konto eines Nutzers. Es bildet ein echtes Konto nur von Hand ab (keine Bankanbindung) und kann über Kartenendziffern echten Karten zugeordnet werden. Ein Nutzer kann mehrere haben. |
| **Hauptkonto** | Das Privatkonto, das bei der Registrierung automatisch angelegt wird. |
| **Gemeinschaftskonto** | Gruppe befreundeter Nutzer, die Ausgaben teilt. Es hält nur dann eigenes Geld, wenn seine Gemeinschaftskasse aktiv ist. |
| **Gemeinschaftskasse** | Optionales Guthaben eines Gemeinschaftskontos, das ein echtes gemeinsames Bankkonto abbildet („Kasse“). Was die Kasse bezahlt, erzeugt keine Schulden (GEM-16). |
| **Einzahlung** | Geldbewegung vom eigenen Privatkonto in die Gemeinschaftskasse (GEM-18). |
| **Auszahlung** | Geldbewegung aus der Gemeinschaftskasse auf das eigene Privatkonto (GEM-18). |
| **Kartenendziffern** | Die letzten 4 Ziffern einer Karte, die einem Privatkonto oder einer Gemeinschaftskasse zugeordnet ist (KON-07, GEM-22). |
| **Anteil** | Der Teil einer Gemeinschaftstransaktion, der auf ein Mitglied entfällt. |
| **Ausgleich** | Berechnung und Begleichung der Schulden in einem Gemeinschaftskonto (früher „Abrechnung“, R18/R19). |
| **Ausgleichszahlung** | Eine konkrete Zahlung „A zahlt B x €“, die beim Ausgleich entsteht. |
| **Offener Eintrag** | Ausgabe in einem Gemeinschaftskonto, deren Zahler noch nicht feststeht („anonymer“ Eintrag, GEM-10). |
| **Übernehmen** | Ein Mitglied erklärt sich zum Zahler eines offenen Eintrags („claimen“, GEM-12). |
| **Umbuchung** | Geldbewegung zwischen zwei eigenen Privatkonten. Zählt nicht als Einnahme oder Ausgabe. |
| **Monatsbericht** | PDF-Übersicht zum Monatsende (früher „Abrechnung“, R31–R35). |

## 4. Anforderungen MVP (Phase 1)

### 4.1 Nutzer & Authentifizierung

- **AUTH-01** Ein Nutzer kann einen Account mit Username, E-Mail-Adresse und Passwort erstellen. Username und E-Mail sind eindeutig. (R1, R2)
- **AUTH-02** E-Mail-Verifizierung nach der Registrierung, Passwort-Reset per E-Mail.
- **AUTH-03** Optionale Zwei-Faktor-Authentifizierung, vom Nutzer aktivierbar: TOTP (Authenticator-App) oder Code per E-Mail. Standardmäßig aus.
- **AUTH-04** Jeder Nutzer kann ein Profilbild hochladen. (R3)
- **AUTH-05** Bei der Registrierung wird automatisch ein Hauptkonto angelegt. (R4)
- **AUTH-06** Einstellungen: Sprache (DE/EN), PayPal.me-Name (optional), Zielkonto für Gemeinschaftstransaktionen (siehe 4.6).
- Nicht vorgesehen: Social Login, Passkeys.

### 4.2 Freunde

- **FRE-01** Jeder Nutzer hat einen eindeutigen QR-Code. Er enthält einen Freundschafts-Link mit Token, nicht die Nutzer-ID. (R5)
- **FRE-02** **QR-Scan vor Ort:** Ein Nutzer scannt mit der Kamera den QR-Code eines anderen. Die Freundschaft besteht danach sofort für beide. (R6)
- **FRE-03** **Freundschafts-Link:** Der QR-Code bzw. Link kann geteilt werden (z. B. per WhatsApp). Wer den Link öffnet, sendet eine Freundschaftsanfrage, die der Link-Inhaber bestätigen muss.
- **FRE-04** Ein Nutzer kann seinen QR-Code bzw. Link neu erzeugen. Der alte wird dadurch ungültig.
- **FRE-05** Freunde können entfernt werden. Bestehende Gemeinschaftskonten bleiben davon unberührt.
- Nicht vorgesehen: Suche nach Username.

### 4.3 Privatkonten

- **KON-01** Ein Nutzer kann mehrere virtuelle Privatkonten anlegen, umbenennen und archivieren, z. B. Girokonto, Bargeld, Sparkonto. (R4)
- **KON-02** Das Hauptkonto kann nicht gelöscht werden.
- **KON-03** Beim Anlegen kann ein Startsaldo angegeben werden. Der Kontostand ergibt sich aus Startsaldo + Transaktionen.
- **KON-04** Umbuchungen zwischen eigenen Privatkonten sind möglich. Einzahlungen in eine Gemeinschaftskasse regelt GEM-18.
- **KON-05** Für jedes Konto gibt es eine Liste aller Transaktionen, filterbar nach Zeitraum und Kategorie. (R11)
- **KON-06** Das Datenmodell soll später weitere Kontotypen zulassen, z. B. Investment/Depot (siehe Kapitel 6).
- **KON-07** Einem Privatkonto können mehrere Kartenendziffern zugeordnet werden, z. B. für mehrere Karten oder die abweichende Nummer von Apple Pay und Google Pay. Sie dienen nur dazu, das Konto beim Scan zu erkennen (OCR-07).
- **KON-08** Format: genau 4 Ziffern, als Text gespeichert (führende Nullen bleiben erhalten). Pro Konto eindeutig. Dieselben Ziffern dürfen auf mehreren Konten stehen; der Scan wählt dann nichts vor.
- **KON-09** Die Kartenendziffern eines Privatkontos sieht nur sein Besitzer. Sie gehen nie an andere Nutzer.

### 4.4 Transaktionen & Kategorien

- **TRA-01** Felder einer Transaktion: Typ (Einnahme / Ausgabe / Umbuchung), Betrag, Datum, Beschreibung, Kategorie, Konto. (R10)
- **TRA-02** Transaktionen können in Privat- und Gemeinschaftskonten erstellt werden. (R8)
- **TRA-03** Ein Nutzer kann seine eigenen Transaktionen bearbeiten und löschen.
- **TRA-04** **Kategorien:** Es gibt eine globale Kategorienliste für alle Nutzer und Konten. Die Eingabe erfolgt per Autocomplete. Wird ein Name eingegeben, der noch nicht existiert, wird die Kategorie neu angelegt. Groß- und Kleinschreibung wird beim Abgleich ignoriert, damit keine Duplikate entstehen. (R16)
- **TRA-05** **Wiederkehrende Transaktionen** sind möglich, mit Intervall **monatlich** oder **jährlich**, Startdatum und optionalem Enddatum. Sie werden vom Scheduler automatisch erstellt, in Privat- und Gemeinschaftskonten. (R22)

### 4.5 Gemeinschaftskonten

- **GEM-01** Ein Nutzer kann mit Freunden ein Gemeinschaftskonto erstellen. Eingeladen werden können nur Freunde des Einladenden. (R7)
- **GEM-02** **Rechte:** Alle Mitglieder können Transaktionen anlegen und Freunde einladen. Bearbeiten und Löschen darf jedes Mitglied nur die eigenen Transaktionen. (R17)
- **GEM-03** **Zahler:** Beim Erfassen wird gewählt, welches Mitglied bezahlt hat (Standard: man selbst). Bearbeitungsrechte hat derjenige, der die Transaktion erfasst hat.
- **GEM-04** **Aufteilung:** Gleichmäßig (Standard), in absoluten Beträgen oder prozentual. Es wird gewählt, welche Mitglieder beteiligt sind. Die Summe muss dem Gesamtbetrag bzw. 100 % entsprechen. (R9)
- **GEM-05** **Saldo-Übersicht:** Jedes Mitglied sieht, wie viel es jedem anderen schuldet und wie viel die anderen ihm schulden. (R20)
- **GEM-06** **Ausgleich:** Die App berechnet die Ausgleichszahlungen mit möglichst wenigen Überweisungen. Bezahlt wird außerhalb der App. Der Zahler markiert die Zahlung als „bezahlt“, der Empfänger bestätigt den Erhalt.
- **GEM-07** Hat der Empfänger einen PayPal.me-Namen hinterlegt, wird beim Ausgleich ein PayPal.me-Link mit dem Betrag angezeigt.
- **GEM-08** **Ausgleichsmodus** pro Gemeinschaftskonto einstellbar (R18):
  - *Manuell:* Ein Mitglied löst den Ausgleich per Knopfdruck aus. (R19)
  - *Automatisch:* Der Ausgleich wird zum Monatsende berechnet und die Mitglieder werden benachrichtigt.
- **GEM-09** Ein Mitglied kann das Gemeinschaftskonto nur verlassen, wenn sein Saldo 0 € beträgt. Der Kassenstand zählt dabei nicht (GEM-21).

**Offene Einträge (Zahler offen, #236)**

- **GEM-10** Eine einmalige Ausgabe kann mit Zahler „offen“ erfasst werden. Betrag, Datum, Kategorie, Beschreibung und Aufteilung werden wie sonst erfasst. Nicht möglich für Einnahmen und wiederkehrende Transaktionen.
- **GEM-11** Solange der Zahler offen ist, zählt der Eintrag nirgends: nicht in den Salden (GEM-05), nicht im Ausgleich, keine Spiegelung ins Privatkonto (VER-01), nicht in den Auswertungen (VER-04, DAS-01, DAS-03). Die Liste zeigt „Zahler offen“ und wer den Eintrag erfasst hat.
- **GEM-12** Jedes Mitglied kann einen offenen Eintrag übernehmen („Ich habe bezahlt“). Der erste gewinnt. Der Übernehmende wird Zahler, ab dann zählt der Eintrag wie jede Ausgabe (Spiegelung ins Zielkonto des Übernehmenden, ursprüngliches Datum). Er kann die Übernahme zurückgeben; der Eintrag ist dann wieder offen und die Spiegelung entfällt.
- **GEM-13** Rechte: Vor der Übernahme bearbeitet und löscht nur der Ersteller. Er kann einen Zahler eintragen (der Eintrag wird normal) oder eine eigene Ausgabe wieder auf „offen“ stellen. Nach der Übernahme bearbeitet und löscht nur der Übernehmende, alles außer dem Zahler.
- **GEM-14** Ein manueller Ausgleich ist gesperrt, solange offene Einträge existieren. Der automatische Ausgleich zum Monatsende lässt sie aus; nach der Übernahme fließen sie in den nächsten Ausgleich ein.
- **GEM-15** Wer an einem offenen Eintrag beteiligt ist, kann das Gemeinschaftskonto nicht verlassen (ergänzt GEM-09).

**Gemeinschaftskasse**

- **GEM-16** Jedes Mitglied kann für ein Gemeinschaftskonto eine Gemeinschaftskasse aktivieren (höchstens eine pro Gemeinschaftskonto), mit optionalem Startsaldo. Kassenstand = Startsaldo + Einzahlungen − Auszahlungen + Einnahmen − Ausgaben der Kasse. Alle Mitglieder sehen den Kassenstand und alle Buchungen. Deaktivieren geht nur bei Kassenstand 0 €; bestehende Buchungen bleiben erhalten.
- **GEM-17** Ist die Kasse aktiv, kann sie beim Erfassen als Zahler gewählt werden (ergänzt GEM-03), auch für Einnahmen und wiederkehrende Transaktionen. Die Aufteilung folgt GEM-04. Solche Buchungen zählen nicht in den Salden (GEM-05) und nicht im Ausgleich (GEM-06) und werden nicht ins Privatkonto gespiegelt. Der eigene Anteil zählt in den Kategorie-Statistiken (VER-04). Bearbeiten und löschen darf der Ersteller. Er kann auch einen eigenen offenen Eintrag auf die Kasse setzen (GEM-13).
- **GEM-18** **Einzahlung und Auszahlung:** Jedes Mitglied bucht nur die eigenen, von bzw. auf ein eigenes Privatkonto (Standard: Zielkonto, VER-05). Beide sind auch wiederkehrend möglich (TRA-05). Bearbeiten und löschen darf nur der Buchende. In Kategorie-Statistiken zählen sie weder als Einnahme noch als Ausgabe.
- **GEM-19** Die Kasse zeigt pro Monat die Einzahlungen und Auszahlungen jedes Mitglieds. Ungleiche Beiträge erzeugen weder Schulden noch Warnungen.
- **GEM-20** Der Kassenstand darf negativ werden. Die App warnt, blockiert die Buchung aber nicht, weil Buchungen in anderer Reihenfolge erfasst werden können als die echten Zahlungen.
- **GEM-21** Der Kassenstand hindert nicht am Verlassen. Die Bestätigung zeigt den Kassenstand und schlägt eine Auszahlung vor; das Geld bleibt in der Kasse. Das letzte Mitglied kann erst bei Kassenstand 0 € verlassen.
- **GEM-22** Der Kasse können mehrere Kartenendziffern zugeordnet werden (Format wie KON-08). Alle Mitglieder sehen und ändern sie.

### 4.6 Gemeinschaftskonto ↔ Privatkonto (R21)

Alle Ausgaben und Einnahmen aus Gemeinschaftskonten erscheinen im Privatkonto, außer die Gemeinschaftskasse hat sie bezahlt (GEM-17). Es gelten zwei Sichten:

**Kontostand = tatsächlicher Geldfluss (Cashflow)**

- **VER-01** Bezahlt ein Nutzer eine Gemeinschaftsausgabe, erscheint der volle Betrag als Ausgabe in seinem Privatkonto.
- **VER-02** Erhält er eine Ausgleichszahlung, erscheint sie als Einnahme und ist als *Rückerstattung* markiert. Leistet er eine Ausgleichszahlung, erscheint sie als Ausgabe.
- **VER-03** Bezahlt ein anderes Mitglied, ändert sich der eigene Kontostand erst, wenn man selbst die Ausgleichszahlung leistet.

**Auswertungen = eigener Anteil** (Dashboard, Diagramme, Monatsbericht)

- **VER-04** Kategorie-Statistiken zählen nur den eigenen Anteil, im Monat der ursprünglichen Ausgabe. Rückerstattungen zählen nicht als Einnahme.

> Beispiel: Ich bezahle ein Abendessen für 90 €, mein Anteil ist 30 €.
> Kontostand: −90 €, später +60 € (Rückerstattung).
> Statistik: 30 € in der Kategorie „Restaurant“, keine Einnahme.

- **VER-05** **Zielkonto:** Standard ist das Hauptkonto. In den Einstellungen des Gemeinschaftskontos kann jedes Mitglied ein anderes eigenes Privatkonto festlegen. Erkennt der Scan eine eigene Karte, gilt für diese Ausgabe deren Konto (OCR-07).
- **VER-06** Die gespiegelten Einträge im Privatkonto sind mit der Gemeinschaftstransaktion verknüpft. Bearbeitet werden sie nur dort.
- **VER-07** Einzahlungen und Auszahlungen (GEM-18) ändern den Kontostand des gewählten Privatkontos sofort. Die Einträge dort sind mit der Kassenbuchung verknüpft und werden nur dort bearbeitet.

> Beispiel Gemeinschaftskasse: Beide zahlen je 1.000 € ein. Die Miete von 1.200 € läuft über die Kasse. Am nächsten Tag kaufe ich mit meiner privaten Karte für 100 € ein (Anteil je 50 %).
> Kontostand: −1.000 €, −100 €, später +50 € (Rückerstattung). Kasse: 2.000 € − 1.200 € = 800 €.
> Schulden: nur die 50 € aus dem Einkauf.
> Statistik: 600 € in der Kategorie „Miete“, 50 € in der Kategorie „Lebensmittel“.

### 4.7 Sparziele

- **SPA-01** Ein Nutzer kann Sparziele anlegen mit Name, Zielbetrag, Enddatum, monatlicher Sparrate (manuell festgelegt) und einem verknüpften Privatkonto. (R23, R24)
- **SPA-02** Der aktuelle Betrag eines Sparziels entspricht dem Saldo des verknüpften Kontos. Gespart wird per Umbuchung auf dieses Konto. Ein Konto gehört zu höchstens einem Sparziel. (R24)
- **SPA-03** Sparziele werden im Dashboard mit Fortschritt angezeigt. (R25)

### 4.8 Dashboard & Auswertungen

- **DAS-01** **Freies Geld** für den aktuellen Monat: `Einnahmen − (Ausgaben + Summe der monatlichen Sparraten + Netto-Einzahlungen)`. Grundlage ist die Anteil-Sicht (4.6), ohne Anteile an Buchungen der Gemeinschaftskasse. Netto-Einzahlungen sind die eigenen Einzahlungen minus Auszahlungen des Monats (GEM-18). Umbuchungen und Rückerstattungen zählen nicht. (R26)
- **DAS-02** Die Sparziele werden im Dashboard angezeigt. (R25)
- **DAS-03** Ein Diagramm zeigt Einnahmen und Ausgaben pro Kategorie. Der Zeitraum ist wählbar, Standard ist der aktuelle Monat. (R36) Anteile an Buchungen der Gemeinschaftskasse zählen hier mit, deshalb weicht das Diagramm bewusst vom Freien Geld ab.

### 4.9 Benachrichtigungen (MVP: nur In-App)

- **NOT-01** In der App gibt es eine Liste mit Benachrichtigungen zu folgenden Ereignissen: Freundschaftsanfrage, Einladung in ein Gemeinschaftskonto, neue Transaktion, die mich betrifft, Ausgleich berechnet, Zahlung als bezahlt markiert, Zahlung bestätigt. Für offene Einträge (GEM-10, GEM-12): neuer offener Eintrag (an alle Mitglieder außer dem Ersteller), Eintrag übernommen (an Ersteller und Beteiligte außer dem Übernehmenden), Übernahme zurückgegeben (an den Ersteller, außer er gibt selbst zurück). Für die Gemeinschaftskasse: neue Einzahlung oder Auszahlung (an alle anderen Mitglieder).

### 4.10 Oberfläche & Bedienung

- **UI-01** Die Oberfläche nutzt shadcn/ui. (R37)
- **UI-02** Mobile-first und responsiv, für Mobilgeräte optimiert. (R27)
- **UI-03** Auch am Desktop voll nutzbar. (R30)
- **UI-04** Als PWA installierbar (Manifest, Icons). Der Offline-Modus folgt in Phase 2.
- **UI-05** Schnell, einfach und verständlich (R15). Ziel: Vom Dashboard aus ist eine Transaktion in höchstens 3 Schritten erfasst.
- **UI-06** Alle Texte sind übersetzbar (DE/EN).
- **UI-07** Durch den zentralen Server sind die Daten auf allen Geräten verfügbar, sobald man online ist. (R29, Basis)

## 5. Phase 2

### 5.1 OCR für Kassenzettel (R12–R14)

- **OCR-01** Die OCR läuft **lokal auf dem Gerät im Browser** (Tesseract.js). Das Bild verlässt das Gerät nicht, und die Erkennung funktioniert auch offline. Engine und Sprachdaten (Deutsch und Englisch) liefert die App selbst aus (kein CDN); der Service Worker cached sie bei der Installation vorab.
- **OCR-02** Der Kassenzettel kommt von der Kamera oder aus einer Datei: Bild oder PDF. (R13) Der Scan-Dialog zeigt eine Live-Kameraansicht (Rückkamera, am Desktop die Webcam) mit „Foto aufnehmen“ und daneben „Bild oder PDF auswählen“. Ohne Kamera oder ohne Kamerarecht bleibt die Dateiauswahl. Ein digitaler Kassenbon (PDF mit Text) wird direkt aus dem Text gelesen, ohne OCR; ein gescanntes PDF läuft durch die OCR. Beides passiert auf dem Gerät.
- **OCR-03** Erkannt werden Händlername (wird zur Beschreibung), Datum und Gesamtbetrag. (R14) Kassenzettel auf Deutsch und Englisch. Eine Kategorie wird nicht vorgeschlagen. Kartenendziffern: siehe OCR-07.
- **OCR-04** Der Nutzer prüft und korrigiert die erkannten Werte, bevor er speichert. Das Bild (beim PDF die erste Seite) wird dabei als Vorschau angezeigt. Nicht erkannte Werte: Betrag und Beschreibung bleiben leer, das Datum ist heute; am Feld steht ein Hinweis.
- **OCR-05** Einstieg: im Quick-Add, beim Erfassen einer Ausgabe im Gemeinschaftskonto und über einen eigenen Scan-Button im Dashboard (öffnet danach das Quick-Add vorausgefüllt).
- **OCR-06** Das Bild wird automatisch aufbereitet (auf eine lesbare Größe skalieren, Graustufen, lokaler Kontrast gegen Schatten und ungleichmäßiges Licht). Die Kamera liefert dafür Full HD, sofern das Gerät es kann. Es wird weder gespeichert noch hochgeladen.
- **OCR-07** **Kartenendziffern:** Der Scan liest die letzten 4 Ziffern einer maskierten Kartennummer (z. B. `****1234`) und behält keine weiteren Ziffern. Der Abgleich läuft auf dem Gerät gegen die eigenen, nicht archivierten Privatkonten und die aktiven Kassen der eigenen Gemeinschaftskonten; die erkannten Ziffern gehen nicht an den Server. Genau ein Treffer wird vorausgewählt und wie die anderen Werte geprüft (OCR-04). Bei keinem oder mehreren Treffern wird nichts vorausgewählt. Die Aufteilung leitet der Scan nie ab.
  - *Quick-Add und Scan-Button im Dashboard:* Ein Treffer auf ein Privatkonto wählt dieses Konto. Ein Treffer auf eine Kasse öffnet das Erfassen im zugehörigen Gemeinschaftskonto, mit der Kasse als Zahler und den erkannten Werten.
  - *Erfassen im Gemeinschaftskonto:* Ein Treffer auf ein eigenes Privatkonto setzt einen selbst als Zahler und bucht die Spiegelung dieser Ausgabe auf dieses Konto statt auf das Zielkonto (VER-05). Das Konto ist im Formular sichtbar und änderbar. Ein Treffer auf die Kasse dieses Gemeinschaftskontos setzt die Kasse als Zahler. Ein Treffer auf die Kasse eines anderen Gemeinschaftskontos zählt als kein Treffer.

### 5.2 Offline & Synchronisation (R28, R29)

- **OFF-01** Ein Service Worker cached App und Daten. Die Daten sind offline lesbar.
- **OFF-02** Transaktionen können offline erfasst werden. Sie landen in einer Warteschlange und werden synchronisiert, sobald wieder eine Verbindung besteht.
- **OFF-03** Bei Konflikten gewinnt die letzte Änderung (last-write-wins).

### 5.3 Monatsbericht (R31–R35)

- **BER-01** Zu jedem Monatsende wird automatisch ein Bericht erstellt. (R31)
- **BER-02** Der Bericht ist als PDF in der App einsehbar (R32) und wird per E-Mail verschickt (R33).
- **BER-03** Inhalt: alle Transaktionen, Einnahmen, Ausgaben, Sparziele (R34) und Ausgaben pro Kategorie (R35). Umfang: alle Privatkonten plus die eigenen Anteile an Gemeinschaftskonten.
- **BER-04** Das PDF wird serverseitig mit einer reinen PHP-Bibliothek erzeugt (z. B. dompdf), weil auf dem Managed Server kein Headless-Browser verfügbar ist.

### 5.4 Weitere Benachrichtigungskanäle

- **NOT-02** Web-Push (PWA, VAPID).
- **NOT-03** E-Mail-Benachrichtigungen.
- **NOT-04** Der Nutzer kann pro Kanal einstellen, welche Benachrichtigungen er erhält.

## 6. Spätere Erweiterungen (nicht eingeplant)

- Explizite Investment-Konten (Depot).

## 7. Nicht im Umfang

- Bankanbindung (FinTS/PSD2) und echte Zahlungen in der App
- Mehrere Währungen
- Native Apps (iOS/Android)
- Social Login, Passkeys
- Suche nach Username
- Erkennung einzelner Positionen auf dem Kassenzettel
- Schulden aus der Gemeinschaftskasse begleichen (Ausgleichszahlungen laufen weiter außerhalb der App, GEM-06)

## 8. Annahmen (bitte prüfen)

1. Die globale Kategorienliste gilt app-weit für alle Nutzer. Nutzer können Kategorien im MVP weder umbenennen noch löschen.
2. Das Zielkonto für Gemeinschaftstransaktionen wird pro Gemeinschaftskonto in dessen Einstellungen festgelegt.
3. Ein QR-Scan vor Ort erzeugt die Freundschaft sofort. Eine Anfrage über den geteilten Link muss der Link-Inhaber bestätigen.
4. Die Einstellungen eines Gemeinschaftskontos (Name, Ausgleichsmodus) darf jedes Mitglied ändern.
5. Eine Ausgleichszahlung gilt erst als erledigt, wenn der Empfänger sie bestätigt hat.
6. Ein Gemeinschaftskonto kann man erst bei einem Saldo von 0 € verlassen. Der Kassenstand zählt dabei nicht (GEM-21).
7. Ein Konto gehört zu höchstens einem Sparziel.
8. Profilbilder: JPG, PNG oder WebP, maximal 5 MB. Sie werden serverseitig verkleinert.

## 9. Betrieb & Deployment

- **Server:** Hetzner Managed Server ohne SSH-Zugang. Die Datenbank ist Hetzner-MySQL, E-Mails laufen über Hetzner-SMTP.
- **Deployment (manuell):** Lokal `composer install --no-dev` ausführen und die SPA bauen (`npm run build`). Das Backend inklusive `vendor/` hochladen, Document Root von `api.sparaw.de` ist `backend/public/`. Den SPA-Build (`frontend/dist/`) in das Document Root von `app.sparaw.de` hochladen. Details: `docs/deploy.md`.
- **Migrationen ohne SSH:** Ein geschützter Deploy-Mechanismus führt `php artisan migrate --force` aus, z. B. über einen einmaligen Cronjob oder eine abgesicherte Route.
- **Scheduler:** Ein Hetzner-Cronjob ruft regelmäßig `php artisan schedule:run` auf. Der Scheduler erledigt wiederkehrende Transaktionen, den automatischen Ausgleich zum Monatsende und später die Monatsberichte.
- **Queue:** Database-Treiber. Die Queue wird per Cron mit `queue:work --stop-when-empty` abgearbeitet, weil keine dauerhaft laufenden Worker möglich sind.
- **HTTPS** ist Pflicht (für beide Subdomains), sonst funktionieren PWA, Kamerazugriff, Web-Push und das `Secure`-Session-Cookie nicht.

## 10. Offene Punkte / Risiken

- **PHP 8.5** auf dem Hetzner Managed Server: Verfügbarkeit prüfen.
- **Cron:** Kleinstes Intervall auf dem Managed Server prüfen. Laravel erwartet minütlich.
- **Kategorien:** Wer pflegt die globale Liste (Tippfehler, Duplikate)? Wird eine Admin-Rolle gebraucht?
- **Account löschen:** Was passiert mit den Daten in Gemeinschaftskonten und mit offenen Salden?
- **Kartenendziffern (OCR-07):** Wie oft echte Kassenzettel die Ziffern lesbar zeigen, ist ungeprüft; das echte Foto in den Parser-Tests liefert nur `Karte 0`. Vor der Umsetzung echte Belege sammeln. Bei Apple Pay und Google Pay steht auf dem Beleg meist eine Gerätenummer statt der Kartenziffern.
