import { useEffect, useRef, type JSX } from "react";
import { useTranslation } from "react-i18next";
import { toast } from "sonner";

import { PendingButton } from "@/components/form/PendingButton";
import { Button } from "@/components/ui/button";
import { DialogFooter } from "@/components/ui/dialog";
import type { AccountTransaction } from "@/features/accounts/transactionsApi";
import { useDeleteTransaction } from "@/features/ledger/queries";

interface DeleteTransactionConfirmProps {
  readonly transaction: AccountTransaction;
  readonly onBack: () => void;
  readonly onDone: () => void;
}

/** Second step of the edit sheet: deleting changes the balance, so it asks first. A failure keeps the step open to retry. */
export function DeleteTransactionConfirm({
  transaction,
  onBack,
  onDone,
}: DeleteTransactionConfirmProps): JSX.Element {
  const { t } = useTranslation();
  const remove = useDeleteTransaction();
  const backRef = useRef<HTMLButtonElement>(null);

  // The form (and the "Löschen" that was tapped) is hidden now: keep focus in the sheet, on the safe choice.
  useEffect(() => {
    backRef.current?.focus();
  }, []);

  const confirm = async (): Promise<void> => {
    try {
      await remove.mutateAsync(transaction.id);
      toast.success(t("ledger.edit.delete.success"));
      onDone();
    } catch {
      toast.error(t("errors.generic"));
    }
  };

  return (
    <>
      <p className="text-sm break-words text-muted-foreground">
        {t("ledger.edit.delete.description", {
          name:
            transaction.description ??
            t(`accounts.detail.type.${transaction.type}`),
        })}
      </p>
      <DialogFooter>
        <Button
          ref={backRef}
          variant="outline"
          className="min-h-11"
          onClick={onBack}
        >
          {t("ledger.edit.delete.cancel")}
        </Button>
        <PendingButton
          variant="destructive"
          className="min-h-11"
          pending={remove.isPending}
          onClick={() => void confirm()}
        >
          {t("ledger.edit.delete.submit")}
        </PendingButton>
      </DialogFooter>
    </>
  );
}
