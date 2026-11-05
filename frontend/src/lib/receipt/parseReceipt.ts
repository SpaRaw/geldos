/** What OCR-03 reads from a receipt. `null` means the value was not recognized and the user fills it in (OCR-04). */
export interface ReceiptFields {
  readonly merchant: string | null;
  readonly totalCents: number | null;
  /** `YYYY-MM-DD`. */
  readonly bookedOn: string | null;
}

/** Mirrors `TransactionLimits::DESCRIPTION_MAX_LENGTH`: the merchant becomes the description. */
const MERCHANT_MAX_LENGTH = 255;
/** Mirrors the backend amount limit, so a misread number never fills the form with an amount it rejects. */
const MAX_CENTS = 99_999_999;
const MIN_YEAR = 2000;
const MIN_LETTERS = 3;

/**
 * Total lines by priority: what is left to pay beats a plain sum. German and English receipts (OCR decision
 * 2026-11-04). Lines with subtotal, tax or cash words are never the total.
 */
const TOTAL_KEYWORDS: readonly RegExp[] = [
  /zu zahlen|zahlbetrag|gesamtbetrag|amount due|total due|balance due/u,
  /summe|gesamt|total/u,
  /betrag|amount/u,
];
const NOT_TOTAL =
  /zwischen|sub\s?total|netto|mwst|steuer|tax|vat|rückgeld|change|gegeben|cash|bar\b/u;

/** An amount with two decimals, `1.234,56` or `1,234.56`, never part of a longer number, a date or a percentage. */
const AMOUNT =
  /(?<![\d.,])(\d{1,3}(?:[.,']\d{3})+|\d+)[.,](\d{2})(?![.,]?\d|\s?%)/gu;

const ISO_DATE = /(?<!\d)(\d{4})-(\d{2})-(\d{2})(?!\d)/gu;
const DOT_DATE = /(?<!\d)(\d{1,2})\.(\d{1,2})\.(\d{4}|\d{2})(?!\d)/gu;
const SLASH_DATE = /(?<!\d)(\d{1,2})\/(\d{1,2})\/(\d{4}|\d{2})(?!\d)/gu;

/** Greeting and document lines printed above the merchant name. */
const NOT_MERCHANT =
  /^(willkommen|welcome|kassenbon|kassenbeleg|kundenbeleg|beleg|bon|rechnung|quittung|receipt|invoice|sales receipt)\b/u;

function linesOf(text: string): string[] {
  return text
    .split(/\r?\n/u)
    .map((line) => line.replaceAll(/\s+/gu, " ").trim())
    .filter((line) => line !== "");
}

function letterCount(text: string): number {
  return text.match(/\p{L}/gu)?.length ?? 0;
}

function merchantOf(lines: readonly string[]): string | null {
  for (const line of lines) {
    const name = line
      .replaceAll(/^[^\p{L}\p{N}]+|[^\p{L}\p{N}.)]+$/gu, "")
      .trim();
    const letters = letterCount(name);
    const visible = name.replaceAll(" ", "").length;

    if (
      letters >= MIN_LETTERS &&
      letters * 2 >= visible &&
      !NOT_MERCHANT.test(name.toLowerCase())
    ) {
      return name.slice(0, MERCHANT_MAX_LENGTH);
    }
  }

  return null;
}

function lastAmountIn(line: string): number | null {
  const amounts = [...line.matchAll(AMOUNT)].map(
    ([, whole = "", cents = ""]) =>
      Number(whole.replaceAll(/[.,']/gu, "")) * 100 + Number(cents),
  );
  const cents = amounts.at(-1);

  return cents === undefined || cents <= 0 || cents > MAX_CENTS ? null : cents;
}

function totalOf(lines: readonly string[]): number | null {
  for (const keyword of TOTAL_KEYWORDS) {
    for (const [index, line] of lines.entries()) {
      const lower = line.toLowerCase();
      if (!keyword.test(lower) || NOT_TOTAL.test(lower)) {
        continue;
      }
      // Some receipts print the amount on the line below its label.
      const cents = lastAmountIn(line) ?? lastAmountIn(lines[index + 1] ?? "");
      if (cents !== null) {
        return cents;
      }
    }
  }

  return null;
}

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

function isoDates(text: string): FoundDate[] {
  return [...text.matchAll(ISO_DATE)].map((match) => ({
    index: match.index,
    iso: isoOf(Number(match[1]), Number(match[2]), Number(match[3])),
  }));
}

/** Day first, unless `monthFirstAllowed` and only month first gives a valid date (`10/31/2026`). */
function dayMonthDates(
  text: string,
  pattern: RegExp,
  monthFirstAllowed: boolean,
): FoundDate[] {
  return [...text.matchAll(pattern)].map((match) => {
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

/** Every valid calendar date in the text, in reading order. */
function datesIn(text: string): string[] {
  return [
    ...isoDates(text),
    ...dayMonthDates(text, DOT_DATE, false),
    ...dayMonthDates(text, SLASH_DATE, true),
  ]
    .sort((a, b) => a.index - b.index)
    .flatMap(({ iso }) => (iso === null ? [] : [iso]));
}

function dateOf(text: string, today: Date): string | null {
  const latest = isoOf(
    today.getFullYear(),
    today.getMonth() + 1,
    today.getDate(),
  );

  return (
    datesIn(text).find(
      (iso) =>
        Number(iso.slice(0, 4)) >= MIN_YEAR && latest !== null && iso <= latest,
    ) ?? null
  );
}

/**
 * Reads merchant (first name-like line), total (by keyword) and date (first valid past date) from OCR text.
 * Pure heuristics, so the user always checks the result before saving (OCR-04).
 */
export function parseReceipt(text: string, today: Date): ReceiptFields {
  const lines = linesOf(text);

  return {
    merchant: merchantOf(lines),
    totalCents: totalOf(lines),
    bookedOn: dateOf(text, today),
  };
}
