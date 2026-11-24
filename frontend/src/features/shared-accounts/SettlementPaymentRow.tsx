import { ArrowRightIcon, PaypalLogoIcon } from "@phosphor-icons/react";
import { useRef, type JSX } from "react";
import { useTranslation } from "react-i18next";
import { toast } from "sonner";

import { Avatar } from "@/components/Avatar";
import { PendingButton } from "@/components/form/PendingButton";
import type { Member } from "@/features/shared-accounts/membersApi";
import type { SettlementPayment } from "@/features/shared-accounts/settlementApi";
import { validationMessage } from "@/features/shared-accounts/settlementMessages";
import {
  useConfirmPayment,
  useMarkPaymentPaid,
} from "@/features/shared-accounts/settlementQueries";
import { useMemberName } from "@/features/shared-accounts/useMemberName";
import { toSupportedLanguage } from "@/i18n";
import { formatCents } from "@/lib/money";
import { cn } from "@/lib/utils";

const actionClass =
  "h-11 border-primary bg-transparent text-primary hover:bg-primary/10 active:bg-primary/20";

type StatusKey =
  | "sharedAccounts.settlement.statusOpen"
  | "sharedAccounts.settlement.statusWaitingForConfirmation"
  | "sharedAccounts.settlement.statusWaitingForPayment"
  | "sharedAccounts.settlement.statusMarkedPaid"
  | "sharedAccounts.settlement.statusBetweenOthers";

/** Where the payment stands, from my point of view. Never color only: the words say it. */
function statusKey(
  payment: SettlementPayment,
  iPay: boolean,
  iReceive: boolean,
): StatusKey {
  const paid = payment.paid_at !== null;

  if (iPay) {
    return paid
      ? "sharedAccounts.settlement.statusWaitingForConfirmation"
      : "sharedAccounts.settlement.statusOpen";
  }
  if (iReceive) {
    return paid
      ? "sharedAccounts.settlement.statusMarkedPaid"
      : "sharedAccounts.settlement.statusWaitingForPayment";
  }

  return "sharedAccounts.settlement.statusBetweenOthers";
}

interface ActionProps {
  readonly paymentId: number;
  readonly describedBy: string;
}

interface MarkPaidButtonProps extends ActionProps {
  /** The button is gone once the payment is paid, so the row takes the focus over. */
  readonly onMarked: () => void;
}

function MarkPaidButton({
  paymentId,
  describedBy,
  onMarked,
}: MarkPaidButtonProps): JSX.Element {
  const { t } = useTranslation();
  const markPaid = useMarkPaymentPaid();

  const onClick = async (): Promise<void> => {
    try {
      await markPaid.mutateAsync(paymentId);
      onMarked();
      toast.success(t("sharedAccounts.settlement.markedPaidToast"));
    } catch (error) {
      toast.error(validationMessage(error) ?? t("errors.generic"));
    }
  };

  return (
    <PendingButton
      type="button"
      variant="outline"
      className={actionClass}
      aria-describedby={describedBy}
      pending={markPaid.isPending}
      onClick={() => {
        void onClick();
      }}
    >
      {t("sharedAccounts.settlement.markPaid")}
    </PendingButton>
  );
}

interface ConfirmButtonProps extends ActionProps {
  /** The payer has not marked the payment as paid yet. */
  readonly waiting: boolean;
  readonly onConfirmed: (payment: SettlementPayment) => void;
}

function ConfirmButton({
  paymentId,
  describedBy,
  waiting,
  onConfirmed,
}: ConfirmButtonProps): JSX.Element {
  const { t } = useTranslation();
  const confirm = useConfirmPayment();

  const onClick = async (): Promise<void> => {
    try {
      onConfirmed(await confirm.mutateAsync(paymentId));
      toast.success(t("sharedAccounts.settlement.confirmedToast"));
    } catch (error) {
      toast.error(validationMessage(error) ?? t("errors.generic"));
    }
  };

  return (
    <PendingButton
      type="button"
      variant="outline"
      className={actionClass}
      aria-describedby={describedBy}
      disabled={waiting}
      pending={confirm.isPending}
      onClick={() => {
        void onClick();
      }}
    >
      {t("sharedAccounts.settlement.confirm")}
    </PendingButton>
  );
}

