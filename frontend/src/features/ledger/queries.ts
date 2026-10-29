import {
  useMutation,
  useQueryClient,
  type UseMutationResult,
} from "@tanstack/react-query";

import { accountsKey } from "@/features/accounts/queries";
import {
  createTransaction,
  type CreateTransactionInput,
  type Transaction,
} from "@/features/ledger/api";

/** Prefix of every dashboard query. Booking a transaction invalidates it. */
export const dashboardKey = ["dashboard"] as const;

export function useCreateTransaction(): UseMutationResult<
  Transaction,
  Error,
  CreateTransactionInput
> {
  const queryClient = useQueryClient();

  return useMutation({
    mutationFn: createTransaction,
    onSuccess: async () =>
      Promise.all([
        queryClient.invalidateQueries({ queryKey: accountsKey }),
        queryClient.invalidateQueries({ queryKey: dashboardKey }),
      ]),
  });
}
