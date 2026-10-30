import {
  useInfiniteQuery,
  useQuery,
  type UseInfiniteQueryResult,
  type UseQueryResult,
} from "@tanstack/react-query";

import {
  fetchAccountTransactions,
  fetchCategories,
  type AccountTransaction,
  type AccountTransactionPage,
  type CategoryOption,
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
    queryFn: async ({ pageParam }) =>
      fetchAccountTransactions(accountId, filters, pageParam),
    initialPageParam: null,
    getNextPageParam: (last) => last.meta.next_cursor,
    select: (data) => data.pages.flatMap((page) => page.data),
  });
}

export function useCategoryOptions(): UseQueryResult<CategoryOption[]> {
  return useQuery({
    queryKey: ["categories", "options"],
    queryFn: fetchCategories,
  });
}
