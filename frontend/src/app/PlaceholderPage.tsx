import type { JSX } from "react";
import { useTranslation } from "react-i18next";

import type { NavLabelKey } from "@/app/nav";
import { useDocumentTitle } from "@/lib/hooks/useDocumentTitle";

interface PlaceholderPageProps {
  readonly titleKey: NavLabelKey;
}

/** Stand-in for destinations whose feature ticket has not landed yet. */
export function PlaceholderPage({
  titleKey,
}: PlaceholderPageProps): JSX.Element {
  const { t } = useTranslation();
  useDocumentTitle(t(titleKey), t("app.name"));

  return (
    <section className="flex flex-col gap-2">
      <h1 className="font-heading text-2xl font-semibold">{t(titleKey)}</h1>
      <p className="text-sm text-muted-foreground">
        {t("placeholder.comingSoon")}
      </p>
    </section>
  );
}
