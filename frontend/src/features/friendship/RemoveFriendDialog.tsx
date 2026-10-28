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
import type { FriendUser } from "@/features/friendship/api";
import { useRemoveFriend } from "@/features/friendship/queries";

interface RemoveFriendDialogProps {
  /** The friend to remove; `null` keeps the dialog closed. */
  readonly friend: FriendUser | null;
  readonly onClose: () => void;
}

export function RemoveFriendDialog({
  friend,
  onClose,
}: RemoveFriendDialogProps): JSX.Element {
  const { t } = useTranslation();
  const remove = useRemoveFriend();

  const confirm = async (target: FriendUser): Promise<void> => {
    try {
      await remove.mutateAsync(target.id);
      toast.success(t("friendship.remove.success", { name: target.username }));
      onClose();
    } catch {
      toast.error(t("errors.generic"));
    }
  };

  return (
    <Dialog open={friend !== null} onOpenChange={onClose}>
      <DialogContent>
        <DialogHeader>
          <DialogTitle>{t("friendship.remove.title")}</DialogTitle>
          <DialogDescription>
            {t("friendship.remove.description", {
              name: friend?.username ?? "",
            })}
          </DialogDescription>
        </DialogHeader>
        <DialogFooter>
          <Button variant="outline" className="min-h-11" onClick={onClose}>
            {t("friendship.remove.cancel")}
          </Button>
          <PendingButton
            variant="destructive"
            className="min-h-11"
            disabled={friend === null}
            pending={remove.isPending}
            onClick={() => {
              if (friend !== null) {
                void confirm(friend);
              }
            }}
          >
            {t("friendship.remove.submit")}
          </PendingButton>
        </DialogFooter>
      </DialogContent>
    </Dialog>
  );
}
