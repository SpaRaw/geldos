import { parseReceipt } from "@/lib/receipt/parseReceipt";
import { cardDigitsOf } from "@/lib/receipt/receiptCard";

describe(cardDigitsOf, () => {
  it.each([
    ["stars", "Karte ****1234"],
    ["stars after a colon", "Kartennummer: ****1234"],
    ["a long run of stars", "PAN ************1234"],
    ["grouped stars", "**** **** **** 1234"],
    ["grouped with dashes", "****-****-****-1234"],
    ["x as mask", "XXXX XXXX XXXX 1234"],
    ["lower case x", "xxxx1234"],
    ["hash as mask", "####1234"],
    ["dots from a print driver", "•••• 1234"],
    ["first digits shown", "5412 75XX XXXX 1234"],
    ["three mask characters", "Visa ***1234"],
  ])("reads %s", (_name, line) => {
    expect(cardDigitsOf([line])).toBe("1234");
  });

  it("keeps leading zeros", () => {
    expect(cardDigitsOf(["****0042"])).toBe("0042");
  });

  it("reads letters OCR confuses with digits", () => {
    expect(cardDigitsOf(["****l2O4"])).toBe("1204");
  });

  it("finds the card among other lines", () => {
    expect(
      cardDigitsOf(["EDEKA", "SUMME 24,81", "Kartenzahlung", "****1234"]),
    ).toBe("1234");
  });

  it("accepts the same digits printed twice", () => {
    expect(cardDigitsOf(["****1234", "Karte ****1234"])).toBe("1234");
  });

  it("refuses to guess between two different cards", () => {
    expect(cardDigitsOf(["****1234", "****5678"])).toBeNull();
  });

  it.each([
    ["an unmasked card number", "5412 7512 3456 1234"],
    ["an unmasked run", "5412751234561234"],
    ["a terminal id", "Terminal-ID 12345678"],
    ["a trace number", "Beleg-Nr. 1234"],
    ["only the sequence number", "Karte 0"],
    ["too few digits", "****123"],
    ["too many digits", "****12345"],
    ["too short a mask", "**1234"],
    ["a word ending in x", "Box 1234"],
    ["a word full of x", "Taxxx1234"],
    ["no card at all", "SUMME 24,81"],
  ])("gives null for %s", (_name, line) => {
    expect(cardDigitsOf([line])).toBeNull();
  });

  it("gives null without lines", () => {
    expect(cardDigitsOf([])).toBeNull();
  });

  it("reads long lines of noise in linear time", () => {
    const started = performance.now();

    cardDigitsOf([
      "*".repeat(50_000),
      "x".repeat(50_000),
      "* ".repeat(50_000),
      `${"#- ".repeat(30_000)}1`,
    ]);

    expect(performance.now() - started).toBeLessThan(500);
  });
});

describe("card digits in the parsed receipt (OCR-07)", () => {
  const today = new Date("2026-11-08T12:00:00Z");

  it("reads them from a card slip", () => {
    const slip =
      "EDEKA\nSUMME 24,81\nKartenzahlung\nVisa Debit\nKarte ****1234\n";

    expect(parseReceipt(slip, today).cardDigits).toBe("1234");
  });

  it("gives null for the real photo that only reads Karte 0", () => {
    expect(
      parseReceipt("SUMME 24,81\nKartenzahlung\nKarte 0\n", today).cardDigits,
    ).toBeNull();
  });
});
