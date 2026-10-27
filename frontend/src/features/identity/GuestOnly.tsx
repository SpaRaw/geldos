import type { JSX } from "react";
import { useTranslation } from "react-i18next";
import { Navigate, Outlet, useMatches, useSearchParams } from "react-router";

import { AuthLayout } from "@/features/identity/AuthLayout";
import { useCurrentUser } from "@/features/identity/queries";
import { safeNextPath } from "@/features/identity/safeNextPath";
import { cn } from "@/lib/utils";

const fallbackHeight = "h-120";

/** Reads `handle.placeholderHeight` (a Tailwind height class) of the deepest route that sets it. */
function placeholderHeightOf(matches: ReturnType<typeof useMatches>): string {
  for (const match of matches.toReversed()) {
    const { handle } = match;

    if (
      typeof handle === "object" &&
      handle !== null &&
      "placeholderHeight" in handle &&
      typeof handle.placeholderHeight === "string"
    ) {
      return handle.placeholderHeight;
    }
  }

  return fallbackHeight;
}

/**
 * Wraps `/login` and `/register`: a signed-in user is sent on to the (validated) `next` path or `/`.
 * This is also the redirect after a successful login: the page only stores the user in the cache.
 */
export function GuestOnly(): JSX.Element {
  const { t } = useTranslation();
  const { data, isError } = useCurrentUser();
  const [params] = useSearchParams();
  const placeholderHeight = placeholderHeightOf(useMatches());

  if (data === undefined && !isError) {
    return (
      <AuthLayout>
        <div
          role="status"
          aria-label={t("common.loading")}
          className={cn(
            "animate-pulse rounded-xl bg-muted/40 motion-reduce:animate-none",
            // Same height as the card it stands in for at 320 px (route handle, see routes.tsx).
            placeholderHeight,
          )}
        />
      </AuthLayout>
    );
  }

  if (data !== undefined && data !== null) {
    return <Navigate to={safeNextPath(params.get("next"))} replace />;
  }

  return <Outlet />;
}
