import { messageKeyFor } from "@/features/notifications/message";
import { targetFor } from "@/features/notifications/target";
import { i18n } from "@/i18n";

describe("notification messages", () => {
  it.each([
    ["transaction_open", "Neuer Eintrag ohne Zahler. Hast du bezahlt?"],
    ["transaction_claimed", "Ein Eintrag ohne Zahler wurde übernommen."],
    ["claim_released", "Ein übernommener Eintrag ist wieder ohne Zahler."],
  ])("translates the open-payer event %s (GEM-12)", (type, text) => {
    expect(i18n.t(messageKeyFor(type))).toBe(text);
  });

  it.each([
    [
      "pot_contribution",
      "Ein Mitglied hat in die Gemeinschaftskasse eingezahlt.",
    ],
    [
      "pot_payout",
      "Ein Mitglied hat sich aus der Gemeinschaftskasse ausgezahlt.",
    ],
  ])("translates the pot event %s (NOT-01)", (type, text) => {
    expect(i18n.t(messageKeyFor(type))).toBe(text);
  });

  it("leads pot events to the group page", () => {
    expect(
      targetFor("pot_contribution", {
        shared_account_id: 7,
        name: "Zuhause",
        by: "anna",
        amount_cents: 100_000,
        kind: "contribution",
      }),
    ).toBe("/shared/7");
  });
});
