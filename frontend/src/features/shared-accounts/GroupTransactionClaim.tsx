import type { JSX } from "react";
import { useTranslation } from "react-i18next";
import { toast } from "sonner";

import { Button } from "@/components/ui/button";
import type { SharedTransaction } from "@/features/shared-accounts/transactionsApi";
import {
  useClaimSharedTransaction,
  useReleaseSharedTransactionClaim,
} from "@/features/shared-accounts/queries";
import { readValidationErrors } from "@/lib/forms/applyServerErrors";

/** The server's reason for a refused claim (422), else the generic message. */
function claimErrorMessage(error: unknown, fallback: string): string {
  const errors = readValidationErrors(error);

  return errors === null ? fallback : Object.values(errors).flat().join(" ");
}

/** "I paid" on an open entry and "give back" on my claim (GEM-12). */
export function ClaimButton({
  accountId,
  transaction,
}: {
  readonly accountId: number;
  readonly transaction: SharedTransaction;
}): JSX.Element | null {
  const { t } = useTranslation();
  const claim = useClaimSharedTransaction(accountId);
  const release = useReleaseSharedTransactionClaim(accountId);
  const name =
    transaction.description ?? t("sharedAccounts.group.noDescription");

  if (!transaction.can_claim && !transaction.can_release) {
    return null;
  }

  const releasing = transaction.can_release;
  const mutation = releasing ? release : claim;

  return (
    <Button
      variant="outline"
      className="mt-1 min-h-11 self-start border-primary bg-transparent text-primary hover:bg-primary/10 active:bg-primary/20 dark:bg-transparent dark:hover:bg-primary/10"
      aria-label={t(
        releasing
          ? "sharedAccounts.group.releaseFor"
          : "sharedAccounts.group.claimFor",
        { name },
      )}
      disabled={mutation.isPending}
      onClick={() => {
        mutation.mutate(transaction.id, {
          onSuccess: () => {
            toast.success(
              t(
                releasing
                  ? "sharedAccounts.group.released"
                  : "sharedAccounts.group.claimed",
              ),
            );
          },
          onError: (error) => {
            toast.error(claimErrorMessage(error, t("errors.generic")));
          },
        });
      }}
    >
      {t(
        releasing
          ? "sharedAccounts.group.release"
          : "sharedAccounts.group.claim",
      )}
    </Button>
  );
}
