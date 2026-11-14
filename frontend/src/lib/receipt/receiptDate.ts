import { foldDigits } from "@/lib/receipt/receiptText";

const ISO_DATE = /(?<!\d)(\d{4})-(\d{2})-(\d{2})(?!\d)/gu;
/** `DD.MM.YYYY` or `DD.MM.YY`; OCR adds spaces and swaps `.` for `,` (`26.  09, 26`, `26. ‚09, 26`, `02-11-2026`). */
const DOT_DATE =
  /(?<!\d)(\d{1,2})(?:\s{0,2}[.,‚-]){1,2}\s{0,2}(\d{1,2})(?:\s{0,2}[.,‚-]){1,2}\s{0,2}(\d{4}|\d{2})(?!\d)/gu;
const SLASH_DATE = /(?<!\d)(\d{1,2}) ?\/ ?(\d{1,2}) ?\/ ?(\d{4}|\d{2})(?!\d)/gu;
/** A month name, German or English: `26. September 2026`, `5 Okt 26`, `22-Jun-2026`. Not an item and price (`5 Mai 26,90`). */
const DAY_MONTH_NAME =
  /(?<![\d\p{L}])(\d{1,2})[. -]{0,2}(\p{L}{3,9})[., -]{0,3}(\d{4}|\d{2})(?![.,]?\d)/gu;
/** Month name first, as on English receipts: `Sep 26, 2026`. */
const MONTH_NAME_DAY =
  /(?<![\d\p{L}])(\p{L}{3,9})\.? (\d{1,2}),? (\d{4})(?!\d)/gu;
const MONTH_NUMBERS: Readonly<Record<string, number>> = {
  jan: 1,
  januar: 1,
  january: 1,
  feb: 2,
  februar: 2,
  february: 2,
  mar: 3,
  mär: 3,
  mrz: 3,
  march: 3,
  märz: 3,
  marz: 3,
  maerz: 3,
  apr: 4,
  april: 4,
  mai: 5,
  may: 5,
  jun: 6,
  juni: 6,
  june: 6,
  jul: 7,
  juli: 7,
  july: 7,
  aug: 8,
  august: 8,
  sep: 9,
  sept: 9,
  september: 9,
  okt: 10,
  oct: 10,
  oktober: 10,
  october: 10,
  nov: 11,
  november: 11,
  dez: 12,
  dec: 12,
  dezember: 12,
  december: 12,
};
/** A date label (`Datum`, `Date`, `Dat`); the digits after it are read even when OCR broke the separators. */
const DATE_LABEL = /\bdat\p{L}{0,2}\b/iu;
/** Columns on a receipt are separated by a wide gap; the time often follows the date in the next column. */
const COLUMN_GAP = / {3,}/u;
const DAY_MONTH_YEAR = 8;
const DAY_MONTH_SHORT_YEAR = 6;

function isoOf(year: number, month: number, day: number): string | null {
  const date = new Date(Date.UTC(year, month - 1, day));
  if (
    date.getUTCFullYear() !== year ||
    date.getUTCMonth() !== month - 1 ||
    date.getUTCDate() !== day
  ) {
    return null;
  }

  return date.toISOString().slice(0, 10);
}

function fullYear(year: string): number {
  return year.length === 2 ? 2000 + Number(year) : Number(year);
}

interface FoundDate {
  readonly index: number;
  readonly iso: string | null;
}

function isoDates(line: string): FoundDate[] {
  return [...line.matchAll(ISO_DATE)].map((match) => ({
    index: match.index,
    iso: isoOf(Number(match[1]), Number(match[2]), Number(match[3])),
  }));
}

