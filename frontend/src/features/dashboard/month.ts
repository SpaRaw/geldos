import type { SupportedLanguage } from "@/i18n";

// Months travel as `YYYY-MM` (the `month` parameter of `GET /api/v1/dashboard`). Money stays integer cents.

const TIME_ZONE = "Europe/Berlin";
const YEAR_DIGITS = 4;
const MONTH_DIGITS = 2;
const MONTHS_PER_YEAR = 12;
const PERCENT = 100;

const berlinDay = new Intl.DateTimeFormat("en-CA", {
  timeZone: TIME_ZONE,
  year: "numeric",
  month: "2-digit",
  day: "2-digit",
});

interface CalendarDay {
  readonly year: number;
  readonly month: number;
  readonly day: number;
}

function partOf(
  parts: readonly Intl.DateTimeFormatPart[],
  type: "year" | "month" | "day",
): number {
  const found = parts.find((part) => part.type === type);
  if (found === undefined) {
    throw new RangeError(`Date has no ${type} part.`);
  }

  return Number(found.value);
}

/** The calendar day of `now` in Europe/Berlin, whatever the time zone of the device is. */
function berlinToday(now: Date): CalendarDay {
  const parts = berlinDay.formatToParts(now);

  return {
    year: partOf(parts, "year"),
    month: partOf(parts, "month"),
    day: partOf(parts, "day"),
  };
}

function toKey(year: number, month: number): string {
  return `${String(year).padStart(YEAR_DIGITS, "0")}-${String(month).padStart(MONTH_DIGITS, "0")}`;
}

function parseKey(key: string): { year: number; month: number } {
  const [year, month] = key.split("-");

  return { year: Number(year), month: Number(month) };
}

/** `YYYY-MM` of the current month in Europe/Berlin. */
export function currentMonthKey(now: Date): string {
  const today = berlinToday(now);

  return toKey(today.year, today.month);
}

/** `key` moved by `delta` months. */
export function shiftMonth(key: string, delta: number): string {
  const { year, month } = parseKey(key);
  // Months counted from year 0 so that the year carry is plain integer arithmetic.
  const index = year * MONTHS_PER_YEAR + (month - 1) + delta;
  const moved = index % MONTHS_PER_YEAR;

  return toKey((index - moved) / MONTHS_PER_YEAR, moved + 1);
}

/** Days left in `key` including today, or `null` when `key` is not the current month in Europe/Berlin. */
export function remainingDays(key: string, now: Date): number | null {
  const today = berlinToday(now);
  if (toKey(today.year, today.month) !== key) {
    return null;
  }

  // Day 0 of the next month is the last day of this one.
  const lastDay = new Date(Date.UTC(today.year, today.month, 0)).getUTCDate();

  return lastDay - today.day + 1;
}

/** Share of the income that is still free, as a whole percent (rounded to the nearest) clamped to 0..100. */
export function freePercent(freeCents: number, incomeCents: number): number {
  if (incomeCents <= 0 || freeCents <= 0) {
    return 0;
  }
  if (freeCents >= incomeCents) {
    return PERCENT;
  }

  return Math.round((freeCents * PERCENT) / incomeCents);
}

/** `freeCents` split over `days` (at least 1) in whole cents, rounded down. For positive `freeCents`. */
export function perDayCents(freeCents: number, days: number): number {
  // `freeCents - rest` is a multiple of `days`, so this division is exact.
  return (freeCents - (freeCents % days)) / days;
}

function formatMonth(
  key: string,
  lang: SupportedLanguage,
  options: Intl.DateTimeFormatOptions,
): string {
  const { year, month } = parseKey(key);

  return new Intl.DateTimeFormat(lang, { ...options, timeZone: "UTC" }).format(
    new Date(Date.UTC(year, month - 1, 1)),
  );
}

/** "Oktober 2026" / "October 2026". */
export function monthLabel(key: string, lang: SupportedLanguage): string {
  return formatMonth(key, lang, { month: "long", year: "numeric" });
}

/** "Oktober" / "October". */
export function monthName(key: string, lang: SupportedLanguage): string {
  return formatMonth(key, lang, { month: "long" });
}
