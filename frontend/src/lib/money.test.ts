import type { z } from "zod";

import { i18n, supportedLanguages } from "@/i18n";
import {
  amountCentsSchema,
  createAmountCentsSchema,
  formatCents,
  parseAmountToCents,
} from "@/lib/money";

const NBSP = "\u00a0";

describe(formatCents, () => {
  it.each([
    [123_456, `1.234,56${NBSP}€`],
    [0, `0,00${NBSP}€`],
    [5, `0,05${NBSP}€`],
    [100, `1,00${NBSP}€`],
    [99_999_999, `999.999,99${NBSP}€`],
    [-123_456, `-1.234,56${NBSP}€`],
    [-5, `-0,05${NBSP}€`],
  ])("formats %i cents in German as %j", (cents, expected) => {
    expect(formatCents(cents, "de")).toBe(expected);
  });

  it.each([
    [123_456, "€1,234.56"],
    [0, "€0.00"],
    [5, "€0.05"],
    [100, "€1.00"],
    [99_999_999, "€999,999.99"],
    [-123_456, "-€1,234.56"],
    [-5, "-€0.05"],
  ])("formats %i cents in English as %j", (cents, expected) => {
    expect(formatCents(cents, "en")).toBe(expected);
  });

  // cents / 100 as a double prints .90 for MAX_SAFE_INTEGER and .56 for 7_684_318_559_351_457.
  it.each([
    [Number.MAX_SAFE_INTEGER, "€90,071,992,547,409.91"],
    [-Number.MAX_SAFE_INTEGER, "-€90,071,992,547,409.91"],
    [7_684_318_559_351_457, "€76,843,185,593,514.57"],
    [4_503_599_627_370_497, "€45,035,996,273,704.97"],
    [999_999_999_999_999, "€9,999,999,999,999.99"],
  ])("keeps every cent of %i cents in English", (cents, expected) => {
    expect(formatCents(cents, "en")).toBe(expected);
  });

  it.each([
    [Number.MAX_SAFE_INTEGER, `90.071.992.547.409,91${NBSP}€`],
    [-7_684_318_559_351_457, `-76.843.185.593.514,57${NBSP}€`],
  ])("keeps every cent of %i cents in German", (cents, expected) => {
    expect(formatCents(cents, "de")).toBe(expected);
  });

  it("prints negative zero without a minus sign", () => {
    expect(formatCents(-0, "de")).toBe(`0,00${NBSP}€`);
    expect(formatCents(-0, "en")).toBe("€0.00");
  });

  it.each([12.5, Number.NaN, Number.POSITIVE_INFINITY, 2 ** 53])(
    "rejects %s because cents must be a safe integer",
    (cents) => {
      expect(() => formatCents(cents, "de")).toThrow(RangeError);
    },
  );
});

