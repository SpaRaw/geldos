import {
  useInfiniteQuery,
  type UseInfiniteQueryResult,
} from "@tanstack/react-query";

import {
  fetchAccountTransactions,
  type AccountTransaction,
  type AccountTransactionPage,
  type TransactionFilters,
} from "@/features/accounts/transactionsApi";

/** Prefix of every account transaction list. Booking features invalidate it. */
export const accountTransactionsKey = ["account-transactions"] as const;

export function useAccountTransactions(
  accountId: number,
  filters: TransactionFilters,
): UseInfiniteQueryResult<AccountTransaction[]> {
  return useInfiniteQuery<
    AccountTransactionPage,
    Error,
    AccountTransaction[],
    readonly unknown[],
    string | null
  >({
    queryKey: [...accountTransactionsKey, accountId, filters],
    enabled: Number.isInteger(accountId),
    queryFn: async ({ pageParam }) =>
      fetchAccountTransactions(accountId, filters, pageParam),
    initialPageParam: null,
    getNextPageParam: (last) => last.meta.next_cursor,
    select: (data) => data.pages.flatMap((page) => page.data),
  });
}
