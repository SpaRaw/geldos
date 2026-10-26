import type { JSX } from "react";
import { useTranslation } from "react-i18next";
import { Navigate, Outlet, useLocation } from "react-router";

import { Button } from "@/components/ui/button";
import { useCurrentUser } from "@/features/identity/queries";

/** Guards the app routes: guests go to `/login?next=<path>`. */
export function RequireAuth(): JSX.Element {
  const { t } = useTranslation();
  const location = useLocation();
  const { data, isError, refetch } = useCurrentUser();

  if (isError) {
    return (
      <div className="flex min-h-svh flex-col items-start justify-center gap-4 p-4">
        <p role="alert">{t("identity.sessionError")}</p>
        <Button className="min-h-11" onClick={() => void refetch()}>
          {t("common.retry")}
        </Button>
      </div>
    );
  }

  if (data === undefined) {
    return (
      <div
        role="status"
        aria-label={t("common.loading")}
        className="min-h-svh animate-pulse bg-muted/40 motion-reduce:animate-none"
      />
    );
  }

  if (data === null) {
    const target = `${location.pathname}${location.search}${location.hash}`;
    const search = target === "/" ? "" : `?next=${encodeURIComponent(target)}`;

    return <Navigate to={`/login${search}`} replace />;
  }

  return <Outlet />;
}
