import { dateOf } from "@/lib/receipt/receiptDate";

const today = new Date(2026, 10, 4);

describe(dateOf, () => {
  it.each([
    ["23 months back", "04.12.2024", "2024-12-04"],
    ["exactly 2 years back", "04.11.2024", "2024-11-04"],
    ["today", "04.11.2026", "2026-11-04"],
  ])("reads %s", (_name, line, iso) => {
    expect(dateOf([line], today)).toBe(iso);
  });

  it.each([
    ["2 years and 1 day back", "03.11.2024"],
    ["tomorrow", "05.11.2026"],
  ])("skips %s", (_name, line) => {
    expect(dateOf([line], today)).toBeNull();
  });

  it("reads a 2-year-old date on 29 February", () => {
    const leapDay = new Date(2028, 1, 29);

    expect(dateOf(["01.03.2026"], leapDay)).toBe("2026-03-01");
    expect(dateOf(["28.02.2026"], leapDay)).toBeNull();
  });
});
