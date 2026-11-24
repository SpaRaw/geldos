# Geldos – Anforderungen

Stand: 2026-11-10. Die Verweise `(R…)` beziehen sich auf die Nummern der ursprünglichen Anforderungsliste.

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
| **Gemeinschaftskonto** | Gruppe befreundeter Nutzer, die Ausgaben teilt. Ist „Gemeinsames Bankkonto“ eingeschaltet, bildet es zusätzlich ein echtes gemeinsames Bankkonto ab (GEM-23). |
| **Gemeinsames Bankkonto** | Einstellung eines Gemeinschaftskontos (GEM-23). Die Mitglieder zahlen auf das Gemeinschaftskonto ein, bezahlen mit Gruppenkarten oder per Überweisung davon, und der Ausgleich erfolgt per Nachzahlung statt per Zahlung untereinander. Ersetzt die frühere Gemeinschaftskasse (Entscheidung 2026-11-10). |
| **Einzahlung** | Geldbewegung vom eigenen Privatkonto auf das Gemeinschaftskonto (GEM-26). |
| **Auszahlung** | Geldbewegung vom Gemeinschaftskonto auf das eigene Privatkonto (GEM-26). |
| **Zahlungsart** | Wie eine Transaktion bezahlt wurde: Bar, Überweisung oder Karte (TRA-06, TRA-07). |
| **Kartenendziffern** | Die letzten 4 Ziffern einer Karte. Sie gehören zu einem Privatkonto (KON-07) oder als Gruppenkarte zu einem Gemeinschaftskonto (GEM-24). |
| **Gruppenkarte** | Karte des gemeinsamen Bankkontos. Jede hat genau einen Karteninhaber, ein Mitglied (GEM-24). |
| **Anteil** | Der Teil einer Gemeinschaftstransaktion, der auf ein Mitglied entfällt. |
| **Buch** | Alle Buchungen eines Kontos, die noch in keinem Abschluss stecken („offenes Buch“, ABS-01). |
| **Abschluss** | Schließt das offene Buch eines Kontos: beim Ausgleich eines Gemeinschaftskontos und zum Monatsende bei Privatkonten. Erzeugt ein PDF. Danach sind die Buchungen schreibgeschützt (4.11). Ersetzt den früheren Monatsbericht. |
| **Ausgleich** | Berechnung und Begleichung der Schulden in einem Gemeinschaftskonto. Schließt das Buch (früher „Abrechnung“, R18/R19). |
| **Ausgleichszahlung** | Eine konkrete Zahlung, die beim Ausgleich entsteht: „A zahlt B x €“ oder, mit gemeinsamem Bankkonto, „A zahlt x € ein“ (Nachzahlung, GEM-27). |
| **Offener Eintrag** | Ausgabe in einem Gemeinschaftskonto, deren Zahler noch nicht feststeht („anonymer“ Eintrag, GEM-10). |
| **Übernehmen** | Ein Mitglied erklärt sich zum Zahler eines offenen Eintrags („claimen“, GEM-12). |
| **Umbuchung** | Geldbewegung zwischen zwei eigenen Privatkonten. Zählt nicht als Einnahme oder Ausgabe. |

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
- **KON-04** Umbuchungen zwischen eigenen Privatkonten sind möglich. Einzahlungen auf ein Gemeinschaftskonto regelt GEM-26.
- **KON-05** Für jedes Konto gibt es eine Liste aller Transaktionen, filterbar nach Zeitraum und Kategorie. (R11)
- **KON-06** Das Datenmodell soll später weitere Kontotypen zulassen, z. B. Investment/Depot (siehe Kapitel 6).
- **KON-07** Einem Privatkonto können mehrere Kartenendziffern zugeordnet werden, z. B. für mehrere Karten oder die abweichende Nummer von Apple Pay und Google Pay. Sie dienen als Zahlungsart einer Transaktion (TRA-06, TRA-07) und dazu, das Konto beim Scan zu erkennen (OCR-07).
- **KON-08** Format: genau 4 Ziffern, als Text gespeichert (führende Nullen bleiben erhalten). Pro Konto eindeutig. Dieselben Ziffern dürfen auf mehreren Konten stehen; der Scan wählt dann nichts vor.
- **KON-09** Die Kartenendziffern eines Privatkontos sieht sein Besitzer. Mitglieder eines gemeinsamen Gemeinschaftskontos sehen sie als Zahlungsart beim Erfassen (TRA-07), mit dem Namen des Besitzers, aber ohne den Namen des Privatkontos. Andere Nutzer sehen sie nie. (Geändert 2026-11-10, vorher nur der Besitzer.)

### 4.4 Transaktionen & Kategorien

