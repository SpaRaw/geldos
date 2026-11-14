import {
  paymentDefaults,
  repeatDefaults,
  transactionSchema,
  type TransactionInputValues,
} from "@/features/ledger/schemas";

const expense: TransactionInputValues = {
  type: "expense",
  amount_cents: "12,50",
  booked_on: "2026-11-05",
  description: "",
  category_id: 7,
  ...paymentDefaults,
  account_id: "1",
  to_account_id: "",
  ...repeatDefaults,
};

const schema = transactionSchema("de");

describe(transactionSchema, () => {
  it("makes a single booking while repeat is off", () => {
    expect(schema.safeParse(expense)).toMatchObject({
      success: true,
      data: {
        kind: "transaction",
        input: { booked_on: "2026-11-05", amount_cents: 1250 },
      },
    });
  });

  it("makes a rule from the booking date, without an end date when it is empty", () => {
    const result = schema.safeParse({
      ...expense,
      repeat: true,
      interval: "yearly",
    });

    expect(result).toMatchObject({
      success: true,
      data: {
        kind: "recurring",
        input: { interval: "yearly", start_on: "2026-11-05" },
      },
    });
    expect(JSON.stringify(result.data)).not.toContain("end_on");
  });

  it("rejects a malformed end date once repeat is on", () => {
    const result = schema.safeParse({
      ...expense,
      repeat: true,
      end_on: "31.12.2027",
    });

    expect(result.error?.issues).toMatchObject([
      {
        path: ["end_on"],
        message: "Bitte ein gültiges Datum wählen.",
      },
    ]);
  });

  it("ignores the end date while repeat is off", () => {
    expect(
      schema.safeParse({ ...expense, end_on: "31.12.2027" }),
    ).toMatchObject({ success: true, data: { kind: "transaction" } });
  });

  it("books a transfer once, whatever the repeat fields say", () => {
    const result = schema.safeParse({
      ...expense,
      type: "transfer",
      to_account_id: "2",
      category_id: null,
      repeat: true,
      end_on: "31.12.2027",
    });

    expect(result).toMatchObject({
      success: true,
      data: { kind: "transfer" },
    });
  });
});
