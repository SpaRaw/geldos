import { parseReceipt } from "@/lib/receipt/parseReceipt";

const today = new Date(2026, 10, 4);

const rewe = `
REWE
REWE Markt GmbH
Hauptstr. 12
12345 Musterstadt
UID Nr.: DE812706034
EUR
BANANE 1,29 B
MILCH 3,5% 1,19 B
BROT 2,49 B
--------------------------
SUMME EUR 4,97
Geg. EC-Cash EUR 4,97
Steuer % Netto Steuer Brutto
B= 7,0% 4,64 0,33 4,97
03.11.2026 18:42 Bon-Nr.:4711
`;

const englishShop = `
Corner Shop Ltd
12 High Street
Receipt
Coffee 3.20
Sandwich 5.75
Subtotal 8.95
VAT 20% 1.49
TOTAL 8.95
Cash 10.00
Change 1.05
Date: 2026-11-02 09:15
`;

/**
 * Tesseract output of a real supermarket receipt photo (#256), shortened and anonymised: logo noise first, a misread
 * total on the SUMME line, the right total twice on the card payment lines, and a broken date.
 */
const noisyPhoto = `
|e
if THE
Ei DEKA
Terh Muster
EDEKA, ser strahe® 2
86343 loniashrunn
www, exlekz de
ER
Wagn.St.Pizza 3,96» 2 7,38 A
Monst, Wild.B.0, 51             ‚49
Pfand                          0,25%B
Alpenhain Obazda                1,49 AW
Posten: 13° een2
SUMME    €          24,81
Visa                   |         24,87
“KUN Fo Nf fe =F
Edeka Muster
Kartenzahlung
Visa Debit
EUR 24,87
Karte 0
Datum 26,0  9, 26                  08: 13 Uhr
Zahlung erfolgt‘
`;

