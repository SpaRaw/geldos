import { useQueries } from "@tanstack/react-query";

import { useAccounts } from "@/features/accounts/queries";
import { useSharedAccounts } from "@/features/shared-accounts/queries";
import { fetchPot } from "@/features/shared-accounts/potApi";
import { potKey } from "@/features/shared-accounts/potQueries";
import { matchCard, type CardMatch } from "@/lib/receipt/matchCard";

/**
 * OCR-07: matches scanned card digits on the device. It loads my accounts and the pots of my shared accounts, and no
 * request ever carries the digits.
 */
export function useCardMatch(): (digits: string | null) => CardMatch | null {
  const accounts = useAccounts(false).data ?? [];
  const groups = useSharedAccounts().data ?? [];
  const pots = useQueries({
    queries: groups.map((group) => ({
      queryKey: potKey(group.id),
      queryFn: async () => fetchPot(group.id),
    })),
  });
  const known = groups.flatMap((group, index) => {
    const pot = pots[index]?.data;

    return pot === undefined
      ? []
      : [
          {
            sharedAccountId: group.id,
            active: pot.active,
            card_digits: pot.card_digits,
          },
        ];
  });

  return (digits) => matchCard(digits, accounts, known);
}
