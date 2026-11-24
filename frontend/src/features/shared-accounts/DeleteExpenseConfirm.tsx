import type { JSX } from "react";
import { useTranslation } from "react-i18next";
import { toast } from "sonner";

import { PendingButton } from "@/components/form/PendingButton";
import { Button } from "@/components/ui/button";
import { DialogFooter } from "@/components/ui/dialog";
import type { SharedTransaction } from "@/features/shared-accounts/transactionsApi";
import { useDeleteSharedTransaction } from "@/features/shared-accounts/queries";

interface DeleteExpenseConfirmProps {
  readonly accountId: number;
  readonly transaction: SharedTransaction;
  readonly onBack: () => void;
  readonly onDone: () => void;
}

/** Second step of the edit sheet: removing an entry changes everyone's balance, so it asks first. */
export function DeleteExpenseConfirm({
  accountId,
  transaction,
  onBack,
  onDone,
}: DeleteExpenseConfirmProps): JSX.Element {
  const { t } = useTranslation();
  const remove = useDeleteSharedTransaction(accountId);

  const confirm = async (): Promise<void> => {
    try {
      await remove.mutateAsync(transaction.id);
      toast.success(t("sharedAccounts.expense.deleted"));
      onDone();
    } catch {
      toast.error(t("errors.generic"));
    }
  };

  return (
    <>
      <p className="text-sm text-muted-foreground">
        {t("sharedAccounts.expense.delete.description", {
          name:
            transaction.description ?? t("sharedAccounts.group.noDescription"),
        })}
      </p>
      <DialogFooter>
        <Button variant="outline" className="min-h-11" onClick={onBack}>
          {t("sharedAccounts.expense.delete.cancel")}
        </Button>
        <PendingButton
          variant="destructive"
          className="min-h-11"
          pending={remove.isPending}
          onClick={() => void confirm()}
        >
          {t("sharedAccounts.expense.delete.submit")}
        </PendingButton>
      </DialogFooter>
    </>
  );
}
