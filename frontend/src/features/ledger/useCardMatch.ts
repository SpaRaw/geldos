import { useQueryClient } from "@tanstack/react-query";

import { fetchAccounts } from "@/features/accounts/api";
import { accountsKey } from "@/features/accounts/queries";
import { listSharedAccounts } from "@/features/shared-accounts/api";
import { fetchPot } from "@/features/shared-accounts/potApi";
import { potKey } from "@/features/shared-accounts/potQueries";
import { listKey } from "@/features/shared-accounts/queries";
import { matchCard, type CardMatch } from "@/lib/receipt/matchCard";

/**
 * OCR-07: matches scanned card digits on the device. Only a scan that read digits loads my accounts and the pots of
 * my shared accounts. Data older than the stale time is fetched again, so digits just changed count. No request ever carries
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
      const [accounts, groups] = await Promise.all([
        queryClient.query({
          queryKey: [...accountsKey, { archived: false }],
          queryFn: async () => fetchAccounts(false),
        }),
        queryClient.query({
          queryKey: listKey,
          queryFn: listSharedAccounts,
        }),
      ]);
      const pots = await Promise.all(
        groups.map(async (group) => {
          const pot = await queryClient.query({
            queryKey: potKey(group.id),
            queryFn: async () => fetchPot(group.id),
          });

          return { sharedAccountId: group.id, ...pot };
        }),
      );

      return matchCard(digits, accounts, pots);
    } catch {
      return null;
    }
  };
}
