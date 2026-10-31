import { useState, type JSX } from "react";
import { useTranslation } from "react-i18next";
import { toast } from "sonner";

import { PendingButton } from "@/components/form/PendingButton";
import { Button } from "@/components/ui/button";
import {
  Dialog,
  DialogContent,
  DialogDescription,
  DialogFooter,
  DialogHeader,
  DialogTitle,
} from "@/components/ui/dialog";
import type { SharedAccount } from "@/features/shared-accounts/api";
import { useLeaveSharedAccount } from "@/features/shared-accounts/queries";
import { readValidationErrors } from "@/lib/forms/applyServerErrors";

interface LeaveGroupDialogProps {
  readonly account: SharedAccount;
  readonly open: boolean;
  readonly onOpenChange: (open: boolean) => void;
  readonly onLeft: () => void;
}

/** Confirms leaving. A 422 (balance or open payment changed meanwhile) stays visible inside the dialog. */
export function LeaveGroupDialog({
  account,
  open,
  onOpenChange,
  onLeft,
}: LeaveGroupDialogProps): JSX.Element {
  const { t } = useTranslation();
  const leave = useLeaveSharedAccount(account.id);
  const [rejection, setRejection] = useState<string | null>(null);

  const confirm = async (): Promise<void> => {
    setRejection(null);

    try {
      await leave.mutateAsync();
    } catch (error) {
      const validationErrors = readValidationErrors(error);

      if (validationErrors === null) {
        toast.error(t("errors.generic"));
      } else {
        setRejection(Object.values(validationErrors).flat().join(" "));
      }

      return;
    }

    toast.success(t("sharedAccounts.leave.success", { name: account.name }));
    onLeft();
  };

  return (
    <Dialog
      open={open}
      onOpenChange={(next) => {
        setRejection(null);
        onOpenChange(next);
      }}
    >
      <DialogContent>
        <DialogHeader>
          <DialogTitle>{t("sharedAccounts.leave.confirmTitle")}</DialogTitle>
          <DialogDescription>
            {t("sharedAccounts.leave.confirmDescription", {
              name: account.name,
            })}
          </DialogDescription>
        </DialogHeader>
        {rejection === null ? null : (
          <p role="alert" className="text-sm text-destructive">
            {rejection}
          </p>
        )}
        <DialogFooter>
          <Button
            variant="outline"
            className="min-h-11"
            onClick={() => {
              onOpenChange(false);
            }}
          >
            {t("sharedAccounts.leave.cancel")}
          </Button>
          <PendingButton
            variant="destructive"
            className="min-h-11"
            pending={leave.isPending}
            onClick={() => {
              void confirm();
            }}
          >
            {t("sharedAccounts.leave.submit")}
          </PendingButton>
        </DialogFooter>
      </DialogContent>
    </Dialog>
  );
}
