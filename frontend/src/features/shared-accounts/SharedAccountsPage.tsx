import { ChevronRight } from "lucide-react";
import type { JSX } from "react";
import { useTranslation } from "react-i18next";
import { Link } from "react-router";

import { Button } from "@/components/ui/button";
import { Skeleton } from "@/components/ui/skeleton";
import { CreateSharedAccountDialog } from "@/features/shared-accounts/CreateSharedAccountDialog";
import { SharedAccountSettingsPencil } from "@/features/shared-accounts/SettingsTriggers";
import { useSharedAccounts } from "@/features/shared-accounts/queries";

const SKELETON_ROWS = [0, 1, 2] as const;

function ListSkeleton(): JSX.Element {
  return (
    <div data-testid="shared-accounts-skeleton" className="flex flex-col gap-2">
      {SKELETON_ROWS.map((row) => (
        <Skeleton key={row} className="h-16 w-full rounded-lg" />
      ))}
    </div>
  );
}

export function SharedAccountsPage(): JSX.Element {
  const { t } = useTranslation();
  const accounts = useSharedAccounts();

  return (
    <section className="flex flex-col gap-4">
      <div className="flex flex-wrap items-center justify-end gap-2">
        <CreateSharedAccountDialog />
      </div>
      {accounts.isPending ? <ListSkeleton /> : null}
      {accounts.isError ? (
        <div className="flex flex-col items-start gap-2">
          <p role="alert" className="text-sm text-destructive">
            {t("sharedAccounts.list.error")}
          </p>
          <Button
            variant="outline"
            className="h-11"
            onClick={() => {
              void accounts.refetch();
            }}
          >
            {t("common.retry")}
          </Button>
        </div>
      ) : null}
      {accounts.isSuccess && accounts.data.length === 0 ? (
        <p className="text-sm text-muted-foreground">
          {t("sharedAccounts.list.empty")}
        </p>
      ) : null}
      {accounts.isSuccess && accounts.data.length > 0 ? (
        <ul className="flex flex-col gap-2">
          {accounts.data.map((account) => (
            <li
              key={account.id}
              className="flex items-center gap-1 rounded-lg border bg-card pr-1"
            >
              <Link
                to={`/shared/${String(account.id)}`}
                className="flex min-h-16 min-w-0 flex-1 items-center justify-between gap-2 px-4 py-2"
              >
                <span className="flex min-w-0 flex-col">
                  <span className="truncate font-medium">{account.name}</span>
                  <span className="truncate text-sm text-muted-foreground">
                    {account.members
                      .map((member) => member.username)
                      .join(", ")}
                  </span>
                </span>
                <ChevronRight aria-hidden="true" className="shrink-0" />
              </Link>
              <SharedAccountSettingsPencil
                accountId={account.id}
                name={account.name}
              />
            </li>
          ))}
        </ul>
      ) : null}
    </section>
  );
}