describe(parseReceipt, () => {
  it("reads a noisy photo of a real receipt", () => {
    expect(parseReceipt(noisyPhoto, today)).toStrictEqual({
      merchant: "EDEKA",
      totalCents: 2487,
      bookedOn: "2026-09-26",
      cardDigits: null,
    });
  });

  it("reads merchant, total and date of a German receipt", () => {
    expect(parseReceipt(rewe, today)).toStrictEqual({
      merchant: "REWE",
      totalCents: 497,
      bookedOn: "2026-11-03",
      cardDigits: null,
    });
  });

  it("reads an English receipt and skips subtotal, tax and change", () => {
    expect(parseReceipt(englishShop, today)).toStrictEqual({
      merchant: "Corner Shop Ltd",
      totalCents: 895,
      bookedOn: "2026-11-02",
      cardDigits: null,
    });
  });

  it.each([
    ["Zu zahlen 1.234,56", 123_456],
    ["GESAMTBETRAG: 12,30 EUR", 1230],
    ["Total due $1,234.50", 123_450],
    ["Gesamt 7.99", 799],
    ["SUMME € 0,99", 99],
  ])("reads the total of %j", (line, cents) => {
    expect(parseReceipt(`Shop\n${line}`, today).totalCents).toBe(cents);
  });

  it.each([
    ["SUMNE EUR 12,30", 1230],
    ["5UMME 12,30", 1230],
    ["Surnme 12,30", 1230],
    ["T0TAL 12.30", 1230],
    ["Gesamtbetrag: 12,30", 1230],
  ])("reads the total keyword misread as %j", (line, cents) => {
    expect(parseReceipt(`Shop\nBrot 2,49\n${line}`, today).totalCents).toBe(
      cents,
    );
  });

  it.each([
    ["SUMME 12, 30", 1230],
    ["SUMME 12 ,30", 1230],
    ["SUMME 1O,3O", 1030],
    ["SUMME EUR12,30", 1230],
  ])("reads the misread amount in %j", (line, cents) => {
    expect(parseReceipt(`Shop\n${line}`, today).totalCents).toBe(cents);
  });

  it("trusts the amount the total and payment lines agree on", () => {
    const text = "Shop\nSUMME 24,81\nVisa 24,87\nKartenzahlung\nEUR 24,87";

    expect(parseReceipt(text, today).totalCents).toBe(2487);
  });

  it("takes the card payment when the total line is lost", () => {
    const text = "Shop\nBrot 2,49\nKartenzahlung\ngirocard\nEUR 7,99";

    expect(parseReceipt(text, today).totalCents).toBe(799);
  });

  it("takes the largest amount when no line names the total", () => {
    const text =
      "Shop\nBrot 2,49\nKaffee 6,99\nMilch 1,19\nS4ME 10,67\nGeg. Bar 20,00\nRückgeld 9,33";

    expect(parseReceipt(text, today).totalCents).toBe(1067);
  });

  it.each([
    ["Gesamtbetrag inkl. MwSt 24,87", 2487],
    ["Summe inkl. 19 % USt: 24,87", 2487],
    ["Total (Inclusive of GST): 24.87", 2487],
    ["Total Incl. VAT 24.87", 2487],
    ["Endsumme 24,87", 2487],
    ["Rechnungsbetrag 24,87", 2487],
    ["Total Payable: 24.87", 2487],
  ])("takes %j as the total", (line, cents) => {
    expect(parseReceipt(`Shop\nBrot 1,00\n${line}`, today).totalCents).toBe(
      cents,
    );
  });

  it("skips a sum without tax for the sum with tax", () => {
    const german = "Shop\nSumme exkl. MwSt 28,58\nSumme inkl. MwSt 30,30";
    const english =
      "Shop\nTotal (Excluding GST): 28.58\nTotal (Inclusive of GST): 30.30";

    expect(parseReceipt(german, today).totalCents).toBe(3030);
    expect(parseReceipt(english, today).totalCents).toBe(3030);
  });

  it("skips a line that only says how much tax is included", () => {
    const text = "Shop\nSumme 30,30\nGST @6% included in total 1,72";

    expect(parseReceipt(text, today).totalCents).toBe(3030);
  });

  it("does not let tax summary rows outvote the total", () => {
    const text =
      "Shop\nTotal 0% supplies: 39.01\nTotal 0% supplies: 39.01\nTotal Payable: 20.21";

    expect(parseReceipt(text, today).totalCents).toBe(2021);
  });

  it.each([
    ["LHANGE DUE 0,70"],
    ["Rückqeld 0,70"],
    ["Ruckgeld EUR 0,70"],
    ["Zwischensumrne 9,90"],
  ])("does not take the misread line %j for the total", (line) => {
    const text = `Shop\nSUMME 2,28\n${line}`;

    expect(parseReceipt(text, today).totalCents).toBe(228);
  });

  it("reads a long line of OCR noise in linear time", () => {
    // Overlapping regex classes would backtrack for minutes on such a line and freeze the page.
    const noise = `EUR${" ".repeat(20_000)}x\nEUR ${". ".repeat(20_000)}x\n${"5 Mai ".repeat(20_000)}`;

    expect(parseReceipt(`Shop\n${noise}`, today).totalCents).toBeNull();
  }, 1000);

  it("does not take a card bought as an item for the payment", () => {
    const text = "Shop\nGeburtstagskarte 2,99\nSUMME 2,99\nBar 5,00";

    expect(parseReceipt(text, today).totalCents).toBe(299);
  });

  it("takes the amount from the next line when the total line has none", () => {
    expect(parseReceipt("Bäckerei Klein\nSUMME\n5,40", today)).toStrictEqual({
      merchant: "Bäckerei Klein",
      totalCents: 540,
      bookedOn: null,
      cardDigits: null,
    });
  });

  it("prefers the amount to pay over a plain sum", () => {
    const text = "Kiosk\nSumme 12,00\nRabatt -2,00\nZu zahlen 10,00";

    expect(parseReceipt(text, today).totalCents).toBe(1000);
  });

  it.each([
    ["Datum 01.11.26", "2026-11-01"],
    ["31/10/2026", "2026-10-31"],
    ["10/31/2026", "2026-10-31"],
    ["05/04/2026", "2026-04-05"],
    ["2026-11-04", "2026-11-04"],
    ["30.02.2026 31.10.2026", "2026-10-31"],
  ])("reads the date of %j", (line, iso) => {
    expect(parseReceipt(`Shop\n${line}`, today).bookedOn).toBe(iso);
  });

  it.each([
    ["Datum 26.  09, 26", "2026-09-26"],
    ["Dat   m 26. ‚09, 26", "2026-09-26"],
    ["02,11.2026 10:15", "2026-11-02"],
    ["O2.11.2O26", "2026-11-02"],
    ["02-11-2026", "2026-11-02"],
    ["Datum 26,0  9, 26     08:13 Uhr", "2026-09-26"],
    ["Date: 3 0/10/2026", "2026-10-30"],
  ])("reads the misread date in %j", (line, iso) => {
    expect(parseReceipt(`Shop\n${line}`, today).bookedOn).toBe(iso);
  });

  it.each([
    ["26. September 2026", "2026-09-26"],
    ["26. Sept. 2026", "2026-09-26"],
    ["5 Okt 26", "2026-10-05"],
    ["05. März 2026", "2026-03-05"],
    ["05. Maerz 2026", "2026-03-05"],
    ["10 OCT 2026 TUE", "2026-10-10"],
    ["22-Jun-2026 18:07", "2026-06-22"],
    ["Sep 26, 2026", "2026-09-26"],
    ["Zahlung am 7. Dezember 2025", "2025-12-07"],
  ])("reads the date with a month name in %j", (line, iso) => {
    expect(parseReceipt(`Shop\n${line}`, today).bookedOn).toBe(iso);
  });

  it("does not take a word that starts like a month for a date", () => {
    expect(
      parseReceipt("Shop\n12 Mainzer Str 2026", today).bookedOn,
    ).toBeNull();
    expect(parseReceipt("Shop\n3 Augen 2026", today).bookedOn).toBeNull();
    // An item and its price, not 5 May 2026.
    expect(parseReceipt("Shop\n5 Mai 26,90", today).bookedOn).toBeNull();
  });

  it("ignores dates in the future and long ago", () => {
    expect(parseReceipt("Shop\n05.11.2026", today).bookedOn).toBeNull();
    expect(parseReceipt("Shop\n01.01.1999", today).bookedOn).toBeNull();
  });

  it("skips a year misread into the past and takes the next date", () => {
    const text = "Shop\n28.10.2020 17:42\nTSE-Start: 2026-10-28T17:42:10";

    expect(parseReceipt(text, today).bookedOn).toBe("2026-10-28");
  });

  it("returns nothing it cannot read", () => {
    expect(parseReceipt("", today)).toStrictEqual({
      merchant: null,
      totalCents: null,
      bookedOn: null,
      cardDigits: null,
    });
    expect(parseReceipt("12345\n---\n0,00", today)).toStrictEqual({
      merchant: null,
      totalCents: null,
      bookedOn: null,
      cardDigits: null,
    });
  });

  it("skips a zero total", () => {
    expect(parseReceipt("Shop\nSUMME 0,00", today).totalCents).toBeNull();
  });

  it("skips greeting and document lines when looking for the merchant", () => {
    const text = "Willkommen\nKassenbon\n*** Edeka Müller ***\nSUMME 3,00";

    expect(parseReceipt(text, today).merchant).toBe("Edeka Müller");
  });

  it("skips logo noise and takes a known chain named further down", () => {
    const text = "|e\nif THE\nEi DEKA\nwww.edeka.de\nBrot 2,49\nSUMME 2,49";

    expect(parseReceipt(text, today).merchant).toBe("EDEKA");
  });

  it("keeps the whole shop line when it names the chain", () => {
    const text = "EDEKA Center\nMarktplatz 3\nwww.edeka.de\nSUMME 3,00";

    expect(parseReceipt(text, today).merchant).toBe("EDEKA Center");
  });

  it.each([
    ["X \\ EDEKA\nBrot 2,49", "EDEKA"],
    ["Sh Woy EDEKA Center\nBrot 2,49", "EDEKA Center"],
  ])("drops logo noise in front of the chain in %j", (text, merchant) => {
    expect(parseReceipt(text, today).merchant).toBe(merchant);
  });

  it.each([
    ["dm-drogerie markt\nZahnpasta 1,95", "dm-drogerie markt"],
    ["xx\nALDI SÜD\nBrot 1,95", "ALDI SÜD"],
    ["Lidl sagt Danke\nBrot 1,95", "Lidl sagt Danke"],
    ["~~\nRossmann\nSeife 0,95", "Rossmann"],
  ])("finds the chain in %j", (text, merchant) => {
    expect(parseReceipt(text, today).merchant).toBe(merchant);
  });

  it("does not take a tax word for the Netto chain", () => {
    const text = "Café Bär\nKuchen 3,50\nNetto 3,27\nSUMME 3,50";

    expect(parseReceipt(text, today).merchant).toBe("Café Bär");
  });

  it("takes the merchant from the header only, never an item line", () => {
    expect(
      parseReceipt("Wagn.St.Pizza 3,69 € x 2 7,38 A\nSUMME 7,38", today)
        .merchant,
    ).toBeNull();
    expect(parseReceipt("if THE\nCafé Bär\nKuchen 3,50", today).merchant).toBe(
      "Café Bär",
    );
  });

  it("skips a tax invoice title above the shop name", () => {
    const text = "TAX INVOICE\nKiosk am Eck\nBrot 2,49";

    expect(parseReceipt(text, today).merchant).toBe("Kiosk am Eck");
  });

  it("skips address, phone and web lines above an unknown shop name", () => {
    const text =
      "12345 Musterstadt\nTel. 0123 4567\nwww.example.de\nKiosk am Eck\nBrot 2,49";

    expect(parseReceipt(text, today).merchant).toBe("Kiosk am Eck");
  });

  it("cuts a long merchant line to the description limit", () => {
    const merchant = parseReceipt("A".repeat(300), today).merchant;

    expect(merchant).toHaveLength(255);
  });
});
