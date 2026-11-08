import type { UseQueryResult } from "@tanstack/react-query";
import { useState, type JSX } from "react";
import { useTranslation } from "react-i18next";
import { toast } from "sonner";

import { AccountList } from "@/features/accounts/AccountList";
import type { Account } from "@/features/accounts/api";
import { ArchiveAccountDialog } from "@/features/accounts/ArchiveAccountDialog";
import { CardDigitsDialog } from "@/features/accounts/CardDigitsDialog";
import { useUnarchiveAccount } from "@/features/accounts/queries";
import { RenameAccountDialog } from "@/features/accounts/RenameAccountDialog";

/** The account list together with the dialogs of its per-account actions. */
export function ManagedAccountList({
  accounts,
}: {
  readonly accounts: UseQueryResult<Account[]>;
}): JSX.Element {
  const { t } = useTranslation();
  const [renaming, setRenaming] = useState<Account | null>(null);
  const [editingCardDigits, setEditingCardDigits] = useState<Account | null>(
    null,
  );
  const [archiving, setArchiving] = useState<Account | null>(null);
  const unarchive = useUnarchiveAccount();

  const restore = (account: Account): void => {
    unarchive.mutate(account.id, {
      onSuccess: () => toast.success(t("accounts.unarchive.success")),
      onError: () => toast.error(t("errors.generic")),
    });
  };

  return (
    <>
      <AccountList
        accounts={accounts}
        onRename={setRenaming}
        onCardDigits={setEditingCardDigits}
        onArchive={setArchiving}
        onUnarchive={restore}
      />
      <RenameAccountDialog
        account={renaming}
        onClose={() => {
          setRenaming(null);
        }}
      />
      <CardDigitsDialog
        account={editingCardDigits}
        onClose={() => {
          setEditingCardDigits(null);
        }}
      />
      <ArchiveAccountDialog
        account={archiving}
        onClose={() => {
          setArchiving(null);
        }}
      />
    </>
  );
}
