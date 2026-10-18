import type { JSX } from "react";
import { useTranslation } from "react-i18next";

export function HomePage(): JSX.Element {
  const { t } = useTranslation();

  return (
    <h1 className="font-heading text-2xl font-semibold">{t("app.name")}</h1>
  );
}
