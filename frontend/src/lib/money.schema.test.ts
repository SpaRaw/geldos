import type { z } from "zod";

import { i18n, supportedLanguages } from "@/i18n";
import { amountCentsSchema } from "@/lib/money";

describe("amount cents schema", () => {
  it.each([
    ["12", 1200],
    ["12,5", 1250],
    ["1.234,56", 123_456],
    ["1,234.56", 123_456],
    ["  0,29 ", 29],
  ])("turns %j into %i cents", (input, expected) => {
    expect(amountCentsSchema("de").parse(input)).toBe(expected);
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
    ["1,234", "validation.amount.invalid"],
    ["-5", "validation.amount.negative"],
    ["-abc", "validation.amount.invalid"],
    ["99999999999999999", "validation.amount.tooLarge"],
  ])("reports %j with i18n key %s", (input, key) => {
    expect(messageFor(amountCentsSchema("de"), input)).toStrictEqual([key]);
  });

  it("follows the UI language for a separator before three digits", () => {
    expect(amountCentsSchema("de").parse("1.234")).toBe(123_400);
    expect(amountCentsSchema("en").parse("1,234")).toBe(123_400);
    expect(messageFor(amountCentsSchema("en"), "1.234")).toStrictEqual([
      "validation.amount.invalid",
    ]);
  });

  it("allows negative amounts when asked", () => {
    const schema = amountCentsSchema("de", { allowNegative: true });

    expect(schema.parse("-12,50")).toBe(-1250);
    expect(messageFor(schema, "-abc")).toStrictEqual([
      "validation.amount.invalid",
    ]);
  });

  it.each(supportedLanguages)(
    "has a %s translation for every error key",
    (language) => {
      const keys = [
        ...messageFor(amountCentsSchema(language), ""),
        ...messageFor(amountCentsSchema(language), "abc"),
        ...messageFor(amountCentsSchema(language), "-5"),
        ...messageFor(amountCentsSchema(language), "99999999999999999"),
      ];

      expect(keys).toHaveLength(4);

      for (const key of keys) {
        expect(i18n.getResource(language, "common", key)).toBeTypeOf("string");
      }
    },
  );
});
