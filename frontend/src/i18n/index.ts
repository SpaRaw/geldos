import i18next from "i18next";
import LanguageDetector from "i18next-browser-languagedetector";
import { initReactI18next } from "react-i18next";

import de from "@/i18n/locales/de.json";
import en from "@/i18n/locales/en.json";

export const supportedLanguages = ["de", "en"] as const;
export type SupportedLanguage = (typeof supportedLanguages)[number];

/** Narrows a language code (e.g. `i18n.resolvedLanguage`) to a supported language, falling back to `de`. */
export function toSupportedLanguage(
  value: string | undefined,
): SupportedLanguage {
  return supportedLanguages.find((language) => language === value) ?? "de";
}

export const defaultNS = "common";
export const resources = { de, en } as const;

export const i18n = i18next.createInstance();

void i18n
  .use(LanguageDetector)
  .use(initReactI18next)
  .init({
    resources: { de: { common: de }, en: { common: en } },
    defaultNS,
    fallbackLng: "de",
    supportedLngs: supportedLanguages,
    initAsync: false,
    interpolation: { escapeValue: false },
    detection: {
      order: ["localStorage", "navigator"],
      caches: ["localStorage"],
    },
  });

// Keep <html lang> in sync for screen readers, hyphenation and search engines.
function syncDocumentLanguage(): void {
  document.documentElement.lang = i18n.resolvedLanguage ?? "de";
}

syncDocumentLanguage();
i18n.on("languageChanged", syncDocumentLanguage);
