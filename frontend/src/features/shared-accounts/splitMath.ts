import type { SupportedLanguage } from "@/i18n";
import { parseAmountToCents } from "@/lib/money";

// Client mirror of the backend `SplitCalculator`. Integer cents and basis points only, never floats.
//
// Rounding rule, identical in every mode: shares are rounded down to whole cents, then the cents left over
// are handed out one each, so the result is deterministic and independent of the participants' input order.
// - equal: everyone gets `total div n`. The remainder cents go to the lowest user ids.
// - absolute: the values are the shares and must sum to the total.
// - percent: values are basis points (100 % = 10000) and must sum to 10000. Share = floor(total * bp / 10000).
//   Leftover cents go to the largest fractional remainders first, ties to the lowest user id.

export const SPLIT_MODES = ["equal", "absolute", "percent"] as const;

export type SplitMode = (typeof SPLIT_MODES)[number];

export const BASIS_POINTS_TOTAL = 10_000;

/** `value` is ignored for `equal`, cents for `absolute` and basis points for `percent`. */
export interface SplitEntry {
  readonly userId: number;
  readonly value: number;
}

export type SplitFailure =
  | "nonPositiveTotal"
  | "noParticipants"
  | "duplicateParticipant"
  | "nonPositiveValue"
  | "sumMismatch";

export type SplitResult =
  | { readonly ok: true; readonly shares: ReadonlyMap<number, number> }
  | { readonly ok: false; readonly failure: SplitFailure };

type Indexed =
  | { readonly ok: true; readonly sorted: readonly SplitEntry[] }
  | { readonly ok: false; readonly failure: SplitFailure };

/** Exact integer division for non-negative safe integers (no float quotient). */
function intDiv(dividend: number, divisor: number): number {
  return (dividend - (dividend % divisor)) / divisor;
}

function byUserId(a: SplitEntry, b: SplitEntry): number {
  return a.userId - b.userId;
}

function indexEntries(
  mode: SplitMode,
  entries: readonly SplitEntry[],
): Indexed {
  if (entries.length === 0) {
    return { ok: false, failure: "noParticipants" };
  }

  const seen = new Set<number>();
  for (const entry of entries) {
    if (seen.has(entry.userId)) {
      return { ok: false, failure: "duplicateParticipant" };
    }
    if (mode !== "equal" && entry.value <= 0) {
      return { ok: false, failure: "nonPositiveValue" };
    }
    seen.add(entry.userId);
  }

  return { ok: true, sorted: entries.toSorted(byUserId) };
}

function splitEqually(
  total: number,
  sorted: readonly SplitEntry[],
): ReadonlyMap<number, number> {
  const base = intDiv(total, sorted.length);
  const remainder = total % sorted.length;

  return new Map(
    sorted.map((entry, position) => [
      entry.userId,
      position < remainder ? base + 1 : base,
    ]),
  );
}

/** Compares before adding, so the running sum never exceeds `expected` and stays a safe integer. */
function sumsTo(expected: number, values: readonly number[]): boolean {
  let sum = 0;
  for (const value of values) {
    if (value > expected - sum) {
      return false;
    }
    sum += value;
  }

  return sum === expected;
}

interface PercentRow {
  readonly userId: number;
  readonly floorCents: number;
  readonly remainder: number;
}

/** Largest remainder first, ties to the lowest user id. */
function byLargestRemainder(a: PercentRow, b: PercentRow): number {
  const byRemainder = b.remainder - a.remainder;

  return byRemainder === 0 ? a.userId - b.userId : byRemainder;
}

function splitByPercent(
  total: number,
  sorted: readonly SplitEntry[],
): ReadonlyMap<number, number> {
  const wholeUnits = intDiv(total, BASIS_POINTS_TOTAL);
  const restCents = total % BASIS_POINTS_TOTAL;
  const rows: PercentRow[] = sorted.map((entry) => ({
    userId: entry.userId,
    floorCents:
      wholeUnits * entry.value +
      intDiv(restCents * entry.value, BASIS_POINTS_TOTAL),
    remainder: (restCents * entry.value) % BASIS_POINTS_TOTAL,
  }));
  const floorSum = rows.reduce((sum, row) => sum + row.floorCents, 0);
  const leftoverCents = total - floorSum;
  const ranked = rows.toSorted(byLargestRemainder);

  return new Map(
    ranked
      .map((row, rank): [number, number] => [
        row.userId,
        row.floorCents + (rank < leftoverCents ? 1 : 0),
      ])
      .toSorted(([a], [b]) => a - b),
  );
}

/**
 * Splits `totalCents` across the entries with the backend rules. The shares always add up to the total.
 * Invalid input is reported before a sum mismatch, like the backend does.
 */
