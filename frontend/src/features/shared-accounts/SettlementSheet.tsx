import { useEffect, useRef, useState, type JSX, type ReactNode } from "react";
import { useTranslation } from "react-i18next";

import { BottomSheet } from "@/components/BottomSheet";
import { Button } from "@/components/ui/button";
import { Dialog, DialogTrigger } from "@/components/ui/dialog";
import { Skeleton } from "@/components/ui/skeleton";
import type { SharedAccount } from "@/features/shared-accounts/groupApi";
import { SettlementDoneList } from "@/features/shared-accounts/SettlementDoneList";
import { SettlementPaymentRow } from "@/features/shared-accounts/SettlementPaymentRow";
import type { SettlementPayment } from "@/features/shared-accounts/settlementApi";
import { validationMessage } from "@/features/shared-accounts/settlementMessages";
import {
  useOpenSettlementPayments,
  useStartSettlement,
} from "@/features/shared-accounts/settlementQueries";

type Start = ReturnType<typeof useStartSettlement>;

interface BodyProps {
  readonly account: SharedAccount;
  readonly meId: number;
  readonly start: Start;
}

interface StartFailureProps {
  readonly error: unknown;
  readonly retry: () => void;
}

function StartFailure({ error, retry }: StartFailureProps): JSX.Element {
  const { t } = useTranslation();
  const serverMessage = validationMessage(error);

  // A 422 states a fact (nothing to settle, payments still open); asking again would not change it.
  if (serverMessage !== null) {
    return <p role="alert">{serverMessage}</p>;
  }

  return (
    <div className="flex flex-col items-start gap-2">
      <p role="alert">{t("sharedAccounts.settlement.loadError")}</p>
      <Button type="button" variant="outline" className="h-11" onClick={retry}>
        {t("common.retry")}
      </Button>
    </div>
  );
}

function SettlementBody({ account, meId, start }: BodyProps): JSX.Element {
  const { t } = useTranslation();
  const payments = useOpenSettlementPayments(account.id);
  // The body lives as long as the sheet is open, so these lines last one visit.
  const [done, setDone] = useState<readonly SettlementPayment[]>([]);

  const doneRef = useRef<HTMLUListElement>(null);

  useEffect(() => {
    if (done.length > 0) {
      doneRef.current?.focus();
    }
  }, [done.length]);

  if (start.isError) {
    return (
      <StartFailure
        error={start.error}
        retry={() => {
          start.mutate();
        }}
      />
    );
  }

  if (start.isPending || payments.data === undefined) {
    return (
      <div className="flex flex-col gap-3" data-testid="settlement-skeleton">
        <Skeleton className="h-6 w-56" />
        <Skeleton className="h-24 w-full" />
        <Skeleton className="h-24 w-full" />
      </div>
    );
  }

  return (
    <>
      <p className="text-sm text-muted-foreground">
        {payments.data.length === 0
          ? t("sharedAccounts.group.allSettled")
          : t("sharedAccounts.group.transfers", {
              count: payments.data.length,
            })}
      </p>
      {payments.data.length === 0 ? null : (
        <ul
          aria-label={t("sharedAccounts.settlement.listLabel")}
          className="flex flex-col gap-3"
        >
          {payments.data.map((payment) => (
            <SettlementPaymentRow
              key={payment.id}
              payment={payment}
              members={account.members}
              meId={meId}
              onConfirmed={(confirmed) => {
                setDone((lines) => [...lines, confirmed]);
              }}
            />
          ))}
        </ul>
      )}
      <SettlementDoneList
        payments={done}
        listRef={doneRef}
        members={account.members}
        meId={meId}
      />
    </>
  );
}

interface SettlementSheetProps {
  readonly account: SharedAccount;
  readonly meId: number;
  /** The button that opens the sheet (rendered through `DialogTrigger asChild`). */
  readonly trigger: ReactNode;
}

/**
 * Settlement sheet (design 2h, GEM-06, GEM-07). Opening it shows the payments that are already open, else it
 * calculates the settlement. The payer marks a payment as paid, the recipient confirms the receipt.
 */
export function SettlementSheet({
  account,
  meId,
  trigger,
}: SettlementSheetProps): JSX.Element {
  const { t } = useTranslation();
  const [open, setOpen] = useState(false);
  const start = useStartSettlement(account.id);

  return (
    <Dialog
      open={open}
      onOpenChange={(next) => {
        setOpen(next);
        if (next) {
          start.mutate();
        }
      }}
    >
      <DialogTrigger asChild>{trigger}</DialogTrigger>
      <BottomSheet
        title={t("sharedAccounts.settlement.title", { name: account.name })}
      >
        <SettlementBody account={account} meId={meId} start={start} />
      </BottomSheet>
    </Dialog>
  );
}
