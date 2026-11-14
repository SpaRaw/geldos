import type { JSX } from "react";
import { useTranslation } from "react-i18next";
import { Link } from "react-router";

import type { Account } from "@/features/accounts/api";
import { formatNumericDate } from "@/features/accounts/recurringDate";
import type { AccountTransaction } from "@/features/accounts/transactionsApi";
import { accountRows, type DetailRow } from "@/features/ledger/accountRows";
import { paymentLabel } from "@/features/ledger/paymentLabel";
import { toSupportedLanguage } from "@/i18n";
import { formatCents } from "@/lib/money";
import { cn } from "@/lib/utils";

/** Label and value pairs as a description list. */
export function DetailList({
  rows,
}: {
  readonly rows: readonly DetailRow[];
}): JSX.Element {
  return (
    <dl className="flex flex-col gap-3">
      {rows.map((row) => (
        <div key={row.label} className="flex flex-col gap-0.5">
          <dt className="text-xs text-muted-foreground">{row.label}</dt>
          <dd
            className={cn(
              "text-base break-words",
              row.numeric === true && "font-medium tabular-nums",
            )}
          >
            {row.value}
          </dd>
        </div>
      ))}
    </dl>
  );
}

function optionalRow(label: string, value: string | undefined): DetailRow[] {
  return value === undefined ? [] : [{ label, value }];
}

/**
 * Read-only view of a transaction the signed-in user may not change: the mirror of a shared-account entry
 * (VER-06, edited in the shared account) or an entry somebody else booked.
 */
export function TransactionDetails({
  transaction,
  accounts,
}: {
  readonly transaction: AccountTransaction;
  readonly accounts: readonly Account[];
}): JSX.Element {
  const { t, i18n } = useTranslation();
  const lang = toSupportedLanguage(i18n.resolvedLanguage);
  const rows: DetailRow[] = [
    {
      label: t("ledger.fields.type"),
      value: t(`ledger.types.${transaction.type}`),
    },
    {
      label: t("ledger.fields.amount"),
      value: formatCents(transaction.amount_cents, lang),
      numeric: true,
    },
    {
      label: t("ledger.fields.date"),
      value: formatNumericDate(transaction.booked_on, lang),
    },
    ...optionalRow(
      t("ledger.fields.description"),
      transaction.description ?? undefined,
    ),
    ...optionalRow(t("ledger.fields.category"), transaction.category?.name),
    ...optionalRow(
      t("ledger.fields.payment"),
      paymentLabel(transaction, t) ?? undefined,
    ),
    ...accountRows(transaction, accounts, t),
  ];

  return (
    <>
      <DetailList rows={rows} />
      <p className="text-sm text-muted-foreground">
        {transaction.shared_account_id === null
          ? t("ledger.detail.locked")
          : t("ledger.detail.shared")}
      </p>
      {transaction.shared_account_id === null ? null : (
        <Link
          to={`/shared/${String(transaction.shared_account_id)}`}
          className="text-sm text-brand-300 underline"
        >
          {t("ledger.detail.openGroup")}
        </Link>
      )}
    </>
  );
}
