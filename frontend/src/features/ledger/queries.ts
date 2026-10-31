import {
  useMutation,
  useQueryClient,
  type UseMutationResult,
} from "@tanstack/react-query";

import { accountsKey } from "@/features/accounts/queries";
import { accountTransactionsKey } from "@/features/accounts/transactionsQueries";
import {
  book,
  type BookingInput,
  type Transaction,
} from "@/features/ledger/api";

/** Prefix of every dashboard query. Booking a transaction invalidates it. */
export const dashboardKey = ["dashboard"] as const;

export function useBook(): UseMutationResult<Transaction, Error, BookingInput> {
  const queryClient = useQueryClient();

  return useMutation({
    mutationFn: book,
    onSuccess: async () =>
      Promise.all([
        queryClient.invalidateQueries({ queryKey: accountsKey }),
        queryClient.invalidateQueries({ queryKey: accountTransactionsKey }),
        queryClient.invalidateQueries({ queryKey: dashboardKey }),
      ]),
  });
}
