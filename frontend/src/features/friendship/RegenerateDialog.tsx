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
import { useRegenerateFriendLink } from "@/features/friendship/queries";

export function RegenerateDialog({
  open,
  onClose,
}: {
  readonly open: boolean;
  readonly onClose: () => void;
}): JSX.Element {
  const { t } = useTranslation();
  const regenerate = useRegenerateFriendLink();

  const confirm = async (): Promise<void> => {
    try {
      await regenerate.mutateAsync();
      toast.success(t("friendship.add.regenerated"));
      onClose();
    } catch {
      toast.error(t("errors.generic"));
    }
  };

  return (
    <Dialog open={open} onOpenChange={onClose}>
      <DialogContent>
        <DialogHeader>
          <DialogTitle>{t("friendship.add.regenerateTitle")}</DialogTitle>
          <DialogDescription>
            {t("friendship.add.regenerateDescription")}
          </DialogDescription>
        </DialogHeader>
        <DialogFooter>
          <Button variant="outline" className="min-h-11" onClick={onClose}>
            {t("friendship.add.regenerateCancel")}
          </Button>
          <PendingButton
            variant="destructive"
            className="min-h-11"
            pending={regenerate.isPending}
            onClick={() => {
              void confirm();
            }}
          >
            {t("friendship.add.regenerateConfirm")}
          </PendingButton>
        </DialogFooter>
      </DialogContent>
    </Dialog>
  );
}
