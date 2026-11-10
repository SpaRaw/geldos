# Geldos-Vorlagen: E-Mail und PDF

Zwei Vorlagen im Nocturne-Stil, die das Backend mit Inhalt füllt. Jeder sichtbare Text kommt aus den Daten; fest eingebaut ist nur das Layout. Die Seite **Vorlagen** im Design-Projekt zeigt alle Beispiele, gerendert aus genau diesen Dateien.

| Datei | Wofür |
|---|---|
| `email/geldos-email.html` | HTML-E-Mail, 600 px, dunkel, alle Stile inline, Fallbacks für Outlook (VML-Buttons) und mobile Ansicht unter 620 px |
| `email/beispiele/*.json` | Anmeldecode, Ausgleich berechnet, Monatsübersicht |
| `pdf/geldos-dokument.html` | A4-Dokument zum Ansehen am Bildschirm: dunkel wie die App (oder hell mit `"light": true`), Diagramme statt Buchungslisten, Fußzeile mit Seitenzahl über CSS `@page` |
| `pdf/beispiele/*.json` | Kontoübersicht, Gruppenabrechnung, Kontoübersicht hell – je 1 Seite |
| `rendern.mjs` | Minimalbeispiel: Vorlage + JSON → HTML oder PDF |

## Platzhalter-Syntax