- **TRA-01** Felder einer Transaktion: Typ (Einnahme / Ausgabe / Umbuchung), Betrag, Datum, Beschreibung, Kategorie, Konto, Zahlungsart (TRA-06, TRA-07). (R10)
- **TRA-02** Transaktionen können in Privat- und Gemeinschaftskonten erstellt werden. (R8)
- **TRA-03** Ein Nutzer kann seine eigenen Transaktionen bearbeiten und löschen, solange ihr Buch offen ist (ABS-03).
- **TRA-04** **Kategorien:** Es gibt eine globale Kategorienliste für alle Nutzer und Konten. Die Eingabe erfolgt per Autocomplete. Wird ein Name eingegeben, der noch nicht existiert, wird die Kategorie neu angelegt. Groß- und Kleinschreibung wird beim Abgleich ignoriert, damit keine Duplikate entstehen. (R16)
- **TRA-05** **Wiederkehrende Transaktionen** sind möglich, mit Intervall **monatlich** oder **jährlich**, Startdatum und optionalem Enddatum. Sie werden vom Scheduler automatisch erstellt, in Privat- und Gemeinschaftskonten. Die Regel enthält die Zahlungsart. (R22)
- **TRA-06** **Zahlungsart im Privatkonto:** Auswahlliste mit „Bar“, „Überweisung“ und den Kartenendziffern dieses Kontos (KON-07). Standard ist „Bar“; eine leere Angabe gilt als Bar. Eine neue Karte wird zuerst am Konto hinterlegt. Gilt für Einnahmen und Ausgaben, nicht für Umbuchungen. Bestehende Transaktionen gelten als Bar.
- **TRA-07** **Zahlungsart im Gemeinschaftskonto:** Auswahlliste mit diesen Optionen:
  - *Bar:* Der Zahler wird wie bisher gewählt (GEM-03), auch „offen“ (GEM-10).
  - *Überweisung (privat):* Wie Bar, der Zahler wird gewählt. Für Zahlungen per Überweisung vom eigenen Privatkonto, z. B. die Miete.
  - *Überweisung vom Gemeinschaftskonto:* Das Gemeinschaftskonto zahlt (GEM-25). Nur mit gemeinsamem Bankkonto.
  - *Gruppenkarte,* angezeigt als „9876 – corgi“: Das Gemeinschaftskonto zahlt, der Karteninhaber wird vermerkt (GEM-25). Nur mit gemeinsamem Bankkonto.
  - *Private Karte eines Mitglieds,* angezeigt als „1234 – Minla privat“ (KON-09): Der Besitzer der Karte ist der Zahler. Die Spiegelung geht auf das Privatkonto dieser Karte statt auf sein Zielkonto (VER-05).

  - *Gruppenkarte eines anderen Gemeinschaftskontos,* angezeigt als „5555 – Haushalt“: Nur Karten, deren Karteninhaber der Erfassende ist, aus seinen anderen Gemeinschaftskonten mit gemeinsamem Bankkonto. Im erfassenden Gemeinschaftskonto ist der Karteninhaber der Zahler, wie bei einer privaten Karte; es gibt keinen Spiegel ins Privatkonto. Im Gemeinschaftskonto der Karte entsteht dazu eine Ausgabe in voller Höhe, vom Gemeinschaftskonto bezahlt (GEM-25), mit derselben Beschreibung, Kategorie und demselben Datum. Bearbeiten und Löschen ändern diese Ausgabe mit. Andere Mitglieder sehen nur Kartenendziffern und Namen dieses Gemeinschaftskontos, nicht seine Buchungen. (Neu 2026-11-18)

  Bei einer Karte steht der Zahler damit fest und ist nicht änderbar. Die Liste zeigt die Zahlungsart an jeder Buchung.

  **Standard** beim Erfassen ist die Zahlungsart der letzten eigenen Buchung im Gemeinschaftskonto (bei einer Karte dieselbe Karte), sonst „Bar“. Ist die Karte nicht mehr wählbar oder nicht eindeutig, gilt „Bar“. (Geändert 2026-11-24, vorher erste Gruppenkarte oder private Karte, davor „Bar“.)

### 4.5 Gemeinschaftskonten

