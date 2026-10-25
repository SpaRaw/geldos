import type { ParseKeys } from "i18next";
import { z } from "zod";

import type { SupportedLanguage } from "@/i18n";

// Amounts are EUR only and travel as integer cents (`*_cents` in the API). Never convert them to floats.

const formatters: Record<SupportedLanguage, Intl.NumberFormat> = {
  de: new Intl.NumberFormat("de-DE", { style: "currency", currency: "EUR" }),
  en: new Intl.NumberFormat("en-IE", { style: "currency", currency: "EUR" }),
};

// Group separator of each UI language, as the formatters above print it (`1.234,56 €` / `€1,234.56`).
const groupSeparators: Record<SupportedLanguage, string> = { de: ".", en: "," };

const DECIMAL_LITERAL = /^-?\d+\.\d{2}$/u;

// Intl.NumberFormat.format() types its string argument as `${number}`; a computed string needs this guard.
function isDecimalLiteral(text: string): text is `${number}` {
  return DECIMAL_LITERAL.test(text);
}

/** Exact decimal string for integer cents (`-1234` -> `-12.34`), built from integers only. */
function toDecimalLiteral(cents: number): `${number}` {
  const absolute = Math.abs(cents);
  const hundredths = absolute % 100;
  // `absolute - hundredths` is a multiple of 100, so this division is exact.
  const euros = (absolute - hundredths) / 100;
  const sign = cents < 0 ? "-" : "";
  const text = `${sign}${String(euros)}.${String(hundredths).padStart(2, "0")}`;

  if (!Number.isSafeInteger(cents) || !isDecimalLiteral(text)) {
    throw new RangeError(`Cents must be a safe integer, got ${String(cents)}.`);
  }

  return text;
}

/**
 * Formats integer cents as EUR for display: `1.234,56 €` (de, with a no-break space) or `€1,234.56` (en).
 * Negative amounts get a minus sign, negative zero does not. `cents / 100` is never used: it is a double and
 * prints the wrong cent for large amounts, so Intl receives an exact decimal string instead.
 */
export function formatCents(cents: number, lang: SupportedLanguage): string {
  return formatters[lang].format(toDecimalLiteral(cents));
}

export interface AmountParseOptions {
  allowNegative?: boolean;
}

type AmountFailure = "empty" | "invalid" | "negative" | "tooLarge";

type AmountResult =
  { ok: true; cents: number } | { ok: false; failure: AmountFailure };

const PLAIN_INTEGER = /^\d+$/u;
// Digits in groups of three, one repeated group separator: `1.234`, `1,234,567`. No leading zero (`0,005`).
const GROUPED_INTEGER =
  /^[1-9]\d{0,2}(?<separator>[.,])\d{3}(?:\k<separator>\d{3})*$/u;
const DECIMAL_DIGITS = /^\d{1,2}$/u;
const MINUS = /^[-−]/u;

function groupSeparatorOf(integer: string): string | null {
  return GROUPED_INTEGER.exec(integer)?.groups?.["separator"] ?? null;
}

function countOf(text: string, part: string): number {
  return text.split(part).length - 1;
}

/** Digits of the integer part without group separators, or `null` when the grouping is invalid. */
function plainInteger(
  integer: string,
  decimalSeparator: string | null,
  lang: SupportedLanguage,
): string | null {
  if (PLAIN_INTEGER.test(integer)) {
    return integer;
  }

  const group = groupSeparatorOf(integer);
  if (group === null || group === decimalSeparator) {
    return null;
  }

  // One lone `.` or `,` before three digits (`1.234`) groups only in a language that groups with it.
  // Otherwise it is that language's decimal separator with three decimals (de `1,005`, en `1.005`).
  if (
    decimalSeparator === null &&
    countOf(integer, group) < 2 &&
    group !== groupSeparators[lang]
  ) {
    return null;
  }

  return integer.replaceAll(group, "");
}

/** The last `,` or `.` followed by one or two digits is the decimal separator. */
function splitDecimal(
  body: string,
): { integer: string; fraction: string; separator: string } | null {
  const index = Math.max(body.lastIndexOf(","), body.lastIndexOf("."));
  const fraction = body.slice(index + 1);
  if (index < 1 || !DECIMAL_DIGITS.test(fraction)) {
    return null;
  }

  return {
    integer: body.slice(0, index),
    fraction,
    separator: body.charAt(index),
  };
}

/** Cents as a digit string (euro digits followed by exactly two cent digits), or `null`. */
function centsDigits(body: string, lang: SupportedLanguage): string | null {
  const decimal = splitDecimal(body);
  if (decimal === null) {
    const integer = plainInteger(body, null, lang);

    return integer === null ? null : `${integer}00`;
  }

  const integer = plainInteger(decimal.integer, decimal.separator, lang);

  return integer === null
    ? null
    : `${integer}${decimal.fraction.padEnd(2, "0")}`;
}

function parseAmount(
  input: string,
  lang: SupportedLanguage,
  options: AmountParseOptions,
): AmountResult {
  const trimmed = input.trim();
  if (trimmed === "") {
    return { ok: false, failure: "empty" };
  }

  const negative = MINUS.test(trimmed);
  const digits = centsDigits(negative ? trimmed.slice(1) : trimmed, lang);
  if (digits === null) {
    return { ok: false, failure: "invalid" };
  }

  // The digit string is parsed as one integer: no multiplication, so no float error. Too long strings are not safe.
  const magnitude = Number(digits);
  if (!Number.isSafeInteger(magnitude)) {
    return { ok: false, failure: "tooLarge" };
  }

  if (negative && options.allowNegative !== true) {
    return { ok: false, failure: "negative" };
  }

  return {
    ok: true,
    cents: negative && magnitude !== 0 ? -magnitude : magnitude,
  };
}

/**
 * Reads a user-typed EUR amount as integer cents, or `null` when the input is not a valid amount. Never throws.
 *
 * Accepts `12`, `12,5`, `12.50`, `1.234,56` and `1,234.56` with surrounding whitespace. The last `,` or `.`
 * followed by one or two digits is the decimal separator; every other separator must group three digits.
 * One separator before exactly three digits follows `lang`: de `1.234` and en `1,234` are 1234 euros.
 */
export function parseAmountToCents(
  input: string,
  lang: SupportedLanguage,
  options: AmountParseOptions = {},
): number | null {
  const result = parseAmount(input, lang, options);

  return result.ok ? result.cents : null;
}

/** i18n keys (see `validation.amount.*` in the locale files) that forms translate with `t()`. */
export const amountErrorKeys = {
  empty: "validation.amount.required",
  invalid: "validation.amount.invalid",
  negative: "validation.amount.negative",
  tooLarge: "validation.amount.tooLarge",
} as const satisfies Record<AmountFailure, ParseKeys>;

/** zod schema from a typed amount string (in the UI language `lang`) to integer cents. Issue messages are i18n keys. */
export function amountCentsSchema(
  lang: SupportedLanguage,
  options: AmountParseOptions = {},
): z.ZodPipe<z.ZodString, z.ZodTransform<number, string>> {
  return z
    .string({ error: amountErrorKeys.empty })
    .transform((value, context): number => {
      const result = parseAmount(value, lang, options);
      if (!result.ok) {
        context.addIssue({
          code: "custom",
          message: amountErrorKeys[result.failure],
        });

        return z.NEVER;
      }

      return result.cents;
    });
}
