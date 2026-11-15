import * as potApi from "@/features/shared-accounts/potApi";
import * as potQueries from "@/features/shared-accounts/potQueries";

describe("removed pot API (GEM-23)", () => {
  it("exports no pot, month or card-digits function", () => {
    const names = [...Object.keys(potApi), ...Object.keys(potQueries)];

    for (const removed of [
      "fetchPot",
      "activatePot",
      "deactivatePot",
      "replacePotCardDigits",
      "fetchPotMonth",
      "usePot",
    ]) {
      expect(names).not.toContain(removed);
    }
  });
});
