import { ArrowsLeftRightIcon } from "@phosphor-icons/react";
import { PlusIcon } from "lucide-react";
import { useState, type JSX } from "react";
import { useTranslation } from "react-i18next";
import { toast } from "sonner";

import { Button } from "@/components/ui/button";
import { Skeleton } from "@/components/ui/skeleton";
import { Tabs, TabsContent, TabsList, TabsTrigger } from "@/components/ui/tabs";
import { AccountList } from "@/features/accounts/AccountList";
import type { Account } from "@/features/accounts/api";
import { ArchiveAccountDialog } from "@/features/accounts/ArchiveAccountDialog";
import { CreateAccountDialog } from "@/features/accounts/CreateAccountDialog";
import { useAccounts, useUnarchiveAccount } from "@/features/accounts/queries";
import { RecurringSection } from "@/features/accounts/RecurringSection";
import { RenameAccountDialog } from "@/features/accounts/RenameAccountDialog";
import { TransferSheet } from "@/features/accounts/TransferSheet";
import { SavingsTab } from "@/features/savings/SavingsTab";
import { toSupportedLanguage } from "@/i18n";
import { useDocumentTitle } from "@/lib/hooks/useDocumentTitle";
import { formatCents } from "@/lib/money";

/** Sum of the balances of the active accounts. */
function activeTotal(accounts: readonly Account[]): number {
  return accounts
    .filter((account) => account.archived_at === null)
    .reduce((sum, account) => sum + account.balance_cents, 0);
}

/** Total of the active accounts. The row keeps its height while loading so the list below does not shift. Nothing shows on error. */
function AccountsTotal({
  accounts,
  pending,
}: {
  readonly accounts: readonly Account[] | undefined;
  readonly pending: boolean;
}): JSX.Element {
  const { t, i18n } = useTranslation();

  let value: JSX.Element | null = null;
  if (pending) {
    value = (
      <Skeleton
        data-testid="accounts-total-skeleton"
        className="h-8 w-32 motion-reduce:animate-none"
      />
    );
  } else if (accounts !== undefined) {
    value = (
      <strong
        data-testid="accounts-total"
        className="text-2xl font-semibold text-foreground tabular-nums"
      >
        {formatCents(
          activeTotal(accounts),
          toSupportedLanguage(i18n.resolvedLanguage),
        )}
      </strong>
    );
  }

  return (
    <div className="flex min-h-14 flex-col text-sm text-muted-foreground">
      <p>{t("accounts.total")}</p>
      {value}
    </div>
  );
}

function ShowArchivedToggle({
  checked,
  onChange,
}: {
  readonly checked: boolean;
  readonly onChange: (checked: boolean) => void;
}): JSX.Element {
  const { t } = useTranslation();

  return (
    <label className="flex min-h-11 items-center gap-2 text-sm">
      <input
        type="checkbox"
        className="size-5"
        checked={checked}
        onChange={(event) => {
          onChange(event.target.checked);
        }}
      />
      {t("accounts.showArchived")}
    </label>
  );
}

/** Page-level actions: move money between accounts, add an account. */
function AccountActions({
  onCreate,
  onTransfer,
}: {
  readonly onCreate: () => void;
  readonly onTransfer: () => void;
}): JSX.Element {
  const { t } = useTranslation();

  return (
    <div className="flex flex-wrap items-center justify-end gap-3">
      <Button variant="outline" className="min-h-11" onClick={onTransfer}>
        <ArrowsLeftRightIcon aria-hidden />
        {t("accounts.transfer.open")}
      </Button>
      <Button className="min-h-11" onClick={onCreate}>
        <PlusIcon aria-hidden />
        {t("accounts.create.open")}
      </Button>
    </div>
  );
}

export function AccountsPage(): JSX.Element {
  const { t } = useTranslation();
  useDocumentTitle(t("nav.accounts"), t("app.name"));
  const [showArchived, setShowArchived] = useState(false);
  const [creating, setCreating] = useState(false);
  const [transferring, setTransferring] = useState(false);
  const [renaming, setRenaming] = useState<Account | null>(null);
  const [archiving, setArchiving] = useState<Account | null>(null);
  const accounts = useAccounts(showArchived);
  const unarchive = useUnarchiveAccount();

  const restore = (account: Account): void => {
    unarchive.mutate(account.id, {
      onSuccess: () => toast.success(t("accounts.unarchive.success")),
      onError: () => toast.error(t("errors.generic")),
    });
  };

  return (
    <Tabs defaultValue="accounts">
      <TabsList className="h-11 w-full" variant="line">
        <TabsTrigger value="accounts" className="h-11">
          {t("accounts.tabs.accounts")}
        </TabsTrigger>
        <TabsTrigger value="savings" className="h-11">
          {t("accounts.tabs.savings")}
        </TabsTrigger>
      </TabsList>
      <TabsContent value="accounts">
        <section className="flex flex-col gap-4">
          <AccountActions
            onCreate={() => {
              setCreating(true);
            }}
            onTransfer={() => {
              setTransferring(true);
            }}
          />

          <AccountsTotal
            accounts={accounts.data}
            pending={accounts.isPending}
          />

          <ShowArchivedToggle
            checked={showArchived}
            onChange={setShowArchived}
          />

          <AccountList
            accounts={accounts}
            onRename={setRenaming}
            onArchive={setArchiving}
            onUnarchive={restore}
          />

          <RecurringSection />
          <CreateAccountDialog open={creating} onOpenChange={setCreating} />
          <TransferSheet open={transferring} onOpenChange={setTransferring} />
          <RenameAccountDialog
            account={renaming}
            onClose={() => {
              setRenaming(null);
            }}
          />
          <ArchiveAccountDialog
            account={archiving}
            onClose={() => {
              setArchiving(null);
            }}
          />
        </section>
      </TabsContent>
      <TabsContent value="savings">
        <SavingsTab />
      </TabsContent>
    </Tabs>
  );
}