- **GEM-01** Ein Nutzer kann mit Freunden ein Gemeinschaftskonto erstellen. Eingeladen werden können nur Freunde des Einladenden. Beim Erstellen wird „Gemeinsames Bankkonto“ gewählt (GEM-23). (R7)
- **GEM-02** **Rechte:** Alle Mitglieder können Transaktionen anlegen und Freunde einladen. Bearbeiten und Löschen darf jedes Mitglied nur die eigenen Transaktionen. (R17)
- **GEM-03** **Zahler:** Der Zahler ergibt sich aus der Zahlungsart (TRA-07). Bei „Bar“ wird gewählt, welches Mitglied bezahlt hat (Standard: man selbst). Bearbeitungsrechte hat derjenige, der die Transaktion erfasst hat.
- **GEM-04** **Aufteilung:** Gleichmäßig (Standard), in absoluten Beträgen oder prozentual. Es wird gewählt, welche Mitglieder beteiligt sind. Die Summe muss dem Gesamtbetrag bzw. 100 % entsprechen. (R9)
- **GEM-05** **Saldo-Übersicht:** Jedes Mitglied sieht, wie viel es jedem anderen schuldet und wie viel die anderen ihm schulden. Der eigene Saldo im offenen Buch steht in der Übersicht oben rechts, in einer Zeile mit dem Namen des Gemeinschaftskontos (+ = ich bekomme, − = ich schulde). (R20)
- **GEM-06** **Ausgleich:** Ein Ausgleich schließt das offene Buch (ABS-01). Ohne gemeinsames Bankkonto berechnet die App die Ausgleichszahlungen mit möglichst wenigen Überweisungen. Mit gemeinsamem Bankkonto berechnet sie Nachzahlungen (GEM-27). Bezahlt wird außerhalb der App. Der Zahler markiert die Zahlung als „bezahlt“, der Empfänger bestätigt den Erhalt; bei einer Nachzahlung bestätigt ein anderes Mitglied den Eingang. Der Ausgleich findet auch statt, wenn niemand etwas schuldet. Schulden, Ausgleichszahlungen und der Knopf „Ausgleichen“ stehen in den Gruppeneinstellungen, nicht in der Übersicht.
- **GEM-07** Hat der Empfänger einen PayPal.me-Namen hinterlegt, wird beim Ausgleich ein PayPal.me-Link mit dem Betrag angezeigt. Gilt nicht für Nachzahlungen.
- **GEM-08** **Ausgleichsmodus** pro Gemeinschaftskonto einstellbar (R18). Beide Modi schließen das Buch:
  - *Manuell:* Ein Mitglied löst den Ausgleich per Knopfdruck in den Gruppeneinstellungen aus. (R19)
  - *Automatisch:* Der Ausgleich wird zum Monatsende berechnet und die Mitglieder werden benachrichtigt.
- **GEM-09** Ein Mitglied kann das Gemeinschaftskonto nur verlassen, wenn sein Saldo 0 € beträgt. Mit gemeinsamem Bankkonto gilt zusätzlich GEM-28.
- **GEM-30** **Offene Ausgleichszahlungen:** Unbestätigte Zahlungen eines früheren Ausgleichs blockieren den nächsten Ausgleich nicht. Ist eine Zahlung noch nicht als „bezahlt“ markiert, geht ihr Betrag in das neue Ergebnis ein und ist dort als „aus dem letzten Ausgleich“ gekennzeichnet; die alte Zahlung entfällt. Ist sie schon als „bezahlt“ markiert, bleibt sie bestehen und wartet auf die Bestätigung; sie geht nicht in das neue Ergebnis ein.

