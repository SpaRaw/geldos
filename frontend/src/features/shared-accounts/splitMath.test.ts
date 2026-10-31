import {
  calculateShares,
  type SplitEntry,
  type SplitMode,
} from "@/features/shared-accounts/splitMath";

function entries(...pairs: readonly [number, number][]): SplitEntry[] {
  return pairs.map(([userId, value]) => ({ userId, value }));
}

/** The shares by user id, or the failure name. */
function sharesOf(
  total: number,
  mode: SplitMode,
  list: readonly SplitEntry[],
): Record<number, number> | string {
  const result = calculateShares(total, mode, list);

  return result.ok ? Object.fromEntries(result.shares) : result.failure;
}

/** The share cents in ascending user id order, empty when the split is rejected. */
function centsOf(
  total: number,
  mode: SplitMode,
  list: readonly SplitEntry[],
): number[] {
  const result = calculateShares(total, mode, list);

  return result.ok ? [...result.shares.values()] : [];
}

describe("calculateShares (same rules as SplitCalculator)", () => {
  describe("equal", () => {
    it.each([
      [1000, [1, 2, 3], { 1: 334, 2: 333, 3: 333 }],
      [1, [1, 2, 3], { 1: 1, 2: 0, 3: 0 }],
      [9000, [1, 2, 3], { 1: 3000, 2: 3000, 3: 3000 }],
      [12345, [7], { 7: 12345 }],
      [2, [1, 2, 3, 4, 5], { 1: 1, 2: 1, 3: 0, 4: 0, 5: 0 }],
      [100, [30, 10, 20], { 10: 34, 20: 33, 30: 33 }],
    ])(
      "%i cents between %j gives the remainder cents to the lowest ids",
      (total, ids, expected) => {
        const list = ids.map((userId) => ({ userId, value: 0 }));

        expect(sharesOf(total, "equal", list)).toStrictEqual(expected);
      },
    );

    it("ignores the participants' values", () => {
      expect(
        sharesOf(1000, "equal", entries([2, 99], [1, -5], [3, 0])),
      ).toStrictEqual({ 1: 334, 2: 333, 3: 333 });
    });

    it("does not lose a cent for the largest safe total", () => {
      expect(
        centsOf(Number.MAX_SAFE_INTEGER, "equal", entries([1, 0], [2, 0])),
      ).toStrictEqual([4503599627370496, 4503599627370495]);
    });
  });

  describe("absolute", () => {
    it("returns the given amounts ordered by user id", () => {
      expect(
        sharesOf(1000, "absolute", entries([3, 200], [1, 500], [2, 300])),
      ).toStrictEqual({ 1: 500, 2: 300, 3: 200 });
    });

    it("accepts one cent for one participant", () => {
      expect(sharesOf(1, "absolute", entries([4, 1]))).toStrictEqual({ 4: 1 });
    });

    it.each([
      ["below the total", 1000, entries([1, 500], [2, 300])],
      ["above the total", 1000, entries([1, 600], [2, 500])],
      ["a single value above the total", 1000, entries([1, 1001])],
      [
        "values whose sum would not be a safe integer",
        Number.MAX_SAFE_INTEGER,
        entries([1, Number.MAX_SAFE_INTEGER], [2, Number.MAX_SAFE_INTEGER]),
      ],
    ])("rejects values %s", (_name, total, list) => {
      expect(sharesOf(total, "absolute", list)).toBe("sumMismatch");
    });
  });

  describe("percent (basis points)", () => {
    it.each([
      [
        1000,
        entries([1, 3333], [2, 3333], [3, 3334]),
        { 1: 333, 2: 333, 3: 334 },
      ],
      [100, entries([1, 3333], [2, 3333], [3, 3334]), { 1: 33, 2: 33, 3: 34 }],
      [1, entries([2, 5000], [1, 5000]), { 1: 1, 2: 0 }],
      [2, entries([1, 3333], [2, 3333], [3, 3334]), { 1: 1, 2: 0, 3: 1 }],
      [
        1000,
        entries([1, 5000], [2, 2500], [3, 2500]),
        { 1: 500, 2: 250, 3: 250 },
      ],
      [12345, entries([9, 10000]), { 9: 12345 }],
    ])(
      "%i cents: floor first, then leftover cents by largest remainder (%j)",
      (total, list, expected) => {
        expect(sharesOf(total, "percent", list)).toStrictEqual(expected);
      },
    );

    it("keeps the sum for the largest safe total without overflow", () => {
      const total = Number.MAX_SAFE_INTEGER;
      const shares = centsOf(
        total,
        "percent",
        entries([1, 3333], [2, 3333], [3, 3334]),
      );
      const floors = [3333, 3333, 3334].map((basisPoints) =>
        Number((BigInt(total) * BigInt(basisPoints)) / 10_000n),
      );

      expect(shares.reduce((sum, share) => sum + share, 0)).toBe(total);
      expect(
        shares.map((share, index) => share - (floors[index] ?? 0)),
      ).toStrictEqual([0, 0, 1]);
    });

    it.each([
      ["below 100 %", entries([1, 5000], [2, 4000])],
      ["above 100 %", entries([1, 6000], [2, 5000])],
      ["a single value above 100 %", entries([1, 10001])],
    ])("rejects shares %s", (_name, list) => {
      expect(sharesOf(1000, "percent", list)).toBe("sumMismatch");
    });
  });

  describe("invalid input", () => {
    const modes: readonly SplitMode[] = ["equal", "absolute", "percent"];

    it.each(modes)("%s: rejects a total that is not positive", (mode) => {
      expect(sharesOf(0, mode, entries([1, 10000]))).toBe("nonPositiveTotal");
      expect(sharesOf(-1, mode, entries([1, 10000]))).toBe("nonPositiveTotal");
    });

    it.each(modes)("%s: rejects no participants", (mode) => {
      expect(sharesOf(1000, mode, [])).toBe("noParticipants");
    });

    it.each(modes)("%s: rejects a repeated participant", (mode) => {
      expect(
        sharesOf(1000, mode, entries([1, 5000], [2, 2500], [1, 2500])),
      ).toBe("duplicateParticipant");
    });

    it.each(["absolute", "percent"] as const)(
      "%s: rejects a value that is not positive, before the sum",
      (mode) => {
        expect(sharesOf(1000, mode, entries([1, 0], [2, 1000]))).toBe(
          "nonPositiveValue",
        );
        expect(sharesOf(1000, mode, entries([1, -1], [2, 1001]))).toBe(
          "nonPositiveValue",
        );
      },
    );
  });
});
