import {
  useMutation,
  useQuery,
  useQueryClient,
  type QueryKey,
  type UseMutationResult,
  type UseQueryResult,
} from "@tanstack/react-query";

import { accountsKey } from "@/features/accounts/queries";
import { accountTransactionsKey } from "@/features/accounts/transactionsQueries";
import { dashboardKey } from "@/features/ledger/queries";
import {
  confirmPayment,
  listOpenSettlementPayments,
  markPaymentPaid,
  triggerSettlement,
  type SettlementPayment,
} from "@/features/shared-accounts/settlementApi";

const sharedAccountsKey = ["shared-accounts"] as const;

const paymentsKey = (accountId: number): readonly unknown[] => [
  "shared-accounts",
  "settlement-payments",
  accountId,
];

/** The group's unconfirmed settlement payments (read by the settlement sheet and by the leave-group check). */
export function useOpenSettlementPayments(
  accountId: number,
): UseQueryResult<readonly SettlementPayment[]> {
  return useQuery({
    queryKey: paymentsKey(accountId),
    queryFn: async () => listOpenSettlementPayments(accountId),
  });
}

/**
 * Opening the settlement sheet: shows the payments that are already open, else calculates the settlement.
 * The open payments are always read fresh first, so a settlement started by another member is never doubled.
 */
export function useStartSettlement(
  accountId: number,
): UseMutationResult<readonly SettlementPayment[], Error, void> {
  const queryClient = useQueryClient();

  return useMutation({
    mutationFn: async () => {
      const open = await queryClient.query({
        queryKey: paymentsKey(accountId),
        queryFn: async () => listOpenSettlementPayments(accountId),
        staleTime: 0,
      });

      return open.length > 0 ? open : triggerSettlement(accountId);
    },
    onSuccess: (payments) => {
      queryClient.setQueryData(paymentsKey(accountId), payments);
    },
  });
}

/**
 * A payment step changes the payments, the balances and the group screen. Whatever the answer was, they refetch,
 * so a failed step (the payment moved on in the meantime) shows the real state. `alsoOnSuccess` lists queries
 * outside the group that only a successful step changes.
 */
function usePaymentStep(
  action: (paymentId: number) => Promise<SettlementPayment>,
  alsoOnSuccess: readonly QueryKey[] = [],
): UseMutationResult<SettlementPayment, Error, number> {
  const queryClient = useQueryClient();

  return useMutation({
    mutationFn: action,
    onSuccess: async () =>
      Promise.all(
        alsoOnSuccess.map(async (queryKey) =>
          queryClient.invalidateQueries({ queryKey }),
        ),
      ),
    onSettled: async () =>
      queryClient.invalidateQueries({ queryKey: sharedAccountsKey }),
  });
}

export function useMarkPaymentPaid(): UseMutationResult<
  SettlementPayment,
  Error,
  number
> {
  return usePaymentStep(markPaymentPaid);
}

/**
 * The confirmed payment counts in the balances. The account, transaction and dashboard queries refresh as well, so
 * a booking into the recipient's target account (a later ticket) shows up without a change here.
 */
export function useConfirmPayment(): UseMutationResult<
  SettlementPayment,
  Error,
  number
> {
  return usePaymentStep(confirmPayment, [
    accountsKey,
    accountTransactionsKey,
    dashboardKey,
  ]);
}
