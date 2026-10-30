import {
  useMutation,
  useQuery,
  useQueryClient,
  type UseMutationResult,
  type UseQueryResult,
} from "@tanstack/react-query";

import {
  acceptFriendRequest,
  declineFriendRequest,
  getFriendLink,
  getFriendQr,
  listFriendRequests,
  listFriends,
  previewFriendLink,
  regenerateFriendLink,
  removeFriend,
  type FriendQr,
  type FriendRequests,
  type FriendUser,
} from "@/features/friendship/api";

const friendsKey = ["friendship", "friends"] as const;
const requestsKey = ["friendship", "requests"] as const;
const pickerKey = ["shared-accounts", "friends"] as const;

export function useFriends(): UseQueryResult<readonly FriendUser[]> {
  return useQuery({ queryKey: friendsKey, queryFn: listFriends });
}

export function useFriendRequests(): UseQueryResult<FriendRequests> {
  return useQuery({ queryKey: requestsKey, queryFn: listFriendRequests });
}

export function useFriendLinkOwner(token: string): UseQueryResult<FriendUser> {
  return useQuery({
    queryKey: ["friendship", "preview", token],
    queryFn: async () => previewFriendLink(token),
    retry: false,
  });
}

const linkKey = ["friendship", "link"] as const;
const qrKey = ["friendship", "qr"] as const;

/** Refetch the QR this long before the signed code expires. */
const REFRESH_MARGIN_MS = 30_000;
const MIN_REFRESH_MS = 1_000;

export function useFriendQr(): UseQueryResult<FriendQr> {
  return useQuery({
    queryKey: qrKey,
    queryFn: getFriendQr,
    refetchInterval: (query) => {
      const expiresAt = query.state.data?.expiresAt;

      // A failed refetch must not keep hammering the API; the user retries.
      return expiresAt === undefined || query.state.status === "error"
        ? false
        : Math.max(MIN_REFRESH_MS, expiresAt - Date.now() - REFRESH_MARGIN_MS);
    },
  });
}

export function useFriendLink(): UseQueryResult<string> {
  return useQuery({ queryKey: linkKey, queryFn: getFriendLink });
}

export function useRegenerateFriendLink(): UseMutationResult<
  string,
  Error,
  void
> {
  const queryClient = useQueryClient();

  return useMutation({
    mutationFn: regenerateFriendLink,
    onSuccess: async () => {
      await Promise.all([
        queryClient.invalidateQueries({ queryKey: linkKey }),
        queryClient.invalidateQueries({ queryKey: qrKey }),
      ]);
    },
  });
}

function useRefreshingMutation(
  mutationFn: (id: number) => Promise<void>,
): UseMutationResult<void, Error, number> {
  const queryClient = useQueryClient();

  return useMutation({
    mutationFn,
    onSuccess: async () => {
      await Promise.all([
        queryClient.invalidateQueries({ queryKey: requestsKey }),
        queryClient.invalidateQueries({ queryKey: friendsKey }),
        queryClient.invalidateQueries({ queryKey: pickerKey }),
      ]);
    },
  });
}

export function useAcceptFriendRequest(): UseMutationResult<
  void,
  Error,
  number
> {
  return useRefreshingMutation(acceptFriendRequest);
}

export function useDeclineFriendRequest(): UseMutationResult<
  void,
  Error,
  number
> {
  return useRefreshingMutation(declineFriendRequest);
}

export function useRemoveFriend(): UseMutationResult<void, Error, number> {
  return useRefreshingMutation(removeFriend);
}
