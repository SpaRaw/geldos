import { messageKeyFor } from "@/features/notifications/message";
import { i18n } from "@/i18n";

describe("notification messages", () => {
  it.each([
    ["transaction_open", "Neuer Eintrag ohne Zahler. Hast du bezahlt?"],
    ["transaction_claimed", "Ein Eintrag ohne Zahler wurde übernommen."],
    ["claim_released", "Ein übernommener Eintrag ist wieder ohne Zahler."],
  ])("translates the open-payer event %s (GEM-12)", (type, text) => {
    expect(i18n.t(messageKeyFor(type))).toBe(text);
  });
});