describe(parseAmountToCents, () => {
  it.each([
    ["12", 1200],
    ["12,5", 1250],
    ["12.5", 1250],
    ["12,50", 1250],
    ["12.50", 1250],
    ["12,00", 1200],
    ["1.234,56", 123_456],
    ["1,234.56", 123_456],
    ["1.234,5", 123_450],
    ["1,234.5", 123_450],
    ["1.234.567", 123_456_700],
    ["1,234,567", 123_456_700],
    ["1.234.567,89", 123_456_789],
    ["1,234,567.89", 123_456_789],
    ["1000,5", 100_050],
    ["1000.5", 100_050],
    ["12345", 1_234_500],
    ["007", 700],
    ["0", 0],
    ["0,00", 0],
  ])("parses %j as %i cents", (input, expected) => {
    expect(parseAmountToCents(input)).toBe(expected);
  });

  it.each([
    ["  12,50  ", 1250],
    ["\t1.234,56\n", 123_456],
    [`${NBSP}12${NBSP}`, 1200],
  ])("ignores surrounding whitespace in %j", (input, expected) => {
    expect(parseAmountToCents(input)).toBe(expected);
  });

  // parseFloat(x) * 100 gives 28.999999999999996, 56.99999999999999, 114.99999999999999, 434.99999999999994 here.
  it.each([
    ["0,29", 29],
    ["0.29", 29],
    ["0,57", 57],
    ["1,15", 115],
    ["4,35", 435],
    ["19,99", 1999],
    ["1.234,07", 123_407],
  ])("does no float math for %j", (input, expected) => {
    expect(parseAmountToCents(input)).toBe(expected);
  });

  it.each([
    [""],
    ["   "],
    ["abc"],
    ["12a"],
    ["a12"],
    ["1e3"],
    ["NaN"],
    ["Infinity"],
    ["12 €"],
    ["€12"],
    ["+12"],
  ])("rejects empty or non-numeric input %j", (input) => {
    expect(parseAmountToCents(input)).toBeNull();
  });

  it.each([
    ["1,005"],
    ["1.005"],
    ["1,2345"],
    ["0,005"],
    ["1.234,567"],
    ["1,234.567"],
  ])("rejects more than two decimals in %j", (input) => {
    expect(parseAmountToCents(input)).toBeNull();
  });

  it.each([
    ["1.234", "single separator before three digits is ambiguous"],
    ["12,", "separator without digits"],
    [".5", "no integer part"],
    [",5", "no integer part"],
    ["1.2.3", "group of one digit"],
    ["12.3.45", "group of one digit before decimals"],
    ["1,23,456", "group of two digits"],
    ["1234,567,890", "first group too long"],
    ["1,234,56", "group and decimal separator are equal"],
    ["1.234.56", "group and decimal separator are equal"],
    ["1.234,567.89", "mixed group separators"],
    ["1,234.567,89", "mixed group separators"],
    ["12 34", "inner space"],
    ["1 234,56", "inner space"],
    ["1,,5", "doubled separator"],
  ])("rejects badly grouped %j (%s)", (input) => {
    expect(parseAmountToCents(input)).toBeNull();
  });

  describe("sign", () => {
    it.each([["-12,50"], ["-0"], ["\u221212,50"], ["-1.234,56"]])(
      "rejects %j without allowNegative",
      (input) => {
        expect(parseAmountToCents(input)).toBeNull();
        expect(parseAmountToCents(input, { allowNegative: false })).toBeNull();
      },
    );

    it.each([
      ["-12,50", -1250],
      ["\u221212,50", -1250],
      ["-1.234,56", -123_456],
      ["-1,234.56", -123_456],
      ["-0,29", -29],
      ["  -12  ", -1200],
    ])("parses %j as %i cents with allowNegative", (input, expected) => {
      expect(parseAmountToCents(input, { allowNegative: true })).toBe(expected);
    });

    it("returns +0, never -0, for a negative zero", () => {
      expect(parseAmountToCents("-0,00", { allowNegative: true })).toBe(0);
    });

    it.each([["-"], ["--5"], ["- 12"], ["-.5"], ["-abc"], ["+-5"]])(
      "rejects malformed negative %j even with allowNegative",
      (input) => {
        expect(parseAmountToCents(input, { allowNegative: true })).toBeNull();
      },
    );
  });

  describe("safe integer range", () => {
    it("accepts the largest safe amount", () => {
      expect(parseAmountToCents("90071992547409,91")).toBe(
        Number.MAX_SAFE_INTEGER,
      );
      expect(
        parseAmountToCents("-90.071.992.547.409,91", { allowNegative: true }),
      ).toBe(-Number.MAX_SAFE_INTEGER);
    });

    it.each([
      ["90071992547409,92"],
      ["9007199254740992"],
      ["1".padEnd(400, "0")],
    ])("rejects %j because cents are not a safe integer", (input) => {
      expect(parseAmountToCents(input)).toBeNull();
      expect(
        parseAmountToCents(`-${input}`, { allowNegative: true }),
      ).toBeNull();
    });
  });

  it("round-trips the number part of a formatted amount", () => {
    const formatted = formatCents(123_456, "de").replace(`${NBSP}€`, "");

    expect(parseAmountToCents(formatted)).toBe(123_456);
  });
});

describe("amount cents schema", () => {
  it.each([
    ["12", 1200],
    ["12,5", 1250],
    ["1.234,56", 123_456],
    ["1,234.56", 123_456],
    ["  0,29 ", 29],
  ])("turns %j into %i cents", (input, expected) => {
    expect(amountCentsSchema.parse(input)).toBe(expected);
  });

  function messageFor(schema: z.ZodType, input: unknown): string[] {
    const result = schema.safeParse(input);

    return result.success ? [] : result.error.issues.map((i) => i.message);
  }

  it.each([
    ["", "validation.amount.required"],
    ["   ", "validation.amount.required"],
    [undefined, "validation.amount.required"],
    [null, "validation.amount.required"],
    ["abc", "validation.amount.invalid"],
    ["1,005", "validation.amount.invalid"],
    ["1.234", "validation.amount.invalid"],
    ["-5", "validation.amount.negative"],
    ["-abc", "validation.amount.invalid"],
    ["99999999999999999", "validation.amount.tooLarge"],
  ])("reports %j with i18n key %s", (input, key) => {
    expect(messageFor(amountCentsSchema, input)).toStrictEqual([key]);
  });

  it("allows negative amounts when asked", () => {
    const schema = createAmountCentsSchema({ allowNegative: true });

    expect(schema.parse("-12,50")).toBe(-1250);
    expect(messageFor(schema, "-abc")).toStrictEqual([
      "validation.amount.invalid",
    ]);
  });

  it.each(supportedLanguages)(
    "has a %s translation for every error key",
    (language) => {
      const keys = [
        ...messageFor(amountCentsSchema, ""),
        ...messageFor(amountCentsSchema, "abc"),
        ...messageFor(amountCentsSchema, "-5"),
        ...messageFor(amountCentsSchema, "99999999999999999"),
      ];

      expect(keys).toHaveLength(4);

      for (const key of keys) {
        expect(i18n.getResource(language, "common", key)).toBeTypeOf("string");
      }
    },
  );
});
