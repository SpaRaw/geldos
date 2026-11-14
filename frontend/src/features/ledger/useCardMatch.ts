import { useQueryClient } from "@tanstack/react-query";

import { fetchAccounts } from "@/features/accounts/api";
import { accountsKey } from "@/features/accounts/queries";
import { matchCard, type CardMatch } from "@/lib/receipt/matchCard";

/**
 * OCR-07: matches scanned card digits on the device. Only a scan that read digits loads my own accounts (private cards only; group cards
 * come with #343). Data older than the stale time is fetched again, so digits just changed count. No request ever carries
 * the digits. A failed load gives no match, so nothing is preselected.
 */
export function useCardMatch(): (
  digits: string | null,
) => Promise<CardMatch | null> {
  const queryClient = useQueryClient();

  return async (digits) => {
    if (digits === null) {
      return null;
    }

    try {
      const accounts = await queryClient.query({
        queryKey: [...accountsKey, { archived: false }],
        queryFn: async () => fetchAccounts(false),
      });

      return matchCard(digits, accounts, []);
    } catch {
      return null;
    }
  };
}
