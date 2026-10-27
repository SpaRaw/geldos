import type { JSX } from "react";
import { useTranslation } from "react-i18next";
import { toast } from "sonner";

import { Button } from "@/components/ui/button";
import {
  Dialog,
  DialogContent,
  DialogDescription,
  DialogFooter,
  DialogHeader,
  DialogTitle,
} from "@/components/ui/dialog";
import { PendingButton } from "@/components/form/PendingButton";
import type { Account } from "@/features/accounts/api";
import { useArchiveAccount } from "@/features/accounts/queries";

interface ArchiveAccountDialogProps {
  /** The account to archive; `null` keeps the dialog closed. */
  readonly account: Account | null;
  readonly onClose: () => void;
}

export function ArchiveAccountDialog({
  account,
  onClose,
}: ArchiveAccountDialogProps): JSX.Element {
  const { t } = useTranslation();
  const archive = useArchiveAccount();

  const confirm = async (target: Account): Promise<void> => {
    try {
      await archive.mutateAsync(target.id);
      toast.success(t("accounts.archive.success"));
      onClose();
    } catch {
      toast.error(t("errors.generic"));
    }
  };

  return (
    <Dialog open={account !== null} onOpenChange={onClose}>
      <DialogContent>
        <DialogHeader>
          <DialogTitle>{t("accounts.archive.title")}</DialogTitle>
          <DialogDescription>
            {t("accounts.archive.description", { name: account?.name ?? "" })}
          </DialogDescription>
        </DialogHeader>
        <DialogFooter>
          <Button variant="outline" className="min-h-11" onClick={onClose}>
            {t("accounts.archive.cancel")}
          </Button>
          <PendingButton
            className="min-h-11"
            disabled={account === null}
            pending={archive.isPending}
            onClick={() => {
              if (account !== null) {
                void confirm(account);
              }
            }}
          >
            {t("accounts.archive.submit")}
          </PendingButton>
        </DialogFooter>
      </DialogContent>
    </Dialog>
  );
}
