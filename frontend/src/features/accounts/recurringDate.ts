import type { SupportedLanguage } from "@/i18n";

/** `2026-11-01` as "1. Nov." (de) or "Nov 1" (en). The date has no time zone, so it is read as UTC. */
export function formatShortDate(iso: string, lang: SupportedLanguage): string {
  return new Intl.DateTimeFormat(lang, {
    day: "numeric",
    month: "short",
    timeZone: "UTC",
  }).format(new Date(`${iso}T00:00:00Z`));
}

/** `2027-12-31` as "31.12.2027" (de) or "12/31/2027" (en). */
export function formatNumericDate(
  iso: string,
  lang: SupportedLanguage,
): string {
  return new Intl.DateTimeFormat(lang, {
    day: "2-digit",
    month: "2-digit",
    year: "numeric",
    timeZone: "UTC",
  }).format(new Date(`${iso}T00:00:00Z`));
}

/** Day of the month of an ISO date (`2026-11-05` is 5). */
export function dayOfMonth(iso: string): number {
  return new Date(`${iso}T00:00:00Z`).getUTCDate();
}

/** A full ISO date (`2026-11-05`), as a date input holds it. */
export const ISO_DATE = /^\d{4}-\d{2}-\d{2}$/u;

/** Whether a date input holds a full date (it is empty or partial while the user types or clears it). */
export function isIsoDate(value: string): boolean {
  return ISO_DATE.test(value);
}
