import type { JSX } from "react";
import { Navigate, Outlet, useSearchParams } from "react-router";

import { useCurrentUser } from "@/features/identity/queries";
import { safeNextPath } from "@/features/identity/safeNextPath";

/**
 * Wraps `/login` and `/register`: a signed-in user is sent on to the (validated) `next` path or `/`.
 * This is also the redirect after a successful login: the page only stores the user in the cache.
 */
export function GuestOnly(): JSX.Element | null {
  const { data, isError } = useCurrentUser();
  const [params] = useSearchParams();

  if (data === undefined && !isError) {
    return null;
  }

  if (data !== undefined && data !== null) {
    return <Navigate to={safeNextPath(params.get("next"))} replace />;
  }

  return <Outlet />;
}
