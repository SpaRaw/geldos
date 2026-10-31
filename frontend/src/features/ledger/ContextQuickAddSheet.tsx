import type { JSX } from "react";
import { useMatch } from "react-router";

import { useAccounts } from "@/features/accounts/queries";
import { QuickAddSheet } from "@/features/ledger/QuickAddSheet";
import type { QuickAddPreset } from "@/features/ledger/quickAddPreset";
import { useSavingsGoals } from "@/features/savings/queries";

interface ContextQuickAddSheetProps {
  readonly open: boolean;
  readonly onOpenChange: (open: boolean) => void;
}

/** Id of the account whose page (`/accounts/:id`) is open, else null. */
function useAccountPageId(): number | null {
  const id = Number(useMatch("/accounts/:id")?.params.id);

  return Number.isInteger(id) ? id : null;
}

/**
 * Preset for the account page: that account is preselected. On the page of a savings-goal account
 * the sheet opens on Umbuchung with "Nach" set to that account (design § Quick add context).
 * An account that is not active, or data that is still loading, gives no preset.
 */
function useAccountPagePreset(accountId: number): QuickAddPreset | undefined {
  const accounts = useAccounts(false);
  const goals = useSavingsGoals();

  if (accounts.data?.some((account) => account.id === accountId) !== true) {
    return undefined;
  }

  return goals.data?.some((goal) => goal.account_id === accountId) === true
    ? { type: "transfer", toAccountId: accountId }
    : { accountId };
}

function AccountPageQuickAddSheet({
  accountId,
  open,
  onOpenChange,
}: ContextQuickAddSheetProps & { readonly accountId: number }): JSX.Element {
  const preset = useAccountPagePreset(accountId);

  return (
    <QuickAddSheet open={open} onOpenChange={onOpenChange} preset={preset} />
  );
}

/**
 * The shell's quick-add sheet (FAB). Its starting values follow the page it is opened from.
 * Only account pages load the accounts and savings goals this needs.
 */
export function ContextQuickAddSheet({
  open,
  onOpenChange,
}: ContextQuickAddSheetProps): JSX.Element {
  const accountId = useAccountPageId();

  return accountId === null ? (
    <QuickAddSheet open={open} onOpenChange={onOpenChange} />
  ) : (
    <AccountPageQuickAddSheet
      accountId={accountId}
      open={open}
      onOpenChange={onOpenChange}
    />
  );
}
