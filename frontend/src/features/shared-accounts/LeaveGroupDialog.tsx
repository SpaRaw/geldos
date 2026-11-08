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
import { useCurrentUser } from "@/features/identity/queries";
import type { SharedAccount } from "@/features/shared-accounts/api";
import { PotMovementSheet } from "@/features/shared-accounts/PotMovementSheet";
import { usePot } from "@/features/shared-accounts/potQueries";
import { useLeaveSharedAccount } from "@/features/shared-accounts/queries";
import { toSupportedLanguage } from "@/i18n";
import { readValidationErrors } from "@/lib/forms/applyServerErrors";
import { formatCents } from "@/lib/money";

interface LeaveGroupDialogProps {
  readonly account: SharedAccount;
  readonly open: boolean;
  readonly onOpenChange: (open: boolean) => void;
  readonly onLeft: () => void;
}

/**
 * GEM-21: the money stays in the pot for the others, so the member sees the balance before leaving and can take a
 * payout first. A negative balance holds nothing to pay out.
 */
function PotNotice({
  account,
}: {
  readonly account: SharedAccount;
}): JSX.Element | null {
  const { t, i18n } = useTranslation();
  const lang = toSupportedLanguage(i18n.resolvedLanguage);
  const pot = usePot(account.id);
  const me = useCurrentUser().data?.id;
  const [payingOut, setPayingOut] = useState(false);
  const balance = pot.data?.balance_cents ?? 0;

  if (pot.data?.active !== true || balance === 0) {
    return null;
  }

  return (
    <div className="flex flex-col items-start gap-2">
      <p className="text-sm">
        {t("sharedAccounts.leave.potBalance", {
          amount: formatCents(balance, lang),
        })}
      </p>
      {balance > 0 ? (
        <Button
          type="button"
          variant="outline"
          className="min-h-11"
          onClick={() => {
            setPayingOut(true);
          }}
        >
          {t("sharedAccounts.leave.potPayout")}
        </Button>
      ) : null}
      {payingOut ? (
        <PotMovementSheet
          sharedAccountId={account.id}
          kind="payout"
          balanceCents={balance}
          member={account.members.find((member) => member.id === me)}
          open
          onOpenChange={setPayingOut}
        />
      ) : null}
    </div>
  );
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

  const setOpen = (next: boolean): void => {
    setRejection(null);
    onOpenChange(next);
  };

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

    toast.success(t("sharedAccounts.leave.success"));
    onLeft();
  };

  return (
    <Dialog open={open} onOpenChange={setOpen}>
      <DialogContent>
        <DialogHeader>
          <DialogTitle>{t("sharedAccounts.leave.confirmTitle")}</DialogTitle>
          <DialogDescription>
            {t("sharedAccounts.leave.confirmDescription", {
              name: account.name,
            })}
          </DialogDescription>
        </DialogHeader>
        <PotNotice account={account} />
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
