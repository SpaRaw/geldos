import { groupCardsSchema } from "@/features/shared-accounts/schemas";

describe("group cards schema", () => {
  it("accepts an empty set and keeps leading zeros", () => {
    expect(groupCardsSchema.safeParse({ cards: [] }).success).toBe(true);
    expect(
      groupCardsSchema.parse({ cards: [{ digits: "0042", holder_id: 2 }] }),
    ).toStrictEqual({ cards: [{ digits: "0042", holder_id: 2 }] });
  });

  it("rejects digits that are not four digits", () => {
    expect(
      groupCardsSchema.safeParse({ cards: [{ digits: "12a4", holder_id: 1 }] })
        .success,
    ).toBe(false);
  });

  it("rejects duplicate digits", () => {
    expect(
      groupCardsSchema.safeParse({
        cards: [
          { digits: "1234", holder_id: 1 },
          { digits: "1234", holder_id: 2 },
        ],
      }).success,
    ).toBe(false);
  });

  it("accepts 10 cards and rejects 11", () => {
    const cards = (count: number): { digits: string; holder_id: number }[] =>
      Array.from({ length: count }, (_, i) => ({
        digits: String(i).padStart(4, "0"),
        holder_id: 1,
      }));

    expect(groupCardsSchema.safeParse({ cards: cards(10) }).success).toBe(true);
    expect(groupCardsSchema.safeParse({ cards: cards(11) }).success).toBe(
      false,
    );
  });
});
