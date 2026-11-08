import {
  amountsIn,
  hasWord,
  lastAmountIn,
  withoutAmounts,
  wordsOf,
} from "@/lib/receipt/receiptText";

/** How strongly a line names the total, lower is stronger: amount to pay, sum, amount, card payment. */
type Tier = number;
const DUE: Tier = 0;
const SUM: Tier = 1;
const AMOUNT: Tier = 2;
const PAYMENT: Tier = 3;

/** Keywords per tier, German and English (OCR decision 2026-11-04). Matched per word, one typo allowed. */
const DUE_WORDS = [
  "zahlbetrag",
  "gesamtbetrag",
  "endbetrag",
  "endsumme",
  "rechnungsbetrag",
  "payable",
  "due",
];
const SUM_WORDS = ["summe", "gesamt", "total", "sum"];
const AMOUNT_WORDS = ["betrag", "amount"];
/** The card slip repeats the total; an item that merely contains "karte" is not a payment word. */
const PAYMENT_WORDS = [
  "kartenzahlung",
  "girocard",
  "mastercard",
  "maestro",
  "kreditkarte",
  "visa",
  "karte",
  "card",
  "debit",
  "credit",
  "ec",
  "amex",
  "paypal",
  "bezahlt",
  "paid",
];

/**
 * Lines with a sum that is not the total: subtotal, tax, tax summary rows (they name a percentage), cash handed over
 * and change. The longer words are also matched per word with one typo allowed (`LHANGE DUE`, `Zwischensumrne`).
 */
const NOT_TOTAL =
  /zwischen|zw\.?-?\s?summe|sub\s?total|netto|mwst|\bust\b|\bgst\b|steuer|\btax|\bvat\b|r[üu]ckgeld|change|gegeben|geg\.|cash|\bbar\b|bargeld|rabatt|discount|\d\s?%/u;
const NOT_TOTAL_WORDS = [
  "zwischensumme",
  "subtotal",
  "netto",
  "steuer",
  "rückgeld",
  "ruckgeld",
  "gegeben",
  "change",
];
/** The sum with tax in it is the total: `Gesamtbetrag inkl. MwSt`, `Inclusive of GST`, `inkl. 19 % USt`. */
const TAX_INCLUDED =
  /\b(?:inkl|incl|inklusive|inclusive)\b\.?\s*(?:of\s+)?(?:\d+\s?%\s*)?(?:mwst|ust|gst|vat|tax|steuer)/u;

/** A currency on a line with nothing else but an amount marks a payment line, e.g. `EUR 24,87` on a card slip. */
const CURRENCY = /eur|€|\$|£/u;

function isNotTotal(line: string): boolean {
  const lower = line.toLowerCase();
  if (TAX_INCLUDED.test(lower)) {
    return false;
  }
  const words = wordsOf(line);

  return (
    NOT_TOTAL.test(lower) ||
    NOT_TOTAL_WORDS.some((word) => hasWord(words, word))
  );
}

interface Candidate {
  readonly cents: number;
  readonly tier: Tier;
}

function tierOf(words: readonly string[]): Tier | null {
  if (
    DUE_WORDS.some((word) => hasWord(words, word)) ||
    (words.includes("zu") && hasWord(words, "zahlen"))
  ) {
    return DUE;
  }
  if (SUM_WORDS.some((word) => hasWord(words, word))) {
    return SUM;
  }
  if (AMOUNT_WORDS.some((word) => hasWord(words, word))) {
    return AMOUNT;
  }

  return PAYMENT_WORDS.some((word) => words.includes(word)) ? PAYMENT : null;
}

function isAmountOnly(line: string): boolean {
  // Remove the amount and the currency, then nothing readable may be left. Checked this way, not by one pattern
  // over the whole line, so a long line of OCR noise is read in linear time.
  const rest = withoutAmounts(line).toLowerCase().replaceAll("eur", "");

  return amountsIn(line).length === 1 && !/[\p{L}\d]/u.test(rest);
}

/** The amount a total line names, from the line itself or from an amount-only line right below it. */
function amountFor(
  lines: readonly string[],
  index: number,
): { readonly cents: number; readonly at: number } | null {
  const own = lastAmountIn(lines[index] ?? "");
  if (own !== null) {
    return { cents: own, at: index };
  }
  const below = lines[index + 1] ?? "";
  const cents = isAmountOnly(below) ? lastAmountIn(below) : null;

  return cents === null ? null : { cents, at: index + 1 };
}

/** One candidate per printed amount (a line can be read as its own label's amount and as the one above's). */
function candidatesOf(lines: readonly string[]): Map<number, Candidate> {
  const candidates = new Map<number, Candidate>();
  const add = (at: number, candidate: Candidate): void => {
    const known = candidates.get(at);
    if (known === undefined || candidate.tier < known.tier) {
      candidates.set(at, candidate);
    }
  };

  for (const [index, line] of lines.entries()) {
    if (isNotTotal(line)) {
      continue;
    }
    const tier =
      tierOf(wordsOf(line)) ??
      (CURRENCY.test(line.toLowerCase()) && isAmountOnly(line)
        ? PAYMENT
        : null);
    const amount = tier === null ? null : amountFor(lines, index);
    if (tier !== null && amount !== null) {
      add(amount.at, { cents: amount.cents, tier });
    }
  }

  return candidates;
}

/** The amount most total and payment lines agree on; on a tie the strongest keyword wins. */
function vote(candidates: Iterable<Candidate>): number | null {
  const votes = new Map<number, { count: number; tier: Tier }>();
  for (const { cents, tier } of candidates) {
    const known = votes.get(cents);
    votes.set(cents, {
      count: (known?.count ?? 0) + 1,
      tier: Math.min(known?.tier ?? tier, tier),
    });
  }
  const ranked = [...votes.entries()].sort(([, a], [, b]) =>
    a.count === b.count ? a.tier - b.tier : b.count - a.count,
  );

  return ranked[0]?.[0] ?? null;
}

/** Without any total line the largest amount is the best guess; cash handed over and change are left out. */
function largestAmount(lines: readonly string[]): number | null {
  const amounts = lines
    .filter((line) => !isNotTotal(line))
    .flatMap((line) => amountsIn(line));

  return amounts.length === 0 ? null : Math.max(...amounts);
}

/**
 * The total of the receipt: total, amount-due and card payment lines vote, so one misread line does not win
 * (`SUMME 24,81`, then `Visa 24,87` and `EUR 24,87`). Without such lines, the largest amount.
 */
export function totalOf(lines: readonly string[]): number | null {
  return vote(candidatesOf(lines).values()) ?? largestAmount(lines);
}
