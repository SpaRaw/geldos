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
import { useDeactivatePot } from "@/features/shared-accounts/potQueries";
import { readValidationErrors } from "@/lib/forms/applyServerErrors";

interface DeactivatePotDialogProps {
  readonly sharedAccountId: number;
  readonly open: boolean;
  readonly onOpenChange: (open: boolean) => void;
}

/** GEM-16: confirms switching the pot off. A 422 (balance not 0, rule still running) stays visible inside the dialog. */
export function DeactivatePotDialog({
  sharedAccountId,
  open,
  onOpenChange,
}: DeactivatePotDialogProps): JSX.Element {
  const { t } = useTranslation();
  const deactivate = useDeactivatePot(sharedAccountId);
  const [rejection, setRejection] = useState<string | null>(null);

  const setOpen = (next: boolean): void => {
    setRejection(null);
    onOpenChange(next);
  };

  const confirm = async (): Promise<void> => {
    setRejection(null);

    try {
      await deactivate.mutateAsync();
    } catch (error) {
      const validationErrors = readValidationErrors(error);

      if (validationErrors === null) {
        toast.error(t("errors.generic"));
      } else {
        setRejection(Object.values(validationErrors).flat().join(" "));
      }

      return;
    }

    toast.success(t("sharedAccounts.pot.deactivated"));
    setOpen(false);
  };

  return (
    <Dialog open={open} onOpenChange={setOpen}>
      <DialogContent>
        <DialogHeader>
          <DialogTitle>{t("sharedAccounts.pot.deactivateTitle")}</DialogTitle>
          <DialogDescription>
            {t("sharedAccounts.pot.deactivateDescription")}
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
              setOpen(false);
            }}
          >
            {t("sharedAccounts.pot.cancel")}
          </Button>
          <PendingButton
            variant="destructive"
            className="min-h-11"
            pending={deactivate.isPending}
            onClick={() => {
              void confirm();
            }}
          >
            {t("sharedAccounts.pot.deactivateSubmit")}
          </PendingButton>
        </DialogFooter>
      </DialogContent>
    </Dialog>
  );
}
