import {
  basisPointsToPercentText,
  evaluateSplit,
  formatBasisPoints,
  type SplitMode,
  type SplitRow,
} from "@/features/shared-accounts/splitMath";

function rows(
  ...list: readonly [number, boolean, string][]
): readonly SplitRow[] {
  return list.map(([userId, included, text]) => ({ userId, included, text }));
}

const everyone = rows([1, true, ""], [2, true, ""], [3, true, ""]);

/** Typed values are read in German unless the test says otherwise. */
function evaluate(
  mode: SplitMode,
  totalCents: number | null,
  list: readonly SplitRow[],
): ReturnType<typeof evaluateSplit> {
  return evaluateSplit({ mode, totalCents, rows: list, lang: "de" });
}

describe(evaluateSplit, () => {
  describe("equal", () => {
    it("is complete with one participant and shares everything with them", () => {
      const result = evaluate(
        "equal",
        1000,
        rows([1, false, ""], [2, true, ""], [3, false, ""]),
      );

      expect(result.complete).toBe(true);
      expect(result.remaining).toBeNull();
      expect(result.shares?.get(2)).toBe(1000);
    });

    it("is incomplete without a participant", () => {
      const result = evaluate(
        "equal",
        1000,
        rows([1, false, ""], [2, false, ""]),
      );

      expect(result.complete).toBe(false);
      expect(result.shares).toBeNull();
    });

    it("is complete before the amount is known, without shares", () => {
      const result = evaluate("equal", null, everyone);

      expect(result.complete).toBe(true);
      expect(result.shares).toBeNull();
    });
  });

  describe("absolute", () => {
    it("reports the cents still open", () => {
      const result = evaluate(
        "absolute",
        1000,
        rows([1, true, "4,00"], [2, true, "3"], [3, true, ""]),
      );

      expect(result).toMatchObject({
        complete: false,
        sum: 700,
        target: 1000,
        remaining: 300,
      });
    });

    it("reports an overshoot as a negative remainder", () => {
      const result = evaluate(
        "absolute",
        1000,
        rows([1, true, "6"], [2, true, "5"]),
      );

      expect(result.remaining).toBe(-100);
      expect(result.complete).toBe(false);
    });

    it("is complete when the amounts add up and leaves blank and zero rows out", () => {
      const result = evaluate(
        "absolute",
        1000,
        rows([1, true, "7"], [2, true, "3,00"], [3, true, "0"]),
      );

      expect(result.complete).toBe(true);
      expect(result.participants).toStrictEqual([
        { userId: 1, value: 700 },
        { userId: 2, value: 300 },
      ]);
      expect(Object.fromEntries(result.shares ?? [])).toStrictEqual({
        1: 700,
        2: 300,
      });
    });

    it("has no target before the amount is known", () => {
      const result = evaluate(
        "absolute",
        null,
        rows([1, true, "5"], [2, true, ""]),
      );

      expect(result).toMatchObject({
        complete: false,
        target: null,
        remaining: null,
      });
    });

    it("reads the typed values in the UI language", () => {
      const result = evaluateSplit({
        mode: "absolute",
        totalCents: 1050,
        rows: rows([1, true, "5.25"], [2, true, "5.25"]),
        lang: "en",
      });

      expect(result.complete).toBe(true);
    });
  });

  describe("percent", () => {
    it("counts shares in basis points against 100 %", () => {
      const result = evaluate(
        "percent",
        1000,
        rows([1, true, "50"], [2, true, "45"], [3, true, ""]),
      );

      expect(result).toMatchObject({
        complete: false,
        sum: 9500,
        target: 10000,
        remaining: 500,
      });
    });

    it("is complete at 100 % with fractions, even before the amount is known", () => {
      const result = evaluate(
        "percent",
        null,
        rows([1, true, "33,33"], [2, true, "33,33"], [3, true, "33,34"]),
      );

      expect(result.complete).toBe(true);
      expect(result.shares).toBeNull();
    });

    it("computes the shares with the calculator rules", () => {
      const result = evaluate(
        "percent",
        100,
        rows([1, true, "33,33"], [2, true, "33,33"], [3, true, "33,34"]),
      );

      expect(Object.fromEntries(result.shares ?? [])).toStrictEqual({
        1: 33,
        2: 33,
        3: 34,
      });
    });

    it("is incomplete when nobody has a value", () => {
      const result = evaluate(
        "percent",
        1000,
        rows([1, true, ""], [2, true, ""]),
      );

      expect(result.complete).toBe(false);
    });
  });

  it("flags unreadable values and stays incomplete", () => {
    const result = evaluate(
      "absolute",
      1000,
      rows([1, true, "abc"], [2, true, "10"]),
    );

    expect(result.invalidUserIds).toStrictEqual([1]);
    expect(result.complete).toBe(false);
  });
});

describe("basis points text", () => {
  it.each([
    [500, "de", "5"],
    [3333, "de", "33,33"],
    [3333, "en", "33.33"],
    [1250, "de", "12,5"],
    [5, "de", "0,05"],
    [10000, "en", "100"],
    [0, "de", "0"],
  ] as const)("formats %i in %s as %s", (basisPoints, lang, expected) => {
    expect(formatBasisPoints(basisPoints, lang)).toBe(expected);
  });

  it("writes the API percent text with a dot and no float", () => {
    expect(basisPointsToPercentText(3333)).toBe("33.33");
    expect(basisPointsToPercentText(10000)).toBe("100.00");
    expect(basisPointsToPercentText(5)).toBe("0.05");
  });
});
