import { useState, type JSX } from "react";
import { useTranslation } from "react-i18next";

import { BottomSheet } from "@/components/BottomSheet";
import { Dialog } from "@/components/ui/dialog";
import type { Account } from "@/features/accounts/api";
import type { AccountTransaction } from "@/features/accounts/transactionsApi";
import { DeleteTransactionConfirm } from "@/features/ledger/DeleteTransactionConfirm";
import { EditTransactionForm } from "@/features/ledger/EditTransactionForm";
import { TransactionDetails } from "@/features/ledger/TransactionDetails";

interface EditTransactionSheetProps {
  readonly transaction: AccountTransaction;
  readonly accounts: readonly Account[];
  readonly onClose: () => void;
}

function EditBody({
  transaction,
  accounts,
  confirming,
  onConfirming,
  onClose,
}: EditTransactionSheetProps & {
  readonly confirming: boolean;
  readonly onConfirming: (confirming: boolean) => void;
}): JSX.Element {
  return (
    <>
      <EditTransactionForm
        transaction={transaction}
        accounts={accounts}
        hidden={confirming}
        onDelete={() => {
          onConfirming(true);
        }}
        onDone={onClose}
      />
      {confirming ? (
        <DeleteTransactionConfirm
          transaction={transaction}
          onBack={() => {
            onConfirming(false);
          }}
          onDone={onClose}
        />
      ) : null}
    </>
  );
}

/**
 * Bottom sheet for a tapped transaction row (TRA-03). An own transaction opens as the prefilled quick-add form
 * with delete (asks first); one the server marks `can_edit: false` opens read-only. Render it while a row is selected.
 */
export function EditTransactionSheet({
  transaction,
  accounts,
  onClose,
}: EditTransactionSheetProps): JSX.Element {
  const { t } = useTranslation();
  const [confirming, setConfirming] = useState(false);
  let title = t("ledger.detail.title");
  if (transaction.can_edit) {
    title = confirming ? t("ledger.edit.delete.title") : t("ledger.edit.title");
  }

  return (
    <Dialog
      open
      onOpenChange={(open) => {
        if (!open) {
          onClose();
        }
      }}
    >
      <BottomSheet title={title}>
        {transaction.can_edit ? (
          <EditBody
            transaction={transaction}
            accounts={accounts}
            confirming={confirming}
            onConfirming={setConfirming}
            onClose={onClose}
          />
        ) : (
          <TransactionDetails transaction={transaction} accounts={accounts} />
        )}
      </BottomSheet>
    </Dialog>
  );
}
