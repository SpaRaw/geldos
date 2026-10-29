import {
  useInfiniteQuery,
  useMutation,
  useQuery,
  useQueryClient,
  type InfiniteData,
  type UseInfiniteQueryResult,
  type UseMutationResult,
  type UseQueryResult,
} from "@tanstack/react-query";

import {
  createSharedAccount,
  fetchBalances,
  fetchSharedAccount,
  fetchSharedTransactions,
  listInvitableFriends,
  listSharedAccounts,
  type Balances,
  type CreateSharedAccountInput,
  type Member,
  type SharedAccount,
  type SharedTransactionPage,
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

export function useInvitableFriends(): UseQueryResult<readonly Member[]> {
  return useQuery({
    queryKey: friendsKey,
    queryFn: listInvitableFriends,
  });
}

export function useSharedBalances(id: number): UseQueryResult<Balances> {
  return useQuery({
    queryKey: ["shared-accounts", "balances", id],
    queryFn: async () => fetchBalances(id),
  });
}

export function useSharedTransactions(
  id: number,
): UseInfiniteQueryResult<InfiniteData<SharedTransactionPage, number>> {
  return useInfiniteQuery({
    queryKey: ["shared-accounts", "transactions", id],
    queryFn: async ({ pageParam }) => fetchSharedTransactions(id, pageParam),
    initialPageParam: 1,
    getNextPageParam: (last) =>
      last.meta.current_page < last.meta.last_page
        ? last.meta.current_page + 1
        : undefined,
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
