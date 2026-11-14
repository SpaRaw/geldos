import {
  ArrowDownIcon,
  ArrowsLeftRightIcon,
  ArrowUDownLeftIcon,
  ArrowUpIcon,
} from "@phosphor-icons/react";
import type { ParseKeys } from "i18next";
import type { JSX } from "react";
import { useTranslation } from "react-i18next";

import type { Account } from "@/features/accounts/api";
import type { AccountTransaction } from "@/features/accounts/transactionsApi";
import { paymentLabel } from "@/features/ledger/paymentLabel";
import { toSupportedLanguage, type SupportedLanguage } from "@/i18n";
import { formatCents } from "@/lib/money";
import { cn } from "@/lib/utils";

/** Called with the tapped transaction and its row button (focus returns there when the sheet closes). */
export type SelectTransaction = (
  transaction: AccountTransaction,
  opener: HTMLElement,
) => void;

export type Translate = (
  key: ParseKeys,
  options?: Record<string, string>,
) => string;

/** Money in is positive, money out negative. Transfers follow their direction. */
function signedCents(transaction: AccountTransaction): number {
  const incoming =
    transaction.type === "income" ||
    (transaction.type === "transfer" && transaction.direction === "in");

  return incoming ? transaction.amount_cents : -transaction.amount_cents;
}

function formatSigned(cents: number, lang: SupportedLanguage): string {
  return cents > 0 ? `+${formatCents(cents, lang)}` : formatCents(cents, lang);
}

/** A refund and a pot movement carry their tag where the category would be: they have none. */
function subtitleOf(
  transaction: AccountTransaction,
  t: Translate,
): string | null {
  if (transaction.shared_pot_movement_id !== null) {
    return t(
      transaction.type === "income"
        ? "accounts.detail.potPayout"
        : "accounts.detail.potContribution",
    );
  }

  return transaction.is_refund
    ? t("accounts.detail.refund")
    : (transaction.category?.name ?? null);
}

/**
 * Transfer rows name the counter account and direction, refunds carry their tag where the category
 * would be; others show description and category.
 */
function rowText(
  transaction: AccountTransaction,
  counter: string,
  t: Translate,
): { title: string; subtitle: string | null } {
  if (transaction.type === "transfer") {
    const key =
      transaction.direction === "in"
        ? "accounts.detail.transferFrom"
        : "accounts.detail.transferTo";

    return {
      title: t(key, { account: counter }),
      subtitle: transaction.description,
    };
  }

  return {
    title:
      transaction.description ?? t(`accounts.detail.type.${transaction.type}`),
    subtitle: subtitleOf(transaction, t),
  };
}

function amountClass(transaction: AccountTransaction): string {
  if (transaction.type === "transfer") {
    return "text-ink-300";
  }

  return transaction.type === "income" ? "text-brand-300" : "text-foreground";
}

function RowIcon({
  transaction,
}: {
  readonly transaction: AccountTransaction;
}): JSX.Element {
  if (transaction.is_refund) {
    return <ArrowUDownLeftIcon aria-hidden />;
  }

  if (transaction.type === "transfer") {
    return <ArrowsLeftRightIcon aria-hidden />;
  }

  return transaction.type === "income" ? (
    <ArrowDownIcon aria-hidden />
  ) : (
    <ArrowUpIcon aria-hidden />
  );
}

export function TransactionRow({
  transaction,
  accounts,
  onSelect,
}: {
  readonly transaction: AccountTransaction;
  readonly accounts: readonly Account[];
  readonly onSelect: SelectTransaction;
}): JSX.Element {
  const { t, i18n } = useTranslation();
  const lang = toSupportedLanguage(i18n.resolvedLanguage);
  const cents = signedCents(transaction);
  // An incoming transfer is booked on the sender, so the viewed account is its counter account.
  const counterId =
    transaction.direction === "in"
      ? transaction.account_id
      : transaction.counter_account_id;
  const counter =
    accounts.find((candidate) => candidate.id === counterId)?.name ?? "";
  const { title, subtitle } = rowText(transaction, counter, t);
  const payment = paymentLabel(transaction, t);

  // The whole row is the touch target: an own row opens the edit form, any other one its details.
  return (
    <li className="rule-fade">
      <button
        type="button"
        aria-haspopup="dialog"
        className="flex min-h-14 w-full items-center gap-3 rounded-md py-2 text-left hover:bg-foreground/5"
        onClick={(event) => {
          onSelect(transaction, event.currentTarget);
        }}
      >
        <span className="flex size-9 shrink-0 items-center justify-center rounded-md bg-card text-muted-foreground">
          <RowIcon transaction={transaction} />
        </span>
        <span className="flex min-w-0 flex-1 flex-col">
          <span className="truncate text-sm font-medium">{title}</span>
          {subtitle === null && payment === null ? null : (
            <span className="flex gap-1 text-xs text-muted-foreground">
              {subtitle === null ? null : (
                <span className="truncate">{subtitle}</span>
              )}
              {subtitle === null || payment === null ? null : (
                <span aria-hidden>·</span>
              )}
              {payment === null ? null : (
                <span className="shrink-0">{payment}</span>
              )}
            </span>
          )}
        </span>
        <span
          className={cn(
            "shrink-0 font-medium tabular-nums",
            amountClass(transaction),
          )}
        >
          {formatSigned(cents, lang)}
        </span>
      </button>
    </li>
  );
}
