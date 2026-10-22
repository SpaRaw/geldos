import type { ParseKeys } from "i18next";
import { z } from "zod";

import type { SupportedLanguage } from "@/i18n";

// Amounts are EUR only and travel as integer cents (`*_cents` in the API). Never convert them to floats.

const formatters: Record<SupportedLanguage, Intl.NumberFormat> = {
  de: new Intl.NumberFormat("de-DE", { style: "currency", currency: "EUR" }),
  en: new Intl.NumberFormat("en-IE", { style: "currency", currency: "EUR" }),
};

/**
 * Formats integer cents as EUR for display: `1.234,56 €` (de, with a no-break space) or `€1,234.56` (en).
 * Negative amounts get a minus sign. Display only: `cents / 100` is exact for every amount below 10^15 cents,
 * far above what the app handles. Parsing never goes through floats (see `parseAmountToCents`).
 */
export function formatCents(cents: number, lang: SupportedLanguage): string {
  if (!Number.isSafeInteger(cents)) {
    throw new RangeError(`Cents must be a safe integer, got ${String(cents)}.`);
  }

  return formatters[lang].format(cents / 100);
}

export interface AmountParseOptions {
  allowNegative?: boolean;
}

type AmountFailure = "empty" | "invalid" | "negative" | "tooLarge";

type AmountResult =
  { ok: true; cents: number } | { ok: false; failure: AmountFailure };

const PLAIN_INTEGER = /^\d+$/u;
// Digits in groups of three, one repeated group separator: `1.234`, `1,234,567`.
const GROUPED_INTEGER =
  /^\d{1,3}(?<separator>[.,])\d{3}(?:\k<separator>\d{3})*$/u;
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
): string | null {
  if (PLAIN_INTEGER.test(integer)) {
    return integer;
  }

  const group = groupSeparatorOf(integer);
  if (group === null || group === decimalSeparator) {
    return null;
  }

  // Without a decimal separator one lone `.` or `,` before three digits is ambiguous (`1,005`): reject it.
  if (decimalSeparator === null && countOf(integer, group) < 2) {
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
function centsDigits(body: string): string | null {
  const decimal = splitDecimal(body);
  if (decimal === null) {
    const integer = plainInteger(body, null);

    return integer === null ? null : `${integer}00`;
  }

  const integer = plainInteger(decimal.integer, decimal.separator);

  return integer === null
    ? null
    : `${integer}${decimal.fraction.padEnd(2, "0")}`;
}

function parseAmount(input: string, options: AmountParseOptions): AmountResult {
  const trimmed = input.trim();
  if (trimmed === "") {
    return { ok: false, failure: "empty" };
  }

  const negative = MINUS.test(trimmed);
  const digits = centsDigits(negative ? trimmed.slice(1) : trimmed);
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
 * Reads a user-typed EUR amount as integer cents, or `null` when the input is not a valid amount.
 *
 * Accepts `12`, `12,5`, `12.50`, `1.234,56` and `1,234.56` with surrounding whitespace. The last `,` or `.`
 * followed by one or two digits is the decimal separator; every other separator must group three digits.
 */
export function parseAmountToCents(
  input: string,
  options: AmountParseOptions = {},
): number | null {
  const result = parseAmount(input, options);

  return result.ok ? result.cents : null;
}

/** i18n keys (see `validation.amount.*` in the locale files) that forms translate with `t()`. */
export const amountErrorKeys = {
  empty: "validation.amount.required",
  invalid: "validation.amount.invalid",
  negative: "validation.amount.negative",
  tooLarge: "validation.amount.tooLarge",
} as const satisfies Record<AmountFailure, ParseKeys>;

/** zod schema from a typed amount string to integer cents. Issue messages are i18n keys. */
export function createAmountCentsSchema(
  options: AmountParseOptions = {},
): z.ZodPipe<z.ZodString, z.ZodTransform<number, string>> {
  return z
    .string({ error: amountErrorKeys.empty })
    .transform((value, context): number => {
      const result = parseAmount(value, options);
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

export const amountCentsSchema = createAmountCentsSchema();