**Offene Einträge (Zahler offen, #236)**

- **GEM-10** Eine einmalige Ausgabe kann mit Zahler „offen“ erfasst werden. Betrag, Datum, Kategorie, Beschreibung und Aufteilung werden wie sonst erfasst. Nicht möglich für Einnahmen und wiederkehrende Transaktionen.
- **GEM-11** Solange der Zahler offen ist, zählt der Eintrag nirgends: nicht in den Salden (GEM-05), nicht im Ausgleich, keine Spiegelung ins Privatkonto (VER-01), nicht in den Auswertungen (VER-04, DAS-01, DAS-03). Die Liste zeigt „Zahler offen“ und wer den Eintrag erfasst hat.
- **GEM-12** Jedes Mitglied kann einen offenen Eintrag übernehmen („Ich habe bezahlt“). Der erste gewinnt. Der Übernehmende wird Zahler, ab dann zählt der Eintrag wie jede Ausgabe (Spiegelung ins Zielkonto des Übernehmenden, ursprüngliches Datum). Er kann die Übernahme zurückgeben; der Eintrag ist dann wieder offen und die Spiegelung entfällt.
- **GEM-13** Rechte: Vor der Übernahme bearbeitet und löscht nur der Ersteller. Er kann einen Zahler eintragen (der Eintrag wird normal) oder eine eigene Ausgabe wieder auf „offen“ stellen. Nach der Übernahme bearbeitet und löscht nur der Übernehmende, alles außer dem Zahler.
- **GEM-14** Ein manueller Ausgleich ist gesperrt, solange offene Einträge existieren. Der automatische Ausgleich zum Monatsende lässt sie aus; sie bleiben im offenen Buch und fließen nach der Übernahme in den nächsten Ausgleich ein.
- **GEM-15** Wer an einem offenen Eintrag beteiligt ist, kann das Gemeinschaftskonto nicht verlassen (ergänzt GEM-09).

**Gemeinsames Bankkonto**

GEM-16 bis GEM-22 (Gemeinschaftskasse) entfallen ab 2026-11-10. Die Kasse wird vollständig entfernt, ihre vorhandenen Daten werden gelöscht. Ersatz sind GEM-23 bis GEM-28.

- **GEM-23** „Gemeinsames Bankkonto“ ist eine Einstellung jedes Gemeinschaftskontos, an oder aus. Beim Erstellen muss sie gewählt werden, es gibt keinen Standard. Danach kann jedes Mitglied sie in den Gruppeneinstellungen ändern. Bestehende Gemeinschaftskonten starten mit „aus“. Es gibt keine Aktivierung und keinen Startsaldo. Nur wenn sie an ist, gibt es Gruppenkarten, die Zahlungsart „Überweisung vom Gemeinschaftskonto“ sowie Einzahlungen und Auszahlungen.
- **GEM-24** **Gruppenkarten:** In den Gruppeneinstellungen können mehrere Kartenendziffern hinterlegt werden (Format wie KON-08, pro Gemeinschaftskonto eindeutig). Jede Karte hat genau einen Karteninhaber, ein Mitglied. Alle Mitglieder sehen und ändern sie. Kartenendziffern werden nur in den Gruppeneinstellungen gepflegt, nicht in der Übersicht.
  > Beispiel: Ein Paar hat ein gemeinsames Bankkonto mit zwei Debitkarten, 1234 (Minla) und 9876 (corgi). corgi zahlt mit 9876: Das Gemeinschaftskonto zahlt, corgi ist als Karteninhaber vermerkt.
- **GEM-25** **Vom Gemeinschaftskonto bezahlt** (Gruppenkarte oder Überweisung, TRA-07): Die Buchung hat keinen Zahler aus den Mitgliedern und wird nicht ins Privatkonto gespiegelt. Sie zählt im Ausgleich über die Anteile (GEM-27). Bei einer Gruppenkarte zeigen Liste und PDF den Karteninhaber. Der eigene Anteil zählt in den Kategorie-Statistiken (VER-04). Auch für Einnahmen und wiederkehrende Transaktionen möglich. Bearbeiten und löschen darf der Ersteller.
- **GEM-26** **Einzahlung und Auszahlung:** Jedes Mitglied bucht nur die eigenen, von bzw. auf ein eigenes Privatkonto (Standard: Zielkonto, VER-05). Beide sind auch wiederkehrend möglich (TRA-05). Bearbeiten und löschen darf nur der Buchende. In Kategorie-Statistiken zählen sie weder als Einnahme noch als Ausgabe. Ungleiche Beiträge erzeugen keine Warnung; der Ausgleich gleicht sie aus (GEM-27).
- **GEM-27** **Ausgleich per Nachzahlung:** Mit gemeinsamem Bankkonto gleicht der Ausgleich die Beiträge der Mitglieder an. Saldo eines Mitglieds im Buch:
  `Einzahlungen − Auszahlungen + privat bezahlte Ausgaben − eigene Anteile − Anteil an der Kontoänderung`
  - Eigene Anteile zählen an allen Ausgaben, auch an den vom Gemeinschaftskonto bezahlten. Einnahmen zählen umgekehrt.
  - Kontoänderung = Einzahlungen − Auszahlungen − vom Gemeinschaftskonto bezahlte Ausgaben + Einnahmen auf das Gemeinschaftskonto, jeweils im Buch. Sie wird gleichmäßig auf die Mitglieder verteilt.
  - Ergebnis: Jedes Mitglied zahlt „höchster Saldo − eigener Saldo“ ein. Wer den höchsten Saldo hat, zahlt nichts. Danach haben alle gleich viel beigetragen.
  - Die Nachzahlung wird als Einzahlung gebucht (VER-07). Sie gehört zu diesem Ausgleich und zählt nicht im nächsten Buch.

  > Beispiel 1: corgi zahlt 1.000 € ein, Minla 500 €, sonst nichts. Salden: corgi +250 €, Minla −250 €. Ergebnis: Minla zahlt 500 € ein.
  > Beispiel 2: Wie Beispiel 1, dazu kauft corgi mit Gruppenkarte für 500 € nur für sich ein (Anteil corgi 100 %). Salden: beide 0 €. Keine Nachzahlung.
  > Beispiel 3: corgi kauft mit seiner privaten Karte für 100 € ein, Anteile je 50 %. Salden: corgi +50 €, Minla −50 €. Ergebnis: Minla zahlt 100 € ein.
- **GEM-28** **Verlassen mit gemeinsamem Bankkonto:** Nur direkt nach einem Ausgleich, dessen Zahlungen alle bestätigt sind, und nur wenn das offene Buch keine Buchung enthält, an der das Mitglied beteiligt ist (Zahler, Karteninhaber, Anteil, Einzahlung oder Auszahlung). Beim Verlassen zeigt die Bestätigung den Anteil des Mitglieds am Gemeinschaftskonto und bucht ihn als Auszahlung auf sein Privatkonto.
- **GEM-31** **Neues Mitglied:** Ein neues Mitglied hat keinen Anteil am Kontostand aus früheren Büchern. Ab dem Buch seines Beitritts teilt es die Kontoänderung mit allen Mitgliedern (GEM-27).
- **GEM-32** **Gesperrter Kontostand:** Wird „Gemeinsames Bankkonto“ bei einem Kontostand ungleich 0 € ausgeschaltet, ist der Kontostand gesperrt, solange es aus ist: keine Einzahlungen, Auszahlungen oder Buchungen vom Gemeinschaftskonto, keine Änderung daran. Verlässt das letzte Mitglied ein Gemeinschaftskonto mit Kontostand ungleich 0 €, wird das ganze Gemeinschaftskonto gesperrt. Die Buchungen bleiben erhalten, die Abschluss-PDFs bleiben für ehemalige Mitglieder einsehbar (ABS-05).

### 4.6 Gemeinschaftskonto ↔ Privatkonto (R21)

Alle Ausgaben und Einnahmen aus Gemeinschaftskonten erscheinen im Privatkonto, außer das Gemeinschaftskonto hat sie bezahlt (GEM-25). Es gelten zwei Sichten:

**Kontostand = tatsächlicher Geldfluss (Cashflow)**

- **VER-01** Bezahlt ein Nutzer eine Gemeinschaftsausgabe, erscheint der volle Betrag als Ausgabe in seinem Privatkonto.
- **VER-02** Erhält er eine Ausgleichszahlung, erscheint sie als Einnahme und ist als *Rückerstattung* markiert. Leistet er eine Ausgleichszahlung, erscheint sie als Ausgabe. Eine Nachzahlung erscheint als Einzahlung (VER-07).
- **VER-03** Bezahlt ein anderes Mitglied, ändert sich der eigene Kontostand erst, wenn man selbst die Ausgleichszahlung leistet.

**Auswertungen = eigener Anteil** (Dashboard, Diagramme, Abschluss-PDF)

- **VER-04** Kategorie-Statistiken zählen nur den eigenen Anteil, im Monat der ursprünglichen Ausgabe. Rückerstattungen zählen nicht als Einnahme.

> Beispiel: Ich bezahle ein Abendessen für 90 €, mein Anteil ist 30 €.
> Kontostand: −90 €, später +60 € (Rückerstattung).
> Statistik: 30 € in der Kategorie „Restaurant“, keine Einnahme.

- **VER-05** **Zielkonto:** Standard ist das Hauptkonto. In den Einstellungen des Gemeinschaftskontos kann jedes Mitglied ein anderes eigenes Privatkonto festlegen. Ist eine private Karte die Zahlungsart (TRA-07), gilt für diese Ausgabe das Konto der Karte.
- **VER-06** Die gespiegelten Einträge im Privatkonto sind mit der Gemeinschaftstransaktion verknüpft. Bearbeitet werden sie nur dort.
- **VER-07** Einzahlungen und Auszahlungen (GEM-26) ändern den Kontostand des gewählten Privatkontos sofort. Die Einträge dort sind mit der Buchung im Gemeinschaftskonto verknüpft und werden nur dort bearbeitet.

> Beispiel gemeinsames Bankkonto: Beide zahlen je 1.000 € ein. Die Miete von 1.200 € geht per Überweisung vom Gemeinschaftskonto. Am nächsten Tag kaufe ich mit meiner privaten Karte für 100 € ein (Anteil je 50 %).
> Ausgleich: Kontoänderung 2.000 € − 1.200 € = 800 €, also 400 € je Mitglied. Mein Saldo: 1.000 + 100 − 650 − 400 = +50 €. Ihr Saldo: 1.000 − 650 − 400 = −50 €. Sie zahlt 100 € ein.
> Mein Kontostand: −1.000 €, −100 €. Gemeinschaftskonto danach: 900 €, je 450 €.
> Statistik: 600 € in der Kategorie „Miete“, 50 € in der Kategorie „Lebensmittel“.

### 4.7 Sparziele

- **SPA-01** Ein Nutzer kann Sparziele anlegen mit Name, Zielbetrag, Enddatum, monatlicher Sparrate (manuell festgelegt) und einem verknüpften Privatkonto. (R23, R24)
- **SPA-02** Der aktuelle Betrag eines Sparziels entspricht dem Saldo des verknüpften Kontos. Gespart wird per Umbuchung auf dieses Konto. Ein Konto gehört zu höchstens einem Sparziel. (R24)
- **SPA-03** Sparziele werden im Dashboard mit Fortschritt angezeigt. (R25)

### 4.8 Dashboard & Auswertungen

- **DAS-01** **Freies Geld** für den aktuellen Monat: `Einnahmen − (Ausgaben + Summe der monatlichen Sparraten + Netto-Einzahlungen)`. Grundlage ist die Anteil-Sicht (4.6), ohne Anteile an Buchungen, die das Gemeinschaftskonto bezahlt hat (GEM-25). Netto-Einzahlungen sind die eigenen Einzahlungen minus Auszahlungen des Monats (GEM-26). Umbuchungen und Rückerstattungen zählen nicht. (R26)
- **DAS-02** Die Sparziele werden im Dashboard angezeigt. (R25)
- **DAS-03** Ein Diagramm zeigt Einnahmen und Ausgaben pro Kategorie. Der Zeitraum ist wählbar, Standard ist der aktuelle Monat. (R36) Anteile an Buchungen, die das Gemeinschaftskonto bezahlt hat, zählen hier mit, deshalb weicht das Diagramm bewusst vom Freien Geld ab.

### 4.9 Benachrichtigungen (MVP: In-App, Abschluss-E-Mail)

- **NOT-01** In der App gibt es eine Liste mit Benachrichtigungen zu folgenden Ereignissen: Freundschaftsanfrage, Einladung in ein Gemeinschaftskonto, neue Transaktion, die mich betrifft, Ausgleich berechnet, Zahlung als bezahlt markiert, Zahlung bestätigt. Für offene Einträge (GEM-10, GEM-12): neuer offener Eintrag (an alle Mitglieder außer dem Ersteller), Eintrag übernommen (an Ersteller und Beteiligte außer dem Übernehmenden), Übernahme zurückgegeben (an den Ersteller, außer er gibt selbst zurück). Mit gemeinsamem Bankkonto: neue Einzahlung oder Auszahlung (an alle anderen Mitglieder).
- Die E-Mail zu Abschlüssen regelt ABS-06.

### 4.10 Oberfläche & Bedienung

- **UI-01** Die Oberfläche nutzt shadcn/ui. (R37)
- **UI-02** Mobile-first und responsiv, für Mobilgeräte optimiert. (R27)
- **UI-03** Auch am Desktop voll nutzbar. (R30)
- **UI-04** Als PWA installierbar (Manifest, Icons). Der Offline-Modus folgt in Phase 2.
- **UI-05** Schnell, einfach und verständlich (R15). Ziel: Vom Dashboard aus ist eine Transaktion in höchstens 3 Schritten erfasst.
- **UI-06** Alle Texte sind übersetzbar (DE/EN).
- **UI-07** Durch den zentralen Server sind die Daten auf allen Geräten verfügbar, sobald man online ist. (R29, Basis)

### 4.11 Abschlüsse, PDF & E-Mail

Ersetzt den Monatsbericht aus Phase 2 (BER-01 bis BER-04) und zieht ihn ins MVP vor (Entscheidung 2026-11-10).

- **ABS-01** **Buch:** Jedes Konto, privat und gemeinschaftlich, hat ein offenes Buch. Es enthält alle Buchungen, die noch in keinem Abschluss stecken. Ein Abschluss übernimmt alle diese Buchungen, unabhängig von ihrem Datum. Eine später erfasste Buchung mit älterem Datum landet also im nächsten Abschluss.
- **ABS-02** **Auslöser:** Ein Gemeinschaftskonto wird bei jedem Ausgleich abgeschlossen, manuell oder automatisch (GEM-08). Jedes nicht archivierte Privatkonto wird automatisch zum Monatsende abgeschlossen. Ein Abschluss findet auch statt, wenn niemand etwas schuldet oder das Buch leer ist.
- **ABS-03** **Schreibschutz:** Buchungen eines abgeschlossenen Buchs lassen sich weder bearbeiten noch löschen, auch nicht ihre Spiegelungen. Eine Korrektur wird als neue Buchung im offenen Buch erfasst. Eine wiederkehrende Regel bleibt änderbar; geschützt sind nur ihre schon erzeugten Buchungen. Ändert sich eine Gemeinschaftsbuchung, deren Spiegelung schon in einem abgeschlossenen Privatbuch liegt, bucht die App die Differenz als Korrekturbuchung ins offene Buch des Privatkontos.
- **ABS-04** **PDF:** Zu jedem Abschluss erzeugt der Server ein PDF mit einer reinen PHP-Bibliothek (z. B. dompdf), weil auf dem Managed Server kein Headless-Browser verfügbar ist. Gestaltung nach `vorlagen/pdf/` (ABS-07): Kennzahlen und Diagramme, keine Buchungsliste. Dunkel wie die App; daneben gibt es eine helle Fassung zum Drucken (`light`).
  - *Gemeinschaftskonto* (Vorlage „Gruppenabrechnung“): ein persönliches PDF je Mitglied. Kennzahlen aus seiner Sicht (eigene Anteile, eigenes Ergebnis: was es zahlt, nachzahlt oder bekommt), „Wer hat bezahlt?“, „Wer bekommt, wer zahlt?“ und „So wird ausgeglichen“ mit der eigenen Zahlung hervorgehoben. Mit gemeinsamem Bankkonto auch Einzahlungen, Kontostand und der eigene Anteil daran.
  - *Privatkonto* (Vorlage „Kontoübersicht“): Kontostand am Ende mit Veränderung, Einnahmen und Ausgaben, Kontostand pro Tag, Ausgaben pro Kategorie.
- **ABS-05** **Einsehen:** Ein Gemeinschaftskonto hat in den Gruppeneinstellungen eine Liste „Abschlüsse“; jedes Mitglied sieht dort nur die eigenen PDFs. Ein Privatkonto hat in seiner Kontoansicht eine Liste „Abschlüsse“, nur für den Besitzer. Ehemalige Mitglieder behalten Zugriff auf ihre PDFs eines Gemeinschaftskontos.
- **ABS-06** **E-Mail:** Nach jedem Abschluss-Lauf erhält jeder betroffene Nutzer eine E-Mail. Ein manueller Ausgleich sendet sofort eine (Vorlage „Ausgleich“). Der Lauf zum Monatsende (automatische Ausgleiche und Privatkonten) sendet eine einzige E-Mail pro Nutzer, die alle seine Abschlüsse dieser Nacht zusammenfasst (Vorlage „Monatsübersicht“). Inhalt: welche Bücher abgeschlossen wurden, eine Übersicht über alle eigenen Privatkonten (Kontostand) und Gemeinschaftskonten (eigener Saldo) und Links zu den PDFs in der App. Keine PDF-Anhänge. Die E-Mail lässt sich nicht abschalten, bis NOT-04 kommt.
- **ABS-07** **Gestaltung:** E-Mail und PDF nutzen die Mustache-Vorlagen in `vorlagen/` aus Claude Design (Aufbau, Bausteine, Farben: `vorlagen/README.md`). Alle E-Mails der App nutzen die E-Mail-Vorlage, auch Verifizierung, Passwort-Reset und der 2FA-Code (AUTH-02, AUTH-03, Vorlage „Anmeldecode“), jeweils mit Text-Fassung. Texte kommen aus `lang/de` und `lang/en`, Beträge formatiert das Backend. Die Schrift Inter wird selbst gehostet. Die PDF-Vorlage nutzt Flexbox und `@page`-Randboxen, die dompdf nur eingeschränkt kann; sie wird für dompdf angepasst, die Optik bleibt.

## 5. Phase 2

### 5.1 OCR für Kassenzettel (R12–R14)

- **OCR-01** Die OCR läuft **lokal auf dem Gerät im Browser** (Tesseract.js). Das Bild verlässt das Gerät nicht, und die Erkennung funktioniert auch offline. Engine und Sprachdaten (Deutsch und Englisch) liefert die App selbst aus (kein CDN); der Service Worker cached sie bei der Installation vorab.
- **OCR-02** Der Kassenzettel kommt von der Kamera oder aus einer Datei: Bild oder PDF. (R13) Der Scan-Dialog zeigt eine Live-Kameraansicht (Rückkamera, am Desktop die Webcam) mit „Foto aufnehmen“ und daneben „Bild oder PDF auswählen“. Ohne Kamera oder ohne Kamerarecht bleibt die Dateiauswahl. Ein digitaler Kassenbon (PDF mit Text) wird direkt aus dem Text gelesen, ohne OCR; ein gescanntes PDF läuft durch die OCR. Beides passiert auf dem Gerät.
- **OCR-03** Erkannt werden Händlername (wird zur Beschreibung), Datum und Gesamtbetrag. (R14) Kassenzettel auf Deutsch und Englisch. Eine Kategorie wird nicht vorgeschlagen. Kartenendziffern: siehe OCR-07.
- **OCR-04** Der Nutzer prüft und korrigiert die erkannten Werte, bevor er speichert. Das Bild (beim PDF die erste Seite) wird dabei als Vorschau angezeigt. Nicht erkannte Werte: Betrag und Beschreibung bleiben leer, das Datum ist heute; am Feld steht ein Hinweis.
- **OCR-05** Einstieg: im Quick-Add, beim Erfassen einer Ausgabe im Gemeinschaftskonto und über einen eigenen Scan-Button im Dashboard (öffnet danach das Quick-Add vorausgefüllt).
- **OCR-06** Das Bild wird automatisch aufbereitet (auf eine lesbare Größe skalieren, Graustufen, lokaler Kontrast gegen Schatten und ungleichmäßiges Licht). Die Kamera liefert dafür Full HD, sofern das Gerät es kann. Es wird weder gespeichert noch hochgeladen.
- **OCR-07** **Kartenendziffern:** Der Scan liest die letzten 4 Ziffern einer maskierten Kartennummer (z. B. `****1234`) und behält keine weiteren Ziffern. Der Abgleich läuft auf dem Gerät gegen die Karten, die als Zahlungsart wählbar sind (TRA-06, TRA-07); die erkannten Ziffern gehen nicht an den Server, gespeichert wird nur die gewählte Zahlungsart. Genau ein Treffer wird als Zahlungsart vorausgewählt und wie die anderen Werte geprüft (OCR-04). Bei keinem oder mehreren Treffern wird nichts vorausgewählt. Die Aufteilung leitet der Scan nie ab.
  - *Quick-Add und Scan-Button im Dashboard:* Abgleich gegen die eigenen, nicht archivierten Privatkonten und die Gruppenkarten der eigenen Gemeinschaftskonten. Ein Treffer auf ein Privatkonto wählt dieses Konto und die Karte. Ein Treffer auf eine Gruppenkarte öffnet das Erfassen im zugehörigen Gemeinschaftskonto, mit dieser Karte als Zahlungsart und den erkannten Werten.
  - *Erfassen im Gemeinschaftskonto:* Abgleich gegen die Gruppenkarten dieses Gemeinschaftskontos und die privaten Karten seiner Mitglieder. Ein Treffer wählt diese Karte als Zahlungsart (TRA-07). Ein Treffer auf eine Gruppenkarte eines anderen Gemeinschaftskontos zählt als kein Treffer.

### 5.2 Offline & Synchronisation (R28, R29)

- **OFF-01** Ein Service Worker cached App und Daten. Die Daten sind offline lesbar.
- **OFF-02** Transaktionen können offline erfasst werden. Sie landen in einer Warteschlange und werden synchronisiert, sobald wieder eine Verbindung besteht.
- **OFF-03** Bei Konflikten gewinnt die letzte Änderung (last-write-wins).

### 5.3 Monatsbericht (R31–R35)

BER-01 bis BER-04 entfallen ab 2026-11-10. Sie gehen in den Abschlüssen auf (4.11): monatlicher Abschluss der Privatkonten mit PDF (R31, R32, R34, R35), E-Mail (R33), PDF per PHP-Bibliothek (ABS-04).

### 5.4 Weitere Benachrichtigungskanäle

- **NOT-02** Web-Push (PWA, VAPID).
- **NOT-03** E-Mail-Benachrichtigungen (über die Abschluss-E-Mail ABS-06 hinaus).
- **NOT-04** Der Nutzer kann pro Kanal einstellen, welche Benachrichtigungen er erhält.

## 6. Spätere Erweiterungen (nicht eingeplant)

- Explizite Investment-Konten (Depot).

## 7. Nicht im Umfang

- Bankanbindung (FinTS/PSD2) und echte Zahlungen in der App (auch Nachzahlungen laufen außerhalb der App, GEM-06)
- Mehrere Währungen
- Native Apps (iOS/Android)
- Social Login, Passkeys
- Suche nach Username
- Erkennung einzelner Positionen auf dem Kassenzettel

## 8. Annahmen (bitte prüfen)

1. Die globale Kategorienliste gilt app-weit für alle Nutzer. Nutzer können Kategorien im MVP weder umbenennen noch löschen.
2. Das Zielkonto für Gemeinschaftstransaktionen wird pro Gemeinschaftskonto in dessen Einstellungen festgelegt.
3. Ein QR-Scan vor Ort erzeugt die Freundschaft sofort. Eine Anfrage über den geteilten Link muss der Link-Inhaber bestätigen.
4. Die Einstellungen eines Gemeinschaftskontos (Name, Ausgleichsmodus, gemeinsames Bankkonto, Gruppenkarten) darf jedes Mitglied ändern.
5. Eine Ausgleichszahlung gilt erst als erledigt, wenn der Empfänger sie bestätigt hat.
6. Ein Gemeinschaftskonto kann man erst bei einem Saldo von 0 € verlassen. Mit gemeinsamem Bankkonto gilt zusätzlich GEM-28.
7. Ein Konto gehört zu höchstens einem Sparziel.
8. Profilbilder: JPG, PNG oder WebP, maximal 5 MB. Sie werden serverseitig verkleinert.
9. Die Kontoänderung eines Buchs gehört allen Mitgliedern dieses Buchs zu gleichen Teilen (GEM-27, GEM-31). Abweichende Quoten (z. B. 60/40 nach Einkommen) sind nicht vorgesehen.
10. Archivierte Privatkonten werden nicht abgeschlossen (ABS-02).

## 9. Betrieb & Deployment

- **Server:** Hetzner Managed Server ohne SSH-Zugang. Die Datenbank ist Hetzner-MySQL, E-Mails laufen über Hetzner-SMTP.
- **Deployment (manuell):** Lokal `composer install --no-dev` ausführen und die SPA bauen (`npm run build`). Das Backend inklusive `vendor/` hochladen, Document Root von `api.sparaw.de` ist `backend/public/`. Den SPA-Build (`frontend/dist/`) in das Document Root von `app.sparaw.de` hochladen. Details: `docs/deploy.md`.
- **Migrationen ohne SSH:** Ein geschützter Deploy-Mechanismus führt `php artisan migrate --force` aus, z. B. über einen einmaligen Cronjob oder eine abgesicherte Route.
- **Scheduler:** Ein Hetzner-Cronjob ruft regelmäßig `php artisan schedule:run` auf. Der Scheduler erledigt wiederkehrende Transaktionen und zum Monatsende die Abschlüsse (automatischer Ausgleich, Privatkonten, PDFs, E-Mails, 4.11).
- **Queue:** Database-Treiber. Die Queue wird per Cron mit `queue:work --stop-when-empty` abgearbeitet, weil keine dauerhaft laufenden Worker möglich sind.
- **HTTPS** ist Pflicht (für beide Subdomains), sonst funktionieren PWA, Kamerazugriff, Web-Push und das `Secure`-Session-Cookie nicht.

## 10. Offene Punkte / Risiken

- **PHP 8.5** auf dem Hetzner Managed Server: Verfügbarkeit prüfen.
- **Cron:** Kleinstes Intervall auf dem Managed Server prüfen. Laravel erwartet minütlich.
- **Kategorien:** Wer pflegt die globale Liste (Tippfehler, Duplikate)? Wird eine Admin-Rolle gebraucht?
- **Account löschen:** Was passiert mit den Daten in Gemeinschaftskonten und mit offenen Salden?
- **Kartenendziffern (OCR-07):** Wie oft echte Kassenzettel die Ziffern lesbar zeigen, ist ungeprüft; das echte Foto in den Parser-Tests liefert nur `Karte 0`. Vor der Umsetzung echte Belege sammeln. Bei Apple Pay und Google Pay steht auf dem Beleg meist eine Gerätenummer statt der Kartenziffern.
- **PDF mit dompdf (ABS-07):** Ob dompdf die Diagramme der Vorlage (Flexbox, `@page`-Fußzeile) originalgetreu darstellt, ist ungeprüft. Fallback: Layout auf Tabellen und Inline-SVG umstellen.
