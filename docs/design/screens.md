# Geldos screens (Nocturne, design turn 2)

Source: `prototype/Geldos.dc.html` (turn 2 = approved), exact values in `prototype/Geldos Prototype v2.dc.html`.
Device reference: 390 × 844 (iPhone 14/15). Content padding 16px. Header 52px. Bottom nav 84px incl. safe area.
Requirement IDs refer to `Requirements.md`.

## Shell
| Element | Spec |
|---|---|
| Header | Title `text-2xl font-medium` left. Right: context icon button (bell / pencil on account detail / gear on group), avatar 34px (`bg-brand-900 border-brand-700 text-brand-200`, initial) → profile sheet. Back caret on account detail and group detail. |
| Bottom nav | 5 slots: Übersicht (`SquaresFour`), Konten (`Wallet`), FAB, Gemeinsam (`HandCoins`), Freunde (`Users`). Labels `text-xs font-medium`. Active: `text-primary`, fill icon, 2px top bar with glow. Bar bg `bg-card/92 backdrop-blur` + `rule-fade-top`. |
| FAB | 54px circle, raised 14px, `border-primary text-primary bg-background glow-primary`, `Plus` 26px. Contextual (see Quick add). |
| Desktop (md+) | Same items in the existing SideNav; FAB becomes a primary outlined "Buchung erfassen" button at the top of the sidebar. |