/** Day first, unless `monthFirstAllowed` and only month first gives a valid date (`10/31/2026`). */
function dayMonthDates(
  line: string,
  pattern: RegExp,
  monthFirstAllowed: boolean,
): FoundDate[] {
  return [...line.matchAll(pattern)].map((match) => {
    const first = Number(match[1]);
    const second = Number(match[2]);
    const monthFirst = monthFirstAllowed && second > 12;

    return {
      index: match.index,
      iso: isoOf(
        fullYear(match[3] ?? ""),
        monthFirst ? first : second,
        monthFirst ? second : first,
      ),
    };
  });
}

function isoOfMonthName(
  day: string,
  month: string,
  year: string,
): string | null {
  const number = MONTH_NUMBERS[month.toLowerCase()];

  return number === undefined
    ? null
    : isoOf(fullYear(year), number, Number(day));
}

function monthNameDates(line: string): FoundDate[] {
  return [
    ...[...line.matchAll(DAY_MONTH_NAME)].map((match) => ({
      index: match.index,
      iso: isoOfMonthName(match[1] ?? "", match[2] ?? "", match[3] ?? ""),
    })),
    ...[...line.matchAll(MONTH_NAME_DAY)].map((match) => ({
      index: match.index,
      iso: isoOfMonthName(match[2] ?? "", match[1] ?? "", match[3] ?? ""),
    })),
  ];
}

/** Every valid calendar date in the line, in reading order. */
function datesIn(line: string): string[] {
  const folded = foldDigits(line);

  return [
    ...isoDates(folded),
    ...dayMonthDates(folded, DOT_DATE, false),
    ...dayMonthDates(folded, SLASH_DATE, true),
    ...monthNameDates(folded),
  ]
    .sort((a, b) => a.index - b.index)
    .flatMap(({ iso }) => (iso === null ? [] : [iso]));
}

/** The digits after a date label up to the next column, read as `DDMMYYYY`, `YYYYMMDD` or `DDMMYY`. */
function labelledDates(line: string): string[] {
  const label = DATE_LABEL.exec(line);
  if (label === null) {
    return [];
  }
  const after = foldDigits(line.slice(label.index + label[0].length))
    .replace(/^\D*/u, "")
    .split(COLUMN_GAP)[0];
  const digits = (/^[\d .,‚/-]*/u.exec(after ?? "")?.[0] ?? "").replaceAll(
    /\D/gu,
    "",
  );
  const long = digits.slice(0, DAY_MONTH_YEAR);
  const short = digits.slice(0, DAY_MONTH_SHORT_YEAR);
  const read = (year: string, month: string, day: string): string | null =>
    isoOf(fullYear(year), Number(month), Number(day));

  return [
    long.length === DAY_MONTH_YEAR
      ? read(long.slice(4), long.slice(2, 4), long.slice(0, 2))
      : null,
    long.length === DAY_MONTH_YEAR
      ? read(long.slice(0, 4), long.slice(4, 6), long.slice(6))
      : null,
    short.length === DAY_MONTH_SHORT_YEAR
      ? read(short.slice(4), short.slice(2, 4), short.slice(0, 2))
      : null,
  ].flatMap((iso) => (iso === null ? [] : [iso]));
}

/** Local calendar day as `YYYY-MM-DD`. */
function localIso(date: Date): string {
  return new Date(Date.UTC(date.getFullYear(), date.getMonth(), date.getDate()))
    .toISOString()
    .slice(0, 10);
}

/**
 * The receipt date: the first date within the last 2 years (backlog receipts), so a future date or a year misread into the past
 * (`2020` for `2026`) is skipped. Plain date patterns first; only then the digits after a `Datum` label.
 */
export function dateOf(lines: readonly string[], today: Date): string | null {
  const latest = localIso(today);
  const earliest = localIso(
    new Date(today.getFullYear() - 2, today.getMonth(), today.getDate()),
  );
  const recent = (iso: string): boolean => iso >= earliest && iso <= latest;

  return (
    lines.flatMap((line) => datesIn(line)).find(recent) ??
    lines.flatMap((line) => labelledDates(line)).find(recent) ??
    null
  );
}
