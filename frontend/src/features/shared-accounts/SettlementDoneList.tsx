import { CheckCircleIcon } from "@phosphor-icons/react";
import type { JSX, Ref } from "react";
import { useTranslation } from "react-i18next";

import type { Member } from "@/features/shared-accounts/membersApi";
import type { SettlementPayment } from "@/features/shared-accounts/settlementApi";
import { useMemberName } from "@/features/shared-accounts/useMemberName";
import { toSupportedLanguage } from "@/i18n";
import { formatCents } from "@/lib/money";

interface SettlementDoneListProps {
  /** Transfers confirmed while the sheet was open. The server no longer lists them as open. */
  readonly payments: readonly SettlementPayment[];
  readonly members: readonly Member[];
  readonly meId: number;
  /** The list takes the focus when a confirmed row (and its button) leaves the open list. */
  readonly listRef: Ref<HTMLUListElement>;
}

/** Design 2h: a confirmed transfer stays visible as a check line (names and amount) until the sheet closes. */
export function SettlementDoneList({
  payments,
  members,
  meId,
  listRef,
}: SettlementDoneListProps): JSX.Element | null {
  const { t, i18n } = useTranslation();
  const nameOf = useMemberName(members, meId);

  if (payments.length === 0) {
    return null;
  }

  return (
    <ul
      ref={listRef}
      tabIndex={-1}
      aria-label={t("sharedAccounts.settlement.doneLabel")}
      className="flex flex-col gap-2 rounded-md focus-visible:ring-2 focus-visible:ring-ring"
    >
      {payments.map((payment) => (
        <li
          key={payment.id}
          className="flex items-center gap-2.5 text-sm text-brand-300"
        >
          <CheckCircleIcon aria-hidden="true" className="size-5 shrink-0" />
          <span className="min-w-0 flex-1 break-words">
            {t("sharedAccounts.settlement.route", {
              from: nameOf(payment.from_user_id),
              to: nameOf(payment.to_user_id),
            })}
          </span>
          <span className="tabular-nums">
            {formatCents(
              payment.amount_cents,
              toSupportedLanguage(i18n.resolvedLanguage),
            )}
          </span>
        </li>
      ))}
    </ul>
  );
}