## Screens
| ID | Screen | Route | Key content |
|---|---|---|---|
| 2a | Übersicht | `/` | Ring card (`surface-lit shadow-sm`): 124px ring (stroke 8, primary + glow, track `ink-800`) with free-% inside; kicker "Freies Geld · Oktober", amount `text-3xl`, "frei von {Einnahmen}", "noch N Tage · ≈ X pro Tag" (DAS-01). Balance line (bordered `brand-700`): "Du bekommst/Du schuldest" summed over all groups → `/shared`. Sparziele: horizontal cards 200px (icon, %-tag, name, current / target, 3px bar, "rate / Monat · bis date") (DAS-02/SPA-03). Demnächst: next 3 recurring (date block day + month, title, where, amount). Letzte Buchungen: 5 rows, "Alle" → Girokonto. |
| 2l | Kontodetail | `/accounts/:id` | Kicker (Hauptkonto/Sparziel), balance `text-4xl`, period tag "Oktober 2026", category filter chips (horizontal scroll), rows grouped by day (Heute / Gestern / "Mi., 22. Okt."), each with its payment method (Bar / Überweisung / card digits, TRA-06). Abschlüsse list: one PDF per month-end closing (ABS-05). Header pencil → account settings (KON-05). A row is a 56px touch target and opens 2r (TRA-03); rows of a closed book open read-only (ABS-03). |
| 2d | Konten | `/accounts` | Gesamtsaldo. Privatkonten rows (icon tile 40px, name, sub "Hauptkonto" / "Sparziel · 41 %", balance) + trailing pencil. Gemeinschaftskonten rows (group, members, my net) + pencil. Wiederkehrend: rows with repeat badge, meta "monatlich · nächste 1. Nov. · Girokonto", amount, pencil. Buttons: Konto anlegen, Umbuchung (KON-01/04, TRA-05). |
| 2e | Konto-Einstellungen (sheet) | — | Name, Startsaldo (read-only), Sparziel block (Zielbetrag, Sparrate/Monat, Enddatum) if linked goal; Hauptkonto lock note; Archivieren (disabled for Hauptkonto, KON-02) + Speichern. |
| 2p | Wiederkehrend bearbeiten (sheet) | — | Title + where, Betrag, Monatlich/Jährlich, Ende (optional), next date; Beenden (keeps past bookings) + Speichern. |
| 2b | Quick add (sheet) | — | Type seg Ausgabe/Einnahme/Umbuchung, amount `text-4xl` (placeholder `ink-600`), description, category search + chips row with create-on-type "„x" anlegen" (TRA-04), toggle "In Gruppe teilen", toggle "Automatisch wiederholen" (Monatlich/Jährlich, Start, Ende optional, hint "Wird am 1. jedes Monats automatisch gebucht."), Konto chips, Zahlungsart select (Bar / Überweisung / the account's card digits, default Bar, TRA-06); pinned keypad (3×4, 42px keys) + Speichern. |
| 2c | Quick add, group split | — | Group chips, Zahlungsart select (Bar / Überweisung (privat) / Überweisung vom Gemeinschaftskonto / group cards "9876 – corgi" / members' private cards "1234 – Minla privat", TRA-07); "Bezahlt von" member chips only for Bar and Überweisung (privat), a card fixes the payer; 2 members → slider (Du x % · amount / partner); ≥3 → seg Gleich / Beträge / Prozent. Gleich: participant chips + "auf N Personen · je X" + hint "Nur für eine Person? Dann nur sie auswählen." Beträge/Prozent: one input per member, footer "Summe a / b" + "noch offen x" / "✓" (GEM-04). Other payer note: "{Name} hat bezahlt – dein Kontostand ändert sich erst beim Ausgleich." (VER-03). |
| 2r | Transaktion bearbeiten (sheet) | — | Opens from a row on 2l (TRA-03). Own entry (`can_edit`): the quick-add fields prefilled (Ausgabe/Einnahme seg, amount `text-4xl`, category, description, date), account(s) as read-only text (they cannot change), Löschen (destructive outline) + Speichern. Löschen swaps the sheet for a confirmation "Transaktion löschen?" (Abbrechen / Löschen); the typed input stays. A transfer has no type or category. Other entry (`can_edit: false`, e.g. the mirror of a shared expense, VER-06): read-only details and a note, no actions. |
| 2f | Gemeinsam | `/shared` | Total net across groups. Group cards: icon, name, mode tag, avatar stack, "N Personen", my net; trailing 44px pencil column → group settings. "Neue Gruppe". |
| 2g | Gruppe | `/shared/:id` | Title row: group name left, my net in the open book right, same line (`tabular-nums`, + = I get, − = I owe, GEM-05). Mode tag ("Automatisch am 31.10." / "Manueller Ausgleich"), people count, member strip (avatar 40, name, "bekommt/schuldet" — for me "bekommst/schuldest", amount), transactions with payer or payment method (card "9876 – corgi", Bar, Überweisung), people count, my share. No balance/Ausgleichen card and no card-digits button here (moved to 2j). Header gear → settings. |
| 2h | Ausgleich (sheet) | — | Opens from 2j. Closes the book (ABS-01). Without shared bank account: minimal transfers (GEM-06). With shared bank account: top-ups "{Name} zahlt x € ein" (GEM-27). Mine: border `brand-700`, actions (payer: Als bezahlt markieren → wartet; receiver, or another member for a top-up: Erhalt bestätigen). PayPal.me link with amount when I pay a member and the receiver has a name (GEM-07). Others: read-only "zwischen anderen Mitgliedern". Unconfirmed amounts from the previous closing are marked "aus dem letzten Ausgleich" (GEM-30). Confirmed → booked as Rückerstattung/Ausgleich or Einzahlung in Zielkonto (VER-02, VER-07). |
| 2i | Neue Gruppe (sheet) | — | Name, members (friends only, me locked), Ausgleichsmodus radio cards (required), "Gemeinsames Bankkonto" Ja/Nein radio cards (required, no default, GEM-23); create disabled until both chosen. Zielkonto chips; "Gruppe erstellen" (GEM-01/08, VER-05). |
| 2j | Gruppeneinstellungen (sheet) | — | Same fields prefilled + "Einstellungen speichern". Ausgleich section: my debt lines, "N Überweisungen gleichen alles aus." / top-ups, open-entries note, Ausgleichen → 2h (GEM-06). With shared bank account: Gruppenkarten list (digits + Karteninhaber, add/remove, GEM-24) and Einzahlen/Auszahlen (GEM-26). Abschlüsse list: my PDFs per closing, newest first (ABS-05). "Gruppe verlassen" disabled unless my net is 0 (GEM-09) and, with shared bank account, GEM-28 holds; reason shown. |
| 2m | Freunde – Mein Code | `/friends` | Seg Mein Code / Scannen. QR 176px on `ink-200` panel (`rounded-lg`, primary glow), name, handle, hint, Link teilen + Neu erzeugen (FRE-01/03/04). Anfragen (Annehmen/Ablehnen). Freunde list (shared groups as sub). |
| 2n | Freunde – Scannen | `/friends?tab=scan` | Camera viewfinder 300px with primary corner marks + scan line; hint (FRE-02). |
| 2q | Benachrichtigungen (sheet) | — | Rows: icon circle, text, time, unread dot; tap → target screen (NOT-01). |
| 2o | Profil (sheet) | — | Avatar, name, email; Sprache DE/EN, PayPal.me-Name, Zwei-Faktor, Abmelden (AUTH-06). |

## Quick add context (FAB)
- On a group screen: share on, that group selected.
- On a normal account: account preselected.
- On a savings-goal account: type Umbuchung, "Nach" = that account.

## Copy
All strings exist DE + EN in the `T` object of the v2 prototype; move them to `frontend/src/i18n/locales/{de,en}.json` under feature namespaces (`dashboard.*`, `accounts.*`, `shared.*`, `friends.*`, `transaction.*`, `recurring.*`, `notifications.*`).

## Out of scope in this design
Konto anlegen screen, desktop layouts beyond the shell rule above, category chart (DAS-03), offline/OCR (phase 2).
