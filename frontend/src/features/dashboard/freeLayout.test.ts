import { freeLayout } from "@/features/dashboard/freeLayout";

describe("freeLayout breakdown", () => {
  it("keeps one row per figure below 400 px so Mio amounts fit", () => {
    expect(freeLayout.breakdown).toContain("min-[400px]:grid-cols-3");
    expect(freeLayout.breakdown).not.toContain("min-[360px]");
    expect(freeLayout.breakdownItem).toContain("min-[400px]:flex-col");
    expect(freeLayout.breakdownItem).not.toContain("min-[360px]");
  });
});
