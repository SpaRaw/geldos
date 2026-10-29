import type { JSX } from "react";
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
import type { SavingsGoal } from "@/features/savings/api";
import { useDeleteSavingsGoal } from "@/features/savings/queries";

interface DeleteSavingsGoalDialogProps {
  /** The goal to delete; `null` keeps the dialog closed. */
  readonly goal: SavingsGoal | null;
  readonly onClose: () => void;
}

export function DeleteSavingsGoalDialog({
  goal,
  onClose,
}: DeleteSavingsGoalDialogProps): JSX.Element {
  const { t } = useTranslation();
  const remove = useDeleteSavingsGoal();

  const confirm = async (target: SavingsGoal): Promise<void> => {
    try {
      await remove.mutateAsync(target.id);
      toast.success(t("savings.delete.success"));
      onClose();
    } catch {
      toast.error(t("errors.generic"));
    }
  };

  return (
    <Dialog open={goal !== null} onOpenChange={onClose}>
      <DialogContent>
        <DialogHeader>
          <DialogTitle>{t("savings.delete.title")}</DialogTitle>
          <DialogDescription>
            {t("savings.delete.description", { name: goal?.name ?? "" })}
          </DialogDescription>
        </DialogHeader>
        <DialogFooter>
          <Button variant="outline" className="min-h-11" onClick={onClose}>
            {t("savings.delete.cancel")}
          </Button>
          <PendingButton
            variant="destructive"
            className="min-h-11"
            disabled={goal === null}
            pending={remove.isPending}
            onClick={() => {
              if (goal !== null) {
                void confirm(goal);
              }
            }}
          >
            {t("savings.delete.submit")}
          </PendingButton>
        </DialogFooter>
      </DialogContent>
    </Dialog>
  );
}
