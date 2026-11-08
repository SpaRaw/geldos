import { PencilSimpleIcon, RepeatIcon } from "@phosphor-icons/react";
import { useState, type JSX } from "react";
import { useTranslation } from "react-i18next";

import { Button } from "@/components/ui/button";
import { Skeleton } from "@/components/ui/skeleton";
import type { Account } from "@/features/accounts/api";
import { EditRecurringDialog } from "@/features/accounts/EditRecurringDialog";
import { useAccounts } from "@/features/accounts/queries";
import type { Recurring } from "@/features/accounts/recurringApi";
import { useRecurring } from "@/features/accounts/recurringQueries";
import { formatShortDate } from "@/features/accounts/recurringDate";
import { recurringTitle } from "@/features/accounts/recurringTitle";
import { toSupportedLanguage } from "@/i18n";
import { formatCents } from "@/lib/money";
import { cn } from "@/lib/utils";

/** A shared rule belongs to no private account, so it has no account name. */
function accountNameOf(
  rule: Recurring | null,
  names: ReadonlyMap<number, string>,
): string | undefined {
  const accountId = rule?.account_id ?? null;

  return accountId === null ? undefined : names.get(accountId);
}

interface RecurringRowProps {
  readonly rule: Recurring;
  readonly accountName: string | undefined;
  readonly onEdit: (rule: Recurring) => void;
}

function RecurringRow({
  rule,
  accountName,
  onEdit,
}: RecurringRowProps): JSX.Element {
  const { t, i18n } = useTranslation();
  const lang = toSupportedLanguage(i18n.resolvedLanguage);
  const title = recurringTitle(rule, t);
  const income = rule.type === "income";
  const meta = [
    t(`recurring.interval.${rule.interval}`),
    rule.next_on === null
      ? t("recurring.ended")
      : t("recurring.next", { date: formatShortDate(rule.next_on, lang) }),
    accountName,
  ]
    .filter((part) => part !== undefined)
    .join(" · ");

  return (
    <li className="flex items-center gap-3 py-2.5 rule-fade">
      {/* The API has no category icon, so the tile shows the repeat glyph alone. */}
      <span
        aria-hidden
        className="flex size-9 shrink-0 items-center justify-center rounded-md bg-card text-muted-foreground"
      >
        <RepeatIcon weight="regular" className="size-5 text-primary" />
      </span>
      <div className="flex min-w-0 flex-1 flex-col">
        <span className="truncate text-sm font-medium">{title}</span>
        <span className="truncate text-xs text-muted-foreground">{meta}</span>
      </div>
      <span
        className={cn(
          "font-medium whitespace-nowrap tabular-nums",
          income ? "text-brand-300" : "text-foreground",
        )}
      >
        {income ? "+" : ""}
        {formatCents(income ? rule.amount_cents : -rule.amount_cents, lang)}
      </span>
      <Button
        variant="ghost"
        size="icon"
        className="size-11"
        aria-label={t("recurring.edit.action", { name: title })}
        onClick={() => {
          onEdit(rule);
        }}
      >
        <PencilSimpleIcon aria-hidden className="text-muted-foreground" />
      </Button>
    </li>
  );
}

function namesById(
  accounts: readonly Account[] | undefined,
): Map<number, string> {
  return new Map((accounts ?? []).map((account) => [account.id, account.name]));
}

/** "Wiederkehrend" on the accounts page: the user's rules, each with a pencil that opens the edit sheet. */
export function RecurringSection(): JSX.Element {
  const { t } = useTranslation();
  const rules = useRecurring();
  const accounts = useAccounts(true);
  const [editing, setEditing] = useState<Recurring | null>(null);
  const names = namesById(accounts.data);

  let body: JSX.Element;
  if (rules.isError) {
    body = (
      <div role="alert" className="flex flex-col items-start gap-3">
        <p>{t("recurring.loadError")}</p>
        <Button
          variant="outline"
          className="min-h-11"
          onClick={() => void rules.refetch()}
        >
          {t("common.retry")}
        </Button>
      </div>
    );
  } else if (rules.isPending) {
    body = (
      <div
        role="status"
        aria-label={t("recurring.loading")}
        className="flex flex-col gap-2"
      >
        <Skeleton className="h-16 w-full motion-reduce:animate-none" />
        <Skeleton className="h-16 w-full motion-reduce:animate-none" />
      </div>
    );
  } else if (rules.data.length === 0) {
    body = <p className="text-muted-foreground">{t("recurring.empty")}</p>;
  } else {
    body = (
      <ul aria-label={t("recurring.list")} className="flex flex-col">
        {rules.data.map((rule) => (
          <RecurringRow
            key={rule.id}
            rule={rule}
            accountName={accountNameOf(rule, names)}
            onEdit={setEditing}
          />
        ))}
      </ul>
    );
  }

  return (
    <section
      aria-labelledby="recurring-heading"
      className="flex flex-col gap-3"
    >
      <h2 id="recurring-heading" className="text-lg font-medium">
        {t("recurring.title")}
      </h2>
      {body}
      <EditRecurringDialog
        rule={editing}
        accountName={accountNameOf(editing, names)}
        onClose={() => {
          setEditing(null);
        }}
      />
    </section>
  );
}
