import { periodRange } from "@/features/dashboard/period";

const now = new Date("2026-11-15T10:00:00Z");

describe(periodRange, () => {
  it("covers the current month up to its last day", () => {
    expect(periodRange("month", now)).toStrictEqual({
      from: "2026-11-01",
      to: "2026-11-30",
    });
  });

  it("covers the whole previous month", () => {
    expect(periodRange("lastMonth", now)).toStrictEqual({
      from: "2026-10-01",
      to: "2026-10-31",
    });
  });

  it("handles the year carry and leap februaries", () => {
    expect(
      periodRange("lastMonth", new Date("2028-03-10T10:00:00Z")),
    ).toStrictEqual({
      from: "2028-02-01",
      to: "2028-02-29",
    });
    expect(
      periodRange("lastMonth", new Date("2027-01-10T10:00:00Z")),
    ).toStrictEqual({
      from: "2026-12-01",
      to: "2026-12-31",
    });
  });

  it("runs from 1 January to today for the year", () => {
    expect(periodRange("year", now)).toStrictEqual({
      from: "2026-01-01",
      to: "2026-11-15",
    });
  });

  it("uses the Berlin calendar day", () => {
    expect(periodRange("year", new Date("2026-12-31T23:30:00Z"))).toStrictEqual(
      {
        from: "2027-01-01",
        to: "2027-01-01",
      },
    );
  });
});
