import {
  useMutation,
  useQuery,
  useQueryClient,
  type UseMutationResult,
  type UseQueryResult,
} from "@tanstack/react-query";

import {
  createSharedAccount,
  fetchSharedAccount,
  listInvitableFriends,
  listSharedAccounts,
  type CreateSharedAccountInput,
  type Member,
  type SharedAccount,
} from "@/features/shared-accounts/api";

const listKey = ["shared-accounts", "list"] as const;
const friendsKey = ["shared-accounts", "friends"] as const;
const detailKey = (id: number): readonly unknown[] => [
  "shared-accounts",
  "detail",
  id,
];

export function useSharedAccounts(): UseQueryResult<readonly SharedAccount[]> {
  return useQuery({ queryKey: listKey, queryFn: listSharedAccounts });
}

export function useSharedAccount(id: number): UseQueryResult<SharedAccount> {
  return useQuery({
    queryKey: detailKey(id),
    queryFn: async () => fetchSharedAccount(id),
    retry: false,
  });
}

export function useInvitableFriends(
  enabled: boolean,
): UseQueryResult<readonly Member[]> {
  return useQuery({
    queryKey: friendsKey,
    queryFn: listInvitableFriends,
    enabled,
  });
}

export function useCreateSharedAccount(): UseMutationResult<
  SharedAccount,
  Error,
  CreateSharedAccountInput
> {
  const queryClient = useQueryClient();

  return useMutation({
    mutationFn: createSharedAccount,
    onSuccess: async (created) => {
      queryClient.setQueryData(detailKey(created.id), created);
      await queryClient.invalidateQueries({ queryKey: listKey });
    },
  });
}
