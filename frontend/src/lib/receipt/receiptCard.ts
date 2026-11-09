import { foldDigits } from "@/lib/receipt/receiptText";

/**
 * Mask characters of a printed card number. OCR also reads `*` as `x` or `#`, so each counts. A mask starts at a token
 * boundary, so the end of a word does not count. Each group is bounded and consumes one character per step, so the
 * expression stays linear on long noise lines (OCR-07).
 */
const MASKED_CARD = /(?<![\p{L}\p{N}])(?:[*xX#•][ -]?){3,24}(\d{4})(?!\d)/gu;

/**
 * OCR-07: the last 4 digits of a masked card number, or `null`. An unmasked number and any other digit run give `null`:
 * only a mask tells that the digits belong to a card. Two different cards give `null`, since the scan does not guess.
 * No further digit of the number is kept.
 */
export function cardDigitsOf(lines: readonly string[]): string | null {
  const found = new Set(
    lines.flatMap((line) =>
      [...foldDigits(line).matchAll(MASKED_CARD)].map(
        ([, digits = ""]) => digits,
      ),
    ),
  );

  return found.size === 1 ? ([...found][0] ?? null) : null;
}
