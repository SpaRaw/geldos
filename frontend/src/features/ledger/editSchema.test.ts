import {
  editDefaults,
  editTransactionSchema,
} from "@/features/ledger/editSchema";
import { txRow } from "@/test/transactions";

describe(editDefaults, () => {
  it("starts with the stored values, the amount typed the way the language reads it", () => {
    const row = txRow({
      id: 1,
      amount_cents: 123456,
      description: "Rewe",
      category: { id: 7, name: "Lebensmittel" },
    });

    expect(editDefaults(row, "de")).toStrictEqual({
      type: "expense",
      amount_cents: "1234,56",
      booked_on: "2026-05-15",
      description: "Rewe",
      category_id: 7,
    });
    expect(editDefaults(row, "en").amount_cents).toBe("1234.56");
  });

  it("uses empty text and no category for a transfer without description", () => {
    expect(
      editDefaults(
        txRow({ id: 2, type: "transfer", counter_account_id: 2 }),
        "de",
      ),
    ).toMatchObject({ type: "transfer", description: "", category_id: null });
  });
});

describe(editTransactionSchema, () => {
  const input = {
    type: "expense" as const,
    amount_cents: "12,50",
    booked_on: "2026-05-15",
    description: "  Rewe  ",
    category_id: 7,
  };

  it("turns an expense into the PATCH fields with a trimmed description", () => {
    expect(editTransactionSchema("de").parse(input)).toStrictEqual({
      type: "expense",
      amount_cents: 1250,
      booked_on: "2026-05-15",
      description: "Rewe",
      category_id: 7,
    });
  });

  it("sends an emptied description as null", () => {
    expect(
      editTransactionSchema("de").parse({ ...input, description: " " })
        .description,
    ).toBeNull();
  });

  it("leaves type and category out for a transfer", () => {
    expect(
      editTransactionSchema("de").parse({
        ...input,
        type: "transfer",
        category_id: null,
      }),
    ).toStrictEqual({
      amount_cents: 1250,
      booked_on: "2026-05-15",
      description: "Rewe",
    });
  });

  it("requires a category for an expense or income", () => {
    const result = editTransactionSchema("de").safeParse({
      ...input,
      category_id: null,
    });

    expect(result.error?.issues).toMatchObject([
      {
        path: ["category_id"],
        message: "Bitte eine Kategorie wählen.",
      },
    ]);
  });
});
