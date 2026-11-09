import { matchCard } from "@/lib/receipt/matchCard";

const giro = { id: 1, card_digits: ["1234"], archived_at: null };
const cash = { id: 2, card_digits: [], archived_at: null };
const home = { sharedAccountId: 10, active: true, card_digits: ["5678"] };

describe(matchCard, () => {
  it("finds an own private account", () => {
    expect(matchCard("1234", [giro, cash], [home])).toStrictEqual({
      kind: "account",
      id: 1,
    });
  });

  it("finds an active pot", () => {
    expect(matchCard("5678", [giro, cash], [home])).toStrictEqual({
      kind: "pot",
      id: 10,
    });
  });

  it("gives null without digits", () => {
    expect(matchCard(null, [giro], [home])).toBeNull();
  });

  it("gives null when nothing matches", () => {
    expect(matchCard("9999", [giro], [home])).toBeNull();
  });

  it("gives null for two accounts with the same digits", () => {
    expect(
      matchCard("1234", [giro, { ...cash, card_digits: ["1234"] }], []),
    ).toBeNull();
  });

  it("gives null for an account and a pot with the same digits", () => {
    expect(
      matchCard("1234", [giro], [{ ...home, card_digits: ["1234"] }]),
    ).toBeNull();
  });

  it("never matches an archived account", () => {
    expect(
      matchCard("1234", [{ ...giro, archived_at: "2026-01-01T00:00:00Z" }], []),
    ).toBeNull();
  });

  it("never matches an inactive pot", () => {
    expect(matchCard("5678", [], [{ ...home, active: false }])).toBeNull();
  });

  it("ignores an archived twin", () => {
    expect(
      matchCard(
        "1234",
        [giro, { ...cash, card_digits: ["1234"], archived_at: "2026-01-01" }],
        [],
      ),
    ).toStrictEqual({ kind: "account", id: 1 });
  });
});
