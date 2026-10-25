import { useQuery, type UseQueryResult } from "@tanstack/react-query";

import { fetchCurrentUser, type CurrentUser } from "@/features/identity/api";

export const currentUserKey = ["identity", "user"] as const;

const USER_STALE_MS = 30_000;

/** `data` is the user, `null` for a guest, `undefined` while loading. */
export function useCurrentUser(): UseQueryResult<CurrentUser | null> {
  return useQuery({
    queryKey: currentUserKey,
    queryFn: fetchCurrentUser,
    staleTime: USER_STALE_MS,
  });
}
