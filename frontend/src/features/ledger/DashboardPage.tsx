import type { JSX } from "react";
import { useTranslation } from "react-i18next";

import { DashboardFree } from "@/features/dashboard/DashboardFree";
import { DashboardGoals } from "@/features/dashboard/DashboardGoals";
import { useDocumentTitle } from "@/lib/hooks/useDocumentTitle";

/** Dashboard at `/`: the free money of a month (DAS-01) and the savings goals. The quick-add `+` lives in the app shell nav. */
export function DashboardPage(): JSX.Element {
  const { t } = useTranslation();
  useDocumentTitle(t("nav.overview"), t("app.name"));

  return (
    <section className="flex flex-col gap-4">
      <DashboardFree />
      <DashboardGoals />
    </section>
  );
}
