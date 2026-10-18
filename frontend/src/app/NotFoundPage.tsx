import type { JSX } from "react";
import { useTranslation } from "react-i18next";
import { Link } from "react-router";

import { Button } from "@/components/ui/button";

export function NotFoundPage(): JSX.Element {
  const { t } = useTranslation();

  return (
    <section className="flex flex-col items-start gap-4">
      <h1 className="font-heading text-2xl font-semibold">
        {t("notFound.title")}
      </h1>
      <Button asChild variant="outline">
        <Link to="/">{t("notFound.backHome")}</Link>
      </Button>
    </section>
  );
}
