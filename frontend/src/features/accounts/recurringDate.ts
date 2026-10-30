import type { SupportedLanguage } from "@/i18n";

/** `2026-11-01` as "1. Nov." (de) or "Nov 1" (en). The date has no time zone, so it is read as UTC. */
export function formatShortDate(iso: string, lang: SupportedLanguage): string {
  return new Intl.DateTimeFormat(lang, {
    day: "numeric",
    month: "short",
    timeZone: "UTC",
  }).format(new Date(`${iso}T00:00:00Z`));
}
