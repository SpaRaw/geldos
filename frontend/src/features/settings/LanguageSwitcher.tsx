import type { JSX } from "react";
import { useTranslation } from "react-i18next";

import { cn } from "@/lib/utils";
import { Button } from "@/components/ui/button";
import { useChangeLanguage } from "@/features/settings/useChangeLanguage";
import { supportedLanguages } from "@/i18n";

export function LanguageSwitcher(): JSX.Element {
  const { t, i18n } = useTranslation();
  const changeLanguage = useChangeLanguage();

  return (
    <div
      role="group"
      aria-label={t("language.label")}
      className="flex overflow-hidden rounded-md border border-border"
    >
      {supportedLanguages.map((language) => (
        <Button
          key={language}
          variant="ghost"
          className={cn(
            "min-h-11 flex-1 rounded-none text-muted-foreground",
            i18n.language === language &&
              "text-primary ring-1 ring-primary ring-inset",
          )}
          aria-pressed={i18n.language === language}
          lang={language}
          onClick={() => {
            changeLanguage(language);
          }}
        >
          {t(`language.${language}`)}
        </Button>
      ))}
    </div>
  );
}
