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

import { accountsKey } from "@/features/accounts/queries";
import { recurringKey } from "@/features/accounts/recurringQueries";
import { accountTransactionsKey } from "@/features/accounts/transactionsQueries";
import { dashboardKey } from "@/features/ledger/queries";
import {
  fetchBalances,
  type Balances,
} from "@/features/shared-accounts/balancesApi";
import {
  createSharedAccount,
  fetchSharedAccount,
  inviteSharedAccountMember,
  leaveSharedAccount,
  listSharedAccounts,
  replaceGroupCards,
  updateSharedAccount,
  type CreateSharedAccountInput,
  type GroupCardInput,
  type SharedAccount,
  type UpdateSharedAccountInput,
} from "@/features/shared-accounts/groupApi";
import {
  listInvitableFriends,
  setTargetAccount,
  type Member,
} from "@/features/shared-accounts/membersApi";
import {
  fetchPaymentOptions,
  type PaymentOptions,
} from "@/features/shared-accounts/paymentOptionsApi";
import {
  claimSharedTransaction,
  createSharedRecurring,
  createSharedTransaction,
  deleteSharedTransaction,
  fetchSharedTransactions,
  releaseSharedTransactionClaim,
  updateSharedTransaction,
  type SharedTransaction,
  type NewSharedTransactionInput,
  type SharedRecurringInput,
  type SharedTransactionInput,
  type SharedTransactionPage,
} from "@/features/shared-accounts/transactionsApi";

export const listKey = ["shared-accounts", "list"] as const;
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

export function usePaymentOptions(id: number): UseQueryResult<PaymentOptions> {
  return useQuery({
    queryKey: ["shared-accounts", "payment-options", id],
    queryFn: async () => fetchPaymentOptions(id),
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

/** Refreshes the list and every group detail after a settings change. */
function useInvalidatingMutation<V, R>(
  action: (variables: V) => Promise<R>,
): UseMutationResult<R, Error, V> {
  const queryClient = useQueryClient();

  return useMutation({
    mutationFn: action,
    onSuccess: async () =>
      queryClient.invalidateQueries({ queryKey: ["shared-accounts"] }),
  });
}

export function useUpdateSharedAccount(
  id: number,
): UseMutationResult<SharedAccount, Error, UpdateSharedAccountInput> {
  return useInvalidatingMutation(async (input: UpdateSharedAccountInput) =>
    updateSharedAccount(id, input),
  );
}

export function useReplaceGroupCards(
  id: number,
): UseMutationResult<SharedAccount, Error, readonly GroupCardInput[]> {
  return useInvalidatingMutation(async (cards: readonly GroupCardInput[]) =>
    replaceGroupCards(id, cards),
  );
}

export function useInviteSharedAccountMember(
  id: number,
): UseMutationResult<SharedAccount, Error, number> {
  return useInvalidatingMutation(async (userId: number) =>
    inviteSharedAccountMember(id, userId),
  );
}

export function useSetTargetAccount(
  id: number,
): UseMutationResult<Member, Error, number | null> {
  return useInvalidatingMutation(async (accountId: number | null) =>
    setTargetAccount(id, accountId),
  );
}

/**
 * After leaving, the group's own queries only answer 403. They are marked stale without a refetch
 * (the group screen is still mounted until the caller navigates away); the list refetches right away.
 */
export function useLeaveSharedAccount(
  id: number,
): UseMutationResult<void, Error, void> {
  const queryClient = useQueryClient();

  return useMutation({
    mutationFn: async () => leaveSharedAccount(id),
    onSuccess: async () => {
      await queryClient.invalidateQueries({
        queryKey: ["shared-accounts"],
        refetchType: "none",
      });
      await queryClient.invalidateQueries({ queryKey: listKey });
    },
  });
}

/**
 * A group booking changes the balances and the list, and it is mirrored into the members' target accounts,
 * so the account list, the account detail lists and the dashboard refresh as well.
 */
function useBookingMutation<V, R>(
  action: (variables: V) => Promise<R>,
): UseMutationResult<R, Error, V> {
  const queryClient = useQueryClient();

  return useMutation({
    mutationFn: action,
    onSuccess: async () =>
      Promise.all([
        queryClient.invalidateQueries({ queryKey: ["shared-accounts"] }),
        queryClient.invalidateQueries({ queryKey: accountsKey }),
        queryClient.invalidateQueries({ queryKey: accountTransactionsKey }),
        queryClient.invalidateQueries({ queryKey: dashboardKey }),
      ]),
  });
}

/** TRA-05: a rule books later, so only the list of rules changes now. */
export function useCreateSharedRecurring(
  accountId: number,
): UseMutationResult<void, Error, SharedRecurringInput> {
  const queryClient = useQueryClient();

  return useMutation({
    mutationFn: async (input: SharedRecurringInput) =>
      createSharedRecurring(accountId, input),
    onSuccess: async () => {
      await queryClient.invalidateQueries({ queryKey: recurringKey });
    },
  });
}

export function useCreateSharedTransaction(
  accountId: number,
): UseMutationResult<SharedTransaction, Error, NewSharedTransactionInput> {
  return useBookingMutation(async (input: NewSharedTransactionInput) =>
    createSharedTransaction(accountId, input),
  );
}

export interface UpdateSharedTransactionVariables {
  readonly id: number;
  readonly input: SharedTransactionInput;
}

export function useUpdateSharedTransaction(
  accountId: number,
): UseMutationResult<
  SharedTransaction,
  Error,
  UpdateSharedTransactionVariables
> {
  return useBookingMutation(
    async ({ id, input }: UpdateSharedTransactionVariables) =>
      updateSharedTransaction(accountId, id, input),
  );
}

export function useClaimSharedTransaction(
  accountId: number,
): UseMutationResult<SharedTransaction, Error, number> {
  return useBookingMutation(async (id: number) =>
    claimSharedTransaction(accountId, id),
  );
}

export function useReleaseSharedTransactionClaim(
  accountId: number,
): UseMutationResult<SharedTransaction, Error, number> {
  return useBookingMutation(async (id: number) =>
    releaseSharedTransactionClaim(accountId, id),
  );
}

export function useDeleteSharedTransaction(
  accountId: number,
): UseMutationResult<void, Error, number> {
  return useBookingMutation(async (id: number) =>
    deleteSharedTransaction(accountId, id),
  );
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
