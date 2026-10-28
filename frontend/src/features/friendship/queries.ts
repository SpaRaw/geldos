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
  listFriendRequests,
  listFriends,
  previewFriendLink,
  removeFriend,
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