export function calculateShares(
  totalCents: number,
  mode: SplitMode,
  entries: readonly SplitEntry[],
): SplitResult {
  if (!Number.isSafeInteger(totalCents) || totalCents <= 0) {
    return { ok: false, failure: "nonPositiveTotal" };
  }

  const indexed = indexEntries(mode, entries);
  if (!indexed.ok) {
    return indexed;
  }

  const { sorted } = indexed;
  if (mode === "equal") {
    return { ok: true, shares: splitEqually(totalCents, sorted) };
  }

  const values = sorted.map((entry) => entry.value);
  const target = mode === "percent" ? BASIS_POINTS_TOTAL : totalCents;
  if (!sumsTo(target, values)) {
    return { ok: false, failure: "sumMismatch" };
  }

  return {
    ok: true,
    shares:
      mode === "percent"
        ? splitByPercent(totalCents, sorted)
        : new Map(sorted.map((entry) => [entry.userId, entry.value])),
  };
}

/** One member in the form: ticked for an equal split, or the typed amount / percent for the other modes. */
export interface SplitRow {
  readonly userId: number;
  readonly included: boolean;
  readonly text: string;
}

export interface SplitEvaluation {
  /** The members who take part (blank and zero rows left out in the absolute and percent modes). */
  readonly participants: readonly SplitEntry[];
  /** Members whose typed value is not a number. */
  readonly invalidUserIds: readonly number[];
  /** Sum of the typed values: cents (absolute) or basis points (percent). `null` for an equal split. */
  readonly sum: number | null;
  /** What the sum has to reach: the total (absolute) or 10000 (percent). `null` when not known yet. */
  readonly target: number | null;
  /** `target - sum`: above 0 is still open, below 0 is too much. `null` when there is no target. */
  readonly remaining: number | null;
  /** Share cents per member, once the split is complete and the total is known. */
  readonly shares: ReadonlyMap<number, number> | null;
  /** True when the split may be saved (the total itself is validated by the form). */
  readonly complete: boolean;
}

interface EvaluateInput {
  readonly mode: SplitMode;
  /** The typed total in cents, `null` while it is empty or invalid. */
  readonly totalCents: number | null;
  readonly rows: readonly SplitRow[];
  readonly lang: SupportedLanguage;
}

function sharesFor(
  totalCents: number | null,
  mode: SplitMode,
  participants: readonly SplitEntry[],
): ReadonlyMap<number, number> | null {
  if (totalCents === null) {
    return null;
  }
  const result = calculateShares(totalCents, mode, participants);

  return result.ok ? result.shares : null;
}

function evaluateEqual({
  mode,
  totalCents,
  rows,
}: EvaluateInput): SplitEvaluation {
  const participants = rows
    .filter((row) => row.included)
    .map((row) => ({ userId: row.userId, value: 0 }));

  return {
    participants,
    invalidUserIds: [],
    sum: null,
    target: null,
    remaining: null,
    shares: sharesFor(totalCents, mode, participants),
    complete: participants.length > 0,
  };
}

/**
 * Blank and zero rows are not involved. Percent text is read like an amount: `33,33` is 3333 basis points,
 * the same digits as 33.33 EUR is 3333 cents.
 */
function evaluateTyped({
  mode,
  totalCents,
  rows,
  lang,
}: EvaluateInput): SplitEvaluation {
  const participants: SplitEntry[] = [];
  const invalidUserIds: number[] = [];

  for (const row of rows) {
    const value =
      row.text.trim() === "" ? 0 : parseAmountToCents(row.text, lang);
    if (value === null) {
      invalidUserIds.push(row.userId);
    } else if (value > 0) {
      participants.push({ userId: row.userId, value });
    }
  }

  const sum = participants.reduce((total, entry) => total + entry.value, 0);
  const target = mode === "percent" ? BASIS_POINTS_TOTAL : totalCents;
  const remaining = target === null ? null : target - sum;
  const complete =
    invalidUserIds.length === 0 && participants.length > 0 && remaining === 0;

  return {
    participants,
    invalidUserIds,
    sum,
    target,
    remaining,
    shares: complete ? sharesFor(totalCents, mode, participants) : null,
    complete,
  };
}

/** Live state of the split section: what is open, who takes part and whether the form may be saved. */
export function evaluateSplit(input: EvaluateInput): SplitEvaluation {
  return input.mode === "equal" ? evaluateEqual(input) : evaluateTyped(input);
}

/** Basis points as a percent text in the UI language, without trailing zeros: `3333` is `33,33`, `500` is `5`. */
export function formatBasisPoints(
  basisPoints: number,
  lang: SupportedLanguage,
): string {
  const fraction = String(basisPoints % 100)
    .padStart(2, "0")
    .replace(/0+$/u, "");
  const whole = String(intDiv(basisPoints, 100));

  return fraction === ""
    ? whole
    : `${whole}${lang === "de" ? "," : "."}${fraction}`;
}

/** The API's percent text (a decimal with a dot and two digits): `3333` is `33.33`. */
export function basisPointsToPercentText(basisPoints: number): string {
  const fraction = String(basisPoints % 100).padStart(2, "0");

  return `${String(intDiv(basisPoints, 100))}.${fraction}`;
}
