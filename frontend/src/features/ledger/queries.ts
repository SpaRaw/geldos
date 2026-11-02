import {
  useMutation,
  useQueryClient,
  type QueryClient,
  type UseMutationResult,
} from "@tanstack/react-query";

import { accountsKey } from "@/features/accounts/queries";
import { accountTransactionsKey } from "@/features/accounts/transactionsQueries";
import {
  book,
  deleteTransaction,
  updateTransaction,
  type BookingInput,
  type Transaction,
  type TransactionChange,
} from "@/features/ledger/api";

/** Prefix of every dashboard query. Booking, changing or deleting a transaction invalidates it. */
export const dashboardKey = ["dashboard"] as const;

/** Balances, savings goals (under `accountsKey`), transaction lists and the dashboard all follow a booking. */
async function refreshLedger(queryClient: QueryClient): Promise<void> {
  await Promise.all([
    queryClient.invalidateQueries({ queryKey: accountsKey }),
    queryClient.invalidateQueries({ queryKey: accountTransactionsKey }),
    queryClient.invalidateQueries({ queryKey: dashboardKey }),
  ]);
}

export function useBook(): UseMutationResult<Transaction, Error, BookingInput> {
  const queryClient = useQueryClient();

  return useMutation({
    mutationFn: book,
    onSuccess: async () => refreshLedger(queryClient),
  });
}

export function useUpdateTransaction(): UseMutationResult<
  Transaction,
  Error,
  TransactionChange
> {
  const queryClient = useQueryClient();

  return useMutation({
    mutationFn: updateTransaction,
    onSuccess: async () => refreshLedger(queryClient),
  });
}

export function useDeleteTransaction(): UseMutationResult<void, Error, number> {
  const queryClient = useQueryClient();

  return useMutation({
    mutationFn: deleteTransaction,
    onSuccess: async () => refreshLedger(queryClient),
  });
}
