import {
  cardDigitSchema,
  replaceCardDigitsSchema,
} from "@/features/accounts/schemas";

describe("card digit schema", () => {
  it.each(["1234", "0042", "0000"])("accepts %s", (digits) => {
    expect(cardDigitSchema.safeParse(digits).success).toBe(true);
  });

  it.each(["123", "12345", "12a4", "", " 123", "1234\n", "١٢٣٤"])(
    "rejects %j",
    (digits) => {
      expect(cardDigitSchema.safeParse(digits).success).toBe(false);
    },
  );

  it("rejects numbers", () => {
    expect(cardDigitSchema.safeParse(1234).success).toBe(false);
  });
});

describe("replace card digits schema", () => {
  it("accepts an empty list and keeps leading zeros", () => {
    expect(replaceCardDigitsSchema.parse({ card_digits: [] })).toStrictEqual({
      card_digits: [],
    });
    expect(
      replaceCardDigitsSchema.parse({ card_digits: ["0042"] }),
    ).toStrictEqual({ card_digits: ["0042"] });
  });

  it("accepts 10 entries and rejects 11", () => {
    const ten = Array.from({ length: 10 }, (_, i) =>
      String(i).padStart(4, "0"),
    );

    expect(
      replaceCardDigitsSchema.safeParse({ card_digits: ten }).success,
    ).toBe(true);
    expect(
      replaceCardDigitsSchema.safeParse({ card_digits: [...ten, "9999"] })
        .success,
    ).toBe(false);
  });

  it("rejects duplicates", () => {
    expect(
      replaceCardDigitsSchema.safeParse({ card_digits: ["1234", "1234"] })
        .success,
    ).toBe(false);
  });
});
