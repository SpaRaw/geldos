import { amountsIn } from "@/lib/receipt/receiptText";

/** Mirrors `TransactionLimits::DESCRIPTION_MAX_LENGTH`: the merchant becomes the description. */
const MERCHANT_MAX_LENGTH = 255;
const MIN_LETTERS = 3;
/** A shop name has at least one real word; logo noise reads as short letter groups (`if THE`, `|e`). */
const MIN_WORD_LENGTH = 4;

/**
 * Chains whose name often survives OCR somewhere on the receipt (footer, web address, card slip) when the logo at
 * the top does not. Only names that are not also common words on a receipt: no `Netto` (tax), `Total`, `Real`.
 */
const KNOWN_CHAINS: readonly (readonly [name: string, pattern: RegExp])[] = [
  ["EDEKA", /\bedeka\b/u],
  ["REWE", /\brewe\b/u],
  ["ALDI", /\baldi\b/u],
  ["LIDL", /\blidl\b/u],
  ["Kaufland", /\bkaufland\b/u],
  ["PENNY", /\bpenny\b/u],
  ["NORMA", /\bnorma\b/u],
  ["Globus", /\bglobus\b/u],
  ["Marktkauf", /\bmarktkauf\b/u],
  ["tegut", /\btegut\b/u],
  ["Alnatura", /\balnatura\b/u],
  ["dm", /\bdm\b/u],
  ["Rossmann", /\brossmann\b/u],
  ["IKEA", /\bikea\b/u],
  ["OBI", /\bobi\b/u],
  ["BAUHAUS", /\bbauhaus\b/u],
  ["HORNBACH", /\bhornbach\b/u],
  ["toom", /\btoom\b/u],
  ["MediaMarkt", /\bmedia ?markt\b/u],
  ["Saturn", /\bsaturn\b/u],
  ["Tchibo", /\btchibo\b/u],
  ["Fressnapf", /\bfressnapf\b/u],
  ["Decathlon", /\bdecathlon\b/u],
  ["Deichmann", /\bdeichmann\b/u],
  ["Thalia", /\bthalia\b/u],
  ["H&M", /\bh ?& ?m\b/u],
  ["C&A", /\bc ?& ?a\b/u],
  ["Primark", /\bprimark\b/u],
  ["ARAL", /\baral\b/u],
  ["Shell", /\bshell\b/u],
  ["Esso", /\besso\b/u],
  ["McDonald's", /\bmc ?donald'?s?\b/u],
  ["Burger King", /\bburger ?king\b/u],
  ["Starbucks", /\bstarbucks\b/u],
  ["Tesco", /\btesco\b/u],
  ["Sainsbury's", /\bsainsbury'?s?\b/u],
  ["Waitrose", /\bwaitrose\b/u],
  ["Walmart", /\bwalmart\b/u],
  ["Costco", /\bcostco\b/u],
];

/** Greeting and document lines printed above the merchant name. */
const NOT_MERCHANT =
  /^(willkommen|welcome|kassenbon|kassenbeleg|kundenbeleg|beleg|bon|rechnung|quittung|receipt|invoice|tax invoice|simplified tax invoice|sales receipt)\b/u;
/** Address, contact and tax lines of the header. */
const ADDRESS =
  /\b\d{4,5}\b|str\.|stra(?:ß|ss)e|\b(?:tel|telefon|fon|fax|phone|ust|uid|vat)\b|www|https?:|@|\.(?:de|com)\b/u;

function chainIn(line: string): string | null {
  const lower = line.toLowerCase();

  return KNOWN_CHAINS.find(([, pattern]) => pattern.test(lower))?.[0] ?? null;
}

/** The shop line from the chain name on: logo noise in front of it is dropped (`X \ EDEKA` is `EDEKA`). */
function fromChainOn(name: string): string | null {
  const lower = name.toLowerCase();
  const start = KNOWN_CHAINS.map(([, pattern]) => pattern.exec(lower)).find(
    (match) => match !== null,
  )?.index;

  return start === undefined ? null : name.slice(start);
}

/** The header: the lines above the first price. The merchant is never an item line. */
function headerOf(lines: readonly string[]): readonly string[] {
  const firstPrice = lines.findIndex((line) => amountsIn(line).length > 0);

  return firstPrice === -1 ? lines : lines.slice(0, firstPrice);
}

function cleaned(line: string): string {
  return line
    .replaceAll(/\s+/gu, " ")
    .replaceAll(/^[^\p{L}\p{N}]+|[^\p{L}\p{N}.)]+$/gu, "")
    .trim();
}

function isNameLike(name: string): boolean {
  const letters = name.match(/\p{L}/gu)?.length ?? 0;
  const visible = name.replaceAll(" ", "").length;
  const longestWord = Math.max(
    0,
    ...(name.match(/\p{L}+/gu) ?? []).map((word) => word.length),
  );
  const lower = name.toLowerCase();

  return (
    letters >= MIN_LETTERS &&
    letters * 2 >= visible &&
    longestWord >= MIN_WORD_LENGTH &&
    !NOT_MERCHANT.test(lower) &&
    !ADDRESS.test(lower)
  );
}

/**
 * The merchant: the first name-like header line. When that line is logo noise, a known chain named anywhere on the
 * receipt wins (the `EDEKA` of `www.edeka.de`), since OCR often misses the logo but not the footer or card slip.
 */
export function merchantOf(lines: readonly string[]): string | null {
  const name = headerOf(lines).map(cleaned).find(isNameLike) ?? null;
  const chain =
    lines.map((line) => chainIn(line)).find((found) => found !== null) ?? null;
  const merchant = (name === null ? null : fromChainOn(name)) ?? chain ?? name;

  return merchant?.slice(0, MERCHANT_MAX_LENGTH) ?? null;
}
