import { useEffect } from "react";

import { useSettings } from "@/features/settings/queries";
import { i18n } from "@/i18n";

/** Makes the UI language follow the locale stored on the server (e.g. right after login). */
export function useServerLocale(): void {
  const locale = useSettings().data?.locale;

  useEffect(() => {
    if (locale !== undefined) {
      void i18n.changeLanguage(locale);
    }
  }, [locale]);
}
