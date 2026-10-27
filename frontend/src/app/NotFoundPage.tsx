import type { JSX } from "react";
import { useTranslation } from "react-i18next";
import { Link } from "react-router";

import { Button } from "@/components/ui/button";
import { useDocumentTitle } from "@/lib/hooks/useDocumentTitle";

export function NotFoundPage(): JSX.Element {
  const { t } = useTranslation();
  useDocumentTitle(t("notFound.title"), t("app.name"));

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
