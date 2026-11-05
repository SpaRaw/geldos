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

describe(parseReceipt, () => {
  it("reads merchant, total and date of a German receipt", () => {
    expect(parseReceipt(rewe, today)).toStrictEqual({
      merchant: "REWE",
      totalCents: 497,
      bookedOn: "2026-11-03",
    });
  });

  it("reads an English receipt and skips subtotal, tax and change", () => {
    expect(parseReceipt(englishShop, today)).toStrictEqual({
      merchant: "Corner Shop Ltd",
      totalCents: 895,
      bookedOn: "2026-11-02",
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

  it("takes the amount from the next line when the total line has none", () => {
    expect(parseReceipt("Bäckerei Klein\nSUMME\n5,40", today)).toStrictEqual({
      merchant: "Bäckerei Klein",
      totalCents: 540,
      bookedOn: null,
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

  it("ignores dates in the future and long ago", () => {
    expect(parseReceipt("Shop\n05.11.2026", today).bookedOn).toBeNull();
    expect(parseReceipt("Shop\n01.01.1999", today).bookedOn).toBeNull();
  });

  it("returns nothing it cannot read", () => {
    expect(parseReceipt("", today)).toStrictEqual({
      merchant: null,
      totalCents: null,
      bookedOn: null,
    });
    expect(parseReceipt("12345\n---\n0,00", today)).toStrictEqual({
      merchant: null,
      totalCents: null,
      bookedOn: null,
    });
  });

  it("skips a zero total", () => {
    expect(parseReceipt("Shop\nSUMME 0,00", today).totalCents).toBeNull();
  });

  it("skips greeting and document lines when looking for the merchant", () => {
    const text = "Willkommen\nKassenbon\n*** Edeka Müller ***\nSUMME 3,00";

    expect(parseReceipt(text, today).merchant).toBe("Edeka Müller");
  });

  it("cuts a long merchant line to the description limit", () => {
    const merchant = parseReceipt("A".repeat(300), today).merchant;

    expect(merchant).toHaveLength(255);
  });
});