[Mustache](https://mustache.github.io/) – läuft in Node (`mustache`), Python (`chevron`, `pystache`), Go (`cbroglie/mustache`), Java, PHP usw. Handlebars versteht dieselben Vorlagen.

- `{{name}}` wird HTML-escaped. Nur der E-Mail-Baustein `html` nutzt `{{{…}}}` – dort ausschließlich vertrauenswürdiges, selbst erzeugtes HTML einsetzen.
- Beträge, Daten und Prozentwerte formatiert das Backend (`Intl.NumberFormat('de-DE', {style:'currency', currency:'EUR'})` liefert schon das geschützte Leerzeichen vor `€`). Vorzeichen wie in der App: `+ 3.250,00 €`, `− 690,00 €` (echtes Minus U+2212).
- Sprache: `lang` setzen und alle Texte aus `de.json`/`en.json` liefern; die Vorlage selbst ist sprachneutral.

## Bausteine

Beide Vorlagen haben ein Feld `blocks`: eine Liste, in der **jeder Eintrag genau einen Schlüssel** hat. Reihenfolge und Anzahl sind frei.

```json
"blocks": [
  { "text": "Hallo Corgi, …" },
  { "code": { "value": "482 913", "caption": "Gilt 10 Minuten." } },
  { "note": "Du hast dich nicht angemeldet? …" }
]
```

### E-Mail (`email/geldos-email.html`)

Oberste Ebene: `lang`, `subject`, `preheader` (Vorschautext im Posteingang), `brand {name, url, logo_url}`, `kicker`, `headline`, `blocks`, `footer {reason, links[{label,url}], address}`.
Ohne `brand.logo_url` erscheint die Wortmarke als Text mit Ring (in Outlook für Windows nur der Text). Mit Logo: PNG in doppelter Auflösung, 112 px breit dargestellt, öffentlich gehostet.

| Baustein | Felder | Beispiel |
|---|---|---|
| `text` | Text (escaped) | Fließtext |
| `html` | HTML (nicht escaped) | Text mit Link oder Fettung |
| `code` | `value`, `caption` | Anmelde-, Bestätigungs-, 2FA-Code |
| `amount` | `label`, `value`, `caption`, `pct` (0–100, optional Balken) | „Du schuldest Paul“, „Freies Geld“ |
| `stats` | `items[{label, value, caption}]`, 2–3 Stück | Einnahmen / Ausgaben / Sparraten |
| `list` | `title`, `items[{initial` **oder** `day`+`month, title, meta, value, positive, highlight}]` | Überweisungen, Demnächst |
| `progress` | `title`, `items[{label, value, pct, meta}]` | Sparziele |
| `button` | `label`, `url`, `mso_width`, `secondary {label, url, mso_width}` | Hauptaktion umrandet, Zweitaktion neutral |
| `note` | Text | Sicherheits- oder Erklärhinweis unter einer auslaufenden Linie |

`highlight: true` umrandet eine Zeile (die eigene Überweisung), `positive: true` färbt den Betrag wie Einnahmen in der App. `mso_width` ist die Buttonbreite in px nur für Outlook für Windows (Standard 240/220).

### PDF (`pdf/geldos-dokument.html`)

Gedacht zum Ansehen am Bildschirm: wenige Fragen pro Seite, jede mit einem Diagramm, keine Buchungsliste.
Oberste Ebene: `lang`, `title` (PDF-Titel), `light` (optional, `true` = helle Seite), `brand {name}`, `kicker`, `headline`, `subline`, `blocks`, `footer {left, page, of}` → „Seite 1 von 1“.

| Baustein | Felder | Beispiel |
|---|---|---|
| `hero` | `label`, `value`, `delta`, `caption`, `items[{label, value}]` (Kennzahlen rechts daneben) | Kontostand, zusammen ausgegeben |
| `columns` | `title`, `caption`, `ticks[{label, pct, base}]`, `bars[{pct, x, value, start, end, muted}]` | Kontostand pro Tag |
| `split` | `title`, `caption`, `segments[{label, sub, value, pct, share, show_share, color}]` | Wohin das Geld ging, wer bezahlt hat |
| `diverging` | `title`, `caption`, `rows[{name, color, pos, neg, pct, word, value}]` | Wer bekommt, wer zahlt |
| `transfers` | `title`, `caption`, `items[{label, from, from_initial, from_color, to, to_initial, to_color, value, status, sub, highlight}]` | Wer an wen überweist |
| `text` | Text | Fließtext |
| `note` | Text | kleiner Hinweis am Ende |

Was das Backend für die Diagramme ausrechnet (Mustache rechnet nicht):

- `columns`: `pct` = Wert / Achsen-Maximum × 100 für jede Säule und jede Hilfslinie; `base: true` an der Null-Linie. `x` beschriftet einzelne Säulen (z. B. 1., 8., 15.), `value` setzt eine Zahl auf die Säule – nur an wenigen Stellen (Höchstwert, letzter Tag); `start`/`end` richten diese Zahl an der ersten/letzten Säule bündig aus.
- `split`: `pct` = Anteil am Ganzen (z. B. 48.42), `share` = gerundeter Text („48 %“), `show_share` = `pct >= 8` (sonst passt die Zahl nicht in den Block). Höchstens 6 Teile; den Rest zu „Sonstiges“ mit `color: "other"` zusammenfassen. Teile mit 0 weglassen.
- `diverging`: `pct` = |Saldo| / größter |Saldo| × 100; `pos: true` für Plus, `neg: true` für Minus.
- `color`: `"1"`–`"6"` oder `"other"`. Die Reihenfolge der sechs Farben ist auf Farbsehschwäche geprüft – in jedem Diagramm von 1 an vergeben, nicht springen. Personen behalten in einem Dokument dieselbe Farbe (im Beispiel: Corgi 1, Minla 2, Paul 3, Jule 4).

Die Seite ist auf eine A4-Seite ausgelegt. Wird es mehr, bricht sie zwischen Karten um; Karten werden nicht geteilt.
`brand.name` und `footer.*` landen in CSS-Strings (`@page`): dort keine Anführungszeichen oder `&` verwenden.

## PDF erzeugen

- **Chromium** (Puppeteer, Playwright, Gotenberg): `page.pdf({ preferCSSPageSize: true, printBackground: true })` – ohne `printBackground` fehlen der dunkle Grund und alle Diagrammfarben. Die Fußzeile über `@page`-Randboxen braucht Chromium 131 oder neuer.
- **WeasyPrint**: `weasyprint kontouebersicht.html kontouebersicht.pdf` – unterstützt die Randboxen; kleine Abweichungen bei Flexbox möglich, einmal gegenprüfen.
- Schrift: Die Vorlage lädt Inter von Google Fonts. Auf dem Server besser selbst hosten (z. B. die Dateien aus `@fontsource-variable/inter`, das das Frontend schon nutzt) und per `@font-face` einbinden, damit das Rendern ohne Netz funktioniert.

## E-Mail versenden

- Immer zusätzlich eine Text-Fassung mitschicken (multipart/alternative).
- Die E-Mail ist bewusst dunkel wie die App (`color-scheme: dark`). Die meisten Programme zeigen sie so; einzelne Dark-Mode-Apps (etwa Gmail für iOS) verändern Farben trotzdem. Vor dem Livegang einmal in Litmus oder Email on Acid prüfen.
- Pflichtangaben im Fuß ergänzen: `[Anschrift einfügen]` ist ein Platzhalter.

## Farben

E-Mail (dunkel): Grund `#161826`, Fläche `#232532`, Text `#e9e9ed`, Fließtext `#cfd3e5`, gedämpft `#9397ab`, Akzent `#9184d9`, Akzent hell `#d2cefd`, Linie `#383946`.
PDF dunkel: Grund `#161826`, Karten `#232532`, Kante `#3f424d`, Text `#e9e9ed` / `#b2b6ca` / `#9397ab`, Akzent `#9184d9`.
PDF hell: Grund `#fcfcfe`, Karten `#f3f5fe`, Kante `#e4e7f5`, Text `#161826` / `#3f424d` / `#595d6c`.
Diagrammfarben 1–6, dunkel: `#9184d9` `#d95926` `#199e70` `#c98500` `#d55181` `#3987e5`; hell: `#6250d6` `#eb6834` `#1baf7a` `#eda100` `#e87ba4` `#2a78d6`; „Sonstiges“ `#75798c` / `#9397ab`.
Grund-, Text- und Akzentfarben stammen aus den Nocturne-Rampen (`_ds/…/styles.css`); die Diagrammfarben sind mit Farbsehschwäche-Simulation geprüft (benachbarte Farben unterscheidbar, Kontrast ≥ 3:1 auf dunklem Grund).
