import type { JSX } from "react";
import { useTranslation } from "react-i18next";

import {
  Select,
  SelectContent,
  SelectItem,
  SelectTrigger,
  SelectValue,
} from "@/components/ui/select";
import { LogoutButton } from "@/features/identity/LogoutButton";
import { PaypalSection } from "@/features/settings/PaypalSection";
import { useChangeLanguage } from "@/features/settings/useChangeLanguage";
import { supportedLanguages, type SupportedLanguage } from "@/i18n";
import { useDocumentTitle } from "@/lib/hooks/useDocumentTitle";

function isSupported(value: string): value is SupportedLanguage {
  return supportedLanguages.some((language) => language === value);
}

export function SettingsPage(): JSX.Element {
  const { t, i18n } = useTranslation();
  useDocumentTitle(t("nav.settings"), t("app.name"));
  const changeLanguage = useChangeLanguage();
  const current = isSupported(i18n.language) ? i18n.language : "de";

  return (
    <section className="flex max-w-md flex-col gap-6">
      <h1 className="font-heading text-2xl font-semibold">
        {t("nav.settings")}
      </h1>

      <div className="flex flex-col gap-2">
        <span id="settings-language" className="text-sm font-medium">
          {t("settings.language")}
        </span>
        <Select
          value={current}
          onValueChange={(value) => {
            if (isSupported(value)) {
              changeLanguage(value);
            }
          }}
        >
          <SelectTrigger
            aria-labelledby="settings-language"
            className="h-11 w-full"
          >
            <SelectValue />
          </SelectTrigger>
          <SelectContent>
            {supportedLanguages.map((language) => (
              <SelectItem key={language} value={language} lang={language}>
                {t(`language.${language}`)}
              </SelectItem>
            ))}
          </SelectContent>
        </Select>
      </div>

      <PaypalSection />

      <div className="border-t pt-4">
        <LogoutButton />
      </div>
    </section>
  );
}
