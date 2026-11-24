import {
  expenseSchema,
  expenseValuesOf,
  incompleteKey,
  newExpenseValues,
  type ExpenseInputValues,
} from "@/features/shared-accounts/expenseSchema";
import { tx } from "@/features/shared-accounts/groupFixtures";
import { evaluateSplit } from "@/features/shared-accounts/splitMath";
import { todayIso } from "@/features/savings/schemas";

const members = [
  { id: 1, username: "anna" },
  { id: 2, username: "ben" },
  { id: 3, username: "cleo" },
];

function values(changes: Partial<ExpenseInputValues>): ExpenseInputValues {
  return {
    ...newExpenseValues(members, 1),
    amount_cents: "10,00",
    category_id: 7,
    ...changes,
  };
}

function typed(...texts: readonly string[]): ExpenseInputValues["shares"] {
  return members.map((member, index) => ({
    userId: member.id,
    included: true,
    text: texts[index] ?? "",
  }));
}

describe(expenseSchema, () => {
  const schema = expenseSchema("de");

  it("starts with an expense paid by me, split equally between everyone", () => {
    expect(newExpenseValues(members, 2)).toStrictEqual({
      type: "expense",
      amount_cents: "",
      booked_on: todayIso(),
      description: "",
      category_id: null,
      paid_by: 2,
      payment_method: "cash",
      card_id: null,
      repeat: false,
      interval: "monthly",
      end_on: "",
      mirror_account_id: "",
      mode: "equal",
      shares: [
        { userId: 1, included: true, text: "" },
        { userId: 2, included: true, text: "" },
        { userId: 3, included: true, text: "" },
      ],
    });
  });

  it("sends the card with a private card and nothing for a stored card without id", () => {
    const card = schema.safeParse(
      values({ payment_method: "private_card", card_id: 5 }),
    );
    const stored = schema.safeParse(
      values({ payment_method: "private_card", card_id: null }),
    );

    expect(card.success && card.data).toMatchObject({
      payment_method: "private_card",
      card_id: 5,
    });
    expect(stored.success && stored.data).not.toHaveProperty("payment_method");
  });

  it("turns the typed values into the API body", () => {
    const result = schema.safeParse(
      values({ description: "  Pizza  ", paid_by: 2 }),
    );

    expect(result.success && result.data).toStrictEqual({
      type: "expense",
      amount_cents: 1000,
      booked_on: todayIso(),
      description: "Pizza",
      category_id: 7,
      paid_by: 2,
      payment_method: "cash",
      split: {
        mode: "equal",
        participants: [{ user_id: 1 }, { user_id: 2 }, { user_id: 3 }],
      },
    });
  });

  it("sends an empty description as null", () => {
    const result = schema.safeParse(values({ description: "   " }));

    expect(result.success && result.data.description).toBeNull();
  });

  it("needs a category", () => {
    const result = schema.safeParse(values({ category_id: null }));

    expect(!result.success && result.error.issues[0]?.path).toStrictEqual([
      "category_id",
    ]);
  });

  it("rejects a description that is too long", () => {
    const result = schema.safeParse(values({ description: "x".repeat(256) }));

    expect(result.success).toBe(false);
  });

  it.each([
    ["equal", typed(), "sharedAccounts.expense.needParticipants"],
    ["absolute", typed("3", "3"), "sharedAccounts.expense.needSum"],
    ["percent", typed("50", "40"), "sharedAccounts.expense.needPercent"],
    ["absolute", typed("x", "10"), "validation.amount.invalid"],
    ["percent", typed("x", "100"), "sharedAccounts.expense.invalidPercent"],
  ] as const)(
    "%s: names why the split is not complete (%j)",
    (mode, shares, key) => {
      const rows =
        mode === "equal"
          ? shares.map((row) => ({ ...row, included: false }))
          : shares;
      const split = evaluateSplit({
        mode,
        totalCents: 1000,
        rows,
        lang: "de",
      });

      expect(incompleteKey(mode, split)).toBe(key);

      const result = schema.safeParse(values({ mode, shares: rows }));

      expect(!result.success && result.error.issues[0]?.path).toStrictEqual([
        "shares",
      ]);
    },
  );

  it("sends cents for amounts and a dotted decimal text for percent", () => {
    const absolute = schema.safeParse(
      values({ mode: "absolute", shares: typed("6,50", "3,50") }),
    );
    const percent = schema.safeParse(
      values({ mode: "percent", shares: typed("33,33", "33,33", "33,34") }),
    );

    expect(absolute.success && absolute.data.split.participants).toStrictEqual([
      { user_id: 1, value: 650 },
      { user_id: 2, value: 350 },
    ]);
    expect(percent.success && percent.data.split.participants).toStrictEqual([
      { user_id: 1, value: "33.33" },
      { user_id: 2, value: "33.33" },
      { user_id: 3, value: "33.34" },
    ]);
  });
});

describe(expenseValuesOf, () => {
  it("reads an equal entry: who took part, no typed values", () => {
    const entry = tx("Pizza", 2, [
      [1, 1000],
      [3, 1000],
    ]);

    expect(expenseValuesOf(entry, members, "de")).toStrictEqual({
      type: "expense",
      amount_cents: "20,00",
      booked_on: "2026-10-12",
      description: "Pizza",
      category_id: 7,
      paid_by: 2,
      payment_method: "cash",
      card_id: null,
      repeat: false,
      interval: "monthly",
      end_on: "",
      mirror_account_id: "",
      mode: "equal",
      shares: [
        { userId: 1, included: true, text: "" },
        { userId: 2, included: false, text: "" },
        { userId: 3, included: true, text: "" },
      ],
    });
  });

  it("writes the typed values in the language of the UI", () => {
    const entry = {
      ...tx(null, 1, [
        [1, 650],
        [2, 350],
      ]),
      split: {
        mode: "absolute" as const,
        shares: [
          { user_id: 1, share_cents: 650, input_value: 650 },
          { user_id: 2, share_cents: 350, input_value: 350 },
        ],
      },
    };
    const english = expenseValuesOf(entry, members, "en");

    expect(english.description).toBe("");
    expect(english.amount_cents).toBe("10.00");
    expect(english.shares.map((row) => row.text)).toStrictEqual([
      "6.50",
      "3.50",
      "",
    ]);
  });
});