interface PayPalLinkProps {
  readonly url: string;
}

/** GEM-07: the recipient's PayPal.me link already holds the amount. It leaves the app, so it opens in a new tab. */
function PayPalLink({ url }: PayPalLinkProps): JSX.Element {
  const { t } = useTranslation();

  return (
    <a
      href={url}
      target="_blank"
      rel="noopener noreferrer"
      className="flex min-h-11 items-center gap-1.5 self-start text-xs text-brand-300 underline underline-offset-4"
    >
      <PaypalLogoIcon aria-hidden="true" className="size-4" />
      {url.replace(/^https:\/\//u, "")}{" "}
      <span className="sr-only">{t("sharedAccounts.settlement.newTab")}</span>
    </a>
  );
}

/** Me in the accent tint, everybody else neutral. */
function PersonAvatar({
  name,
  me,
}: {
  readonly name: string;
  readonly me: boolean;
}): JSX.Element {
  return (
    <Avatar
      name={name}
      className={cn(
        "size-8 text-sm",
        !me && "border-ink-700 bg-ink-800 text-foreground",
      )}
    />
  );
}

interface SettlementPaymentRowProps {
  readonly payment: SettlementPayment;
  readonly members: readonly Member[];
  readonly meId: number;
  /** Called with the confirmed payment, which then leaves the open list. */
  readonly onConfirmed: (payment: SettlementPayment) => void;
}

/** One transfer of the settlement. Only transfers that involve me carry actions (GEM-06). */
export function SettlementPaymentRow({
  payment,
  members,
  meId,
  onConfirmed,
}: SettlementPaymentRowProps): JSX.Element {
  const { t, i18n } = useTranslation();
  const statusRef = useRef<HTMLParagraphElement>(null);
  const nameOf = useMemberName(members, meId);
  const iPay = payment.from_user_id === meId;
  const iReceive = payment.to_user_id === meId;
  const statusId = `settlement-payment-${String(payment.id)}-status`;

  return (
    <li
      className={cn(
        "flex flex-col gap-2.5 rounded-md border p-3",
        iPay || iReceive ? "border-brand-700" : "border-ink-800",
      )}
    >
      <div className="flex items-center gap-2.5">
        <PersonAvatar name={nameOf(payment.from_user_id)} me={iPay} />
        <ArrowRightIcon aria-hidden="true" className="shrink-0 text-primary" />
        <PersonAvatar name={nameOf(payment.to_user_id)} me={iReceive} />
        <div className="min-w-0 flex-1">
          <p className="text-sm break-words">
            {t("sharedAccounts.settlement.route", {
              from: nameOf(payment.from_user_id),
              to: nameOf(payment.to_user_id),
            })}
          </p>
          <p
            ref={statusRef}
            id={statusId}
            tabIndex={-1}
            className="rounded-md text-xs text-muted-foreground focus-visible:ring-2 focus-visible:ring-ring"
          >
            {t(statusKey(payment, iPay, iReceive))}
          </p>
        </div>
        <p className="shrink-0 text-lg font-medium text-brand-200 tabular-nums">
          {formatCents(
            payment.amount_cents,
            toSupportedLanguage(i18n.resolvedLanguage),
          )}
        </p>
      </div>
      {iPay && payment.paypal_me_url !== null ? (
        <PayPalLink url={payment.paypal_me_url} />
      ) : null}
      {iPay && payment.paid_at === null ? (
        <div className="flex flex-wrap gap-2">
          <MarkPaidButton
            paymentId={payment.id}
            describedBy={statusId}
            onMarked={() => {
              statusRef.current?.focus();
            }}
          />
        </div>
      ) : null}
      {iReceive ? (
        <div className="flex flex-wrap gap-2">
          <ConfirmButton
            paymentId={payment.id}
            describedBy={statusId}
            waiting={payment.paid_at === null}
            onConfirmed={onConfirmed}
          />
        </div>
      ) : null}
    </li>
  );
}
