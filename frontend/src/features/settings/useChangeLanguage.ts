import { useTranslation } from "react-i18next";
import { toast } from "sonner";

import { useCurrentUser } from "@/features/identity/queries";
import { useUpdateSettings } from "@/features/settings/queries";
import type { SupportedLanguage } from "@/i18n";

/**
 * Switches the UI language at once. A signed-in user also stores it on the server;
 * a failed save keeps the new language and shows a toast.
 */
export function useChangeLanguage(): (language: SupportedLanguage) => void {
  const { i18n } = useTranslation();
  const user = useCurrentUser().data;
  const { mutateAsync } = useUpdateSettings();

  return (language) => {
    void i18n.changeLanguage(language);

    if (user !== undefined && user !== null) {
      mutateAsync({ locale: language }).catch(() => {
        toast.error(i18n.t("settings.saveFailed"));
      });
    }
  };
}
