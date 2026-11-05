/**
 * Shared helpers for reading OCR text of a receipt. Tesseract output of a phone photo is noisy: letters read as
 * digits and back, spaces inside numbers, keywords off by one character. These helpers absorb that noise.
 */

/** Mirrors the backend amount limit, so a misread number never fills the form with an amount it rejects. */
const MAX_CENTS = 99_999_999;
/** Keywords this long may be off by one character; shorter ones must match exactly. */
const FUZZY_MIN_LENGTH = 5;

/**
 * An amount with two decimals, `1.234,56` or `1,234.56`, never part of a longer number, a date or a percentage.
 * OCR often puts a space next to the decimal separator (`24, 87`), so one space on either side is allowed.
 */
const AMOUNT =
  /(?<![\d.,])(\d{1,3}(?:[.,']\d{3})+|\d+) ?[.,] ?(\d{2})(?![.,]?\d| ?%)/gu;

/** Letter-like characters OCR reads in place of a digit, when they touch a digit. */
const LETTER_AS_ZERO = /(?<=\d)[Oo]|[Oo](?=\d)/gu;
const LETTER_AS_ONE = /(?<=\d)[Il|]|[Il|](?=\d)/gu;

/** Digits OCR reads in place of a letter inside a word. */
const DIGIT_AS_LETTER: Readonly<Record<string, string>> = {
  "0": "o",
  "1": "l",
  "5": "s",
  "8": "b",
};

/** Non-empty lines with runs of spaces kept: a wide gap separates columns. */
export function linesOf(text: string): string[] {
  return text
    .split(/\r?\n/u)
    .map((line) => line.replaceAll("\t", " ").trim())
    .filter((line) => line !== "");
}

/** Turns `O` and `l` that touch a digit into `0` and `1`, so `1O,3O` reads as `10,30`. For numbers only. */
export function foldDigits(line: string): string {
  return line.replaceAll(LETTER_AS_ZERO, "0").replaceAll(LETTER_AS_ONE, "1");
}

/** Every amount in the line in cents, in reading order. Zero and out-of-range amounts are left out. */
export function amountsIn(line: string): number[] {
  return [...foldDigits(line).matchAll(AMOUNT)]
    .map(
      ([, whole = "", cents = ""]) =>
        Number(whole.replaceAll(/[.,']/gu, "")) * 100 + Number(cents),
    )
    .filter((cents) => cents > 0 && cents <= MAX_CENTS);
}

/** The line with its amounts cut out. */
export function withoutAmounts(line: string): string {
  return foldDigits(line).replaceAll(AMOUNT, " ");
}

/** The last amount of the line: on a receipt the price stands at the right. */
export function lastAmountIn(line: string): number | null {
  return amountsIn(line).at(-1) ?? null;
}

/** The lowercase words of a line, digits inside words read as letters (`5UMME` is `summe`, `Surnme` is `summe`). */
export function wordsOf(line: string): string[] {
  return (line.toLowerCase().match(/[\p{L}\d]+/gu) ?? [])
    .filter((word) => /\p{L}/u.test(word))
    .map((word) =>
      word
        .replaceAll(/\d/gu, (digit) => DIGIT_AS_LETTER[digit] ?? digit)
        .replaceAll("rn", "m"),
    );
}

/** Levenshtein distance, stopped early: only "0, 1 or more" matters here. */
function withinOneEdit(word: string, keyword: string): boolean {
  if (Math.abs(word.length - keyword.length) > 1) {
    return false;
  }
  let edits = 0;
  let i = 0;
  let j = 0;
  while (i < word.length && j < keyword.length && edits <= 1) {
    if (word[i] === keyword[j]) {
      i += 1;
      j += 1;
    } else {
      edits += 1;
      i += word.length >= keyword.length ? 1 : 0;
      j += keyword.length >= word.length ? 1 : 0;
    }
  }

  return edits + (word.length - i) + (keyword.length - j) <= 1;
}

/** Whether one of the words is the keyword, allowing one wrong character in longer keywords. */
export function hasWord(words: readonly string[], keyword: string): boolean {
  return words.some(
    (word) =>
      word === keyword ||
      (keyword.length >= FUZZY_MIN_LENGTH && withinOneEdit(word, keyword)),
  );
}
