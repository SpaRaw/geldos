import type { JSX } from "react";
import { useTranslation } from "react-i18next";

import type { NavLabelKey } from "@/app/nav";

interface PlaceholderPageProps {
  readonly titleKey: NavLabelKey;
}

/** Stand-in for destinations whose feature ticket has not landed yet. */
export function PlaceholderPage({
  titleKey,
}: PlaceholderPageProps): JSX.Element {
  const { t } = useTranslation();

  return (
    <section className="flex flex-col gap-2">
      <h1 className="font-heading text-2xl font-semibold">{t(titleKey)}</h1>
      <p className="text-sm text-muted-foreground">
        {t("placeholder.comingSoon")}
      </p>
    </section>
  );
}
