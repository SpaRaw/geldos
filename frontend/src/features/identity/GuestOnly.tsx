import type { JSX } from "react";
import { useTranslation } from "react-i18next";
import { Navigate, Outlet, useSearchParams } from "react-router";

import { AuthLayout } from "@/features/identity/AuthLayout";
import { useCurrentUser } from "@/features/identity/queries";
import { safeNextPath } from "@/features/identity/safeNextPath";

/**
 * Wraps `/login` and `/register`: a signed-in user is sent on to the (validated) `next` path or `/`.
 * This is also the redirect after a successful login: the page only stores the user in the cache.
 */
export function GuestOnly(): JSX.Element {
  const { t } = useTranslation();
  const { data, isError } = useCurrentUser();
  const [params] = useSearchParams();

  if (data === undefined && !isError) {
    return (
      <AuthLayout>
        <div
          role="status"
          aria-label={t("common.loading")}
          className="h-64 animate-pulse rounded-xl bg-muted/40"
        />
      </AuthLayout>
    );
  }

  if (data !== undefined && data !== null) {
    return <Navigate to={safeNextPath(params.get("next"))} replace />;
  }

  return <Outlet />;
}
