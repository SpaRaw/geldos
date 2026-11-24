import { useState, type JSX } from "react";
import { useTranslation } from "react-i18next";

import { BottomSheet } from "@/components/BottomSheet";
import { Button } from "@/components/ui/button";
import { Dialog } from "@/components/ui/dialog";
import { Skeleton } from "@/components/ui/skeleton";
import { useCurrentUser } from "@/features/identity/queries";
import type { SharedTransaction } from "@/features/shared-accounts/transactionsApi";
import { DeleteExpenseConfirm } from "@/features/shared-accounts/DeleteExpenseConfirm";
import type { SharedExpensePreset } from "@/features/shared-accounts/expensePreset";
import { SharedExpenseForm } from "@/features/shared-accounts/SharedExpenseForm";
import { useSharedAccount } from "@/features/shared-accounts/queries";

interface SharedExpenseSheetProps {
  readonly accountId: number;
  /** The entry to edit; `null` books a new one. */
  readonly transaction: SharedTransaction | null;
  /** Values of a new entry from a scan whose card matched (OCR-07). */
  readonly preset?: SharedExpensePreset | undefined;
  readonly open: boolean;
  readonly onOpenChange: (open: boolean) => void;
}

interface BodyProps {
  readonly accountId: number;
  readonly transaction: SharedTransaction | null;
  readonly preset: SharedExpensePreset | undefined;
  readonly confirming: boolean;
  readonly onConfirming: (confirming: boolean) => void;
  readonly onDone: () => void;
}

/** The members and the signed-in user usually come from the group screen's cache; otherwise a skeleton shows. */
function SheetBody({
  accountId,
  transaction,
  preset,
  confirming,
  onConfirming,
  onDone,
}: BodyProps): JSX.Element {
  const { t } = useTranslation();
  const account = useSharedAccount(accountId);
  const user = useCurrentUser();

  if (account.isPending || user.isPending) {
    return <Skeleton className="h-64 w-full" />;
  }

  if (account.isError || user.data === null || user.data === undefined) {
    return (
      <div className="flex flex-col items-start gap-2">
        <p role="alert">{t("sharedAccounts.expense.loadError")}</p>
        <Button
          variant="outline"
          className="min-h-11"
          onClick={() => {
            void account.refetch();
            void user.refetch();
          }}
        >
          {t("common.retry")}
        </Button>
      </div>
    );
  }

  return (
    <>
      <SharedExpenseForm
        account={account.data}
        meId={user.data.id}
        transaction={transaction}
        preset={preset}
        hidden={confirming}
        onDone={onDone}
        onDelete={() => {
          onConfirming(true);
        }}
      />
      {confirming && transaction !== null ? (
        <DeleteExpenseConfirm
          accountId={accountId}
          transaction={transaction}
          onBack={() => {
            onConfirming(false);
          }}
          onDone={onDone}
        />
      ) : null}
    </>
  );
}

/**
 * Bottom sheet to book a group expense, or to change and delete one of the signed-in user's own entries.
 * The form unmounts on close, so every open starts with the defaults.
 */
export function SharedExpenseSheet({
  accountId,
  transaction,
  preset,
  open,
  onOpenChange,
}: SharedExpenseSheetProps): JSX.Element {
  const { t } = useTranslation();
  const [confirming, setConfirming] = useState(false);
  let title = t("sharedAccounts.expense.title");
  if (transaction !== null) {
    title = confirming
      ? t("sharedAccounts.expense.delete.title")
      : t("sharedAccounts.expense.editTitle");
  }

  return (
    <Dialog
      open={open}
      onOpenChange={(next) => {
        if (!next) {
          setConfirming(false);
        }
        onOpenChange(next);
      }}
    >
      <BottomSheet title={title}>
        <SheetBody
          accountId={accountId}
          transaction={transaction}
          preset={preset}
          confirming={confirming}
          onConfirming={setConfirming}
          onDone={() => {
            setConfirming(false);
            onOpenChange(false);
          }}
        />
      </BottomSheet>
    </Dialog>
  );
}
