import type { JSX } from "react";
import { useTranslation } from "react-i18next";

import { Button } from "@/components/ui/button";
import { supportedLanguages } from "@/i18n";

export function LanguageSwitcher(): JSX.Element {
  const { t, i18n } = useTranslation();

  return (
    <div role="group" aria-label={t("language.label")} className="flex gap-1">
      {supportedLanguages.map((language) => (
        <Button
          key={language}
          size="sm"
          className="min-h-11 md:min-h-7"
          variant={i18n.language === language ? "secondary" : "ghost"}
          aria-pressed={i18n.language === language}
          lang={language}
          onClick={() => void i18n.changeLanguage(language)}
        >
          {t(`language.${language}`)}
        </Button>
      ))}
    </div>
  );
}
