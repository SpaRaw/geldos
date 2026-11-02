import {
  currentMonthKey,
  freePercent,
  monthLabel,
  monthName,
  perDayCents,
  remainingDays,
  shiftMonth,
} from "@/features/dashboard/month";

describe(currentMonthKey, () => {
  it("uses the calendar of Europe/Berlin, not of UTC", () => {
    // 23:30 UTC on the 31st is already 00:30 on the 1st in Berlin (CET).
    expect(currentMonthKey(new Date("2026-10-31T23:30:00Z"))).toBe("2026-11");
    expect(currentMonthKey(new Date("2026-10-31T22:30:00Z"))).toBe("2026-10");
  });
});

describe(shiftMonth, () => {
  it.each([
    ["2026-10", 1, "2026-11"],
    ["2026-10", -1, "2026-09"],
    ["2026-12", 1, "2027-01"],
    ["2026-01", -1, "2025-12"],
  ])("moves %s by %i to %s", (key, delta, expected) => {
    expect(shiftMonth(key, delta)).toBe(expected);
  });
});

describe(remainingDays, () => {
  it("counts today and the rest of the current month", () => {
    expect(remainingDays("2026-10", new Date("2026-10-28T10:00:00Z"))).toBe(4);
    expect(remainingDays("2026-10", new Date("2026-10-31T10:00:00Z"))).toBe(1);
    expect(remainingDays("2026-10", new Date("2026-10-01T10:00:00Z"))).toBe(31);
  });

  it("knows the length of February in a leap year", () => {
    expect(remainingDays("2028-02", new Date("2028-02-01T10:00:00Z"))).toBe(29);
  });

  it("is null for any other month", () => {
    const now = new Date("2026-10-28T10:00:00Z");

    expect(remainingDays("2026-09", now)).toBeNull();
    expect(remainingDays("2026-11", now)).toBeNull();
  });
});

describe(freePercent, () => {
  it.each([
    [50000, 200000, 25],
    [200000, 300000, 67],
    [100000, 300000, 33],
    [199999, 200000, 100],
    [1, 300, 0],
    [200000, 200000, 100],
    [300000, 200000, 100],
    [0, 200000, 0],
    [-5000, 200000, 0],
    [5000, 0, 0],
    [0, 0, 0],
    [-5000, 0, 0],
  ])("free %i of income %i is %i %%", (free, income, expected) => {
    expect(freePercent(free, income)).toBe(expected);
  });
});

describe(perDayCents, () => {
  it("divides in whole cents and rounds down", () => {
    expect(perDayCents(10000, 4)).toBe(2500);
    expect(perDayCents(10001, 4)).toBe(2500);
    expect(perDayCents(10003, 4)).toBe(2500);
    expect(perDayCents(10000, 3)).toBe(3333);
    expect(perDayCents(1, 4)).toBe(0);
  });
});

describe(monthLabel, () => {
  it("names month and year in the UI language", () => {
    expect(monthLabel("2026-10", "de")).toBe("Oktober 2026");
    expect(monthLabel("2026-10", "en")).toBe("October 2026");
    expect(monthLabel("2026-01", "de")).toBe("Januar 2026");
  });

  it("names only the month for the card kicker", () => {
    expect(monthName("2026-10", "de")).toBe("Oktober");
    expect(monthName("2026-10", "en")).toBe("October");
  });
});
