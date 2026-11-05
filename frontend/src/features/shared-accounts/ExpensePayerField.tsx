import type { JSX } from "react";
import { Controller, useWatch, type UseFormReturn } from "react-hook-form";
import { useTranslation } from "react-i18next";

import { OptionGroup } from "@/features/ledger/OptionGroup";
import type { SharedAccount } from "@/features/shared-accounts/api";
import type { ExpenseInputValues } from "@/features/shared-accounts/expenseSchema";

interface FieldProps {
  readonly form: UseFormReturn<ExpenseInputValues>;
}

const OPEN = "open";

/** What the payer chips hold: a member id, or "open" while nobody has claimed the expense yet. */
function payerValue(payer: number | null): string {
  return payer === null ? OPEN : String(payer);
}

function PayerHint({
  payer,
  account,
  meId,
}: {
  readonly payer: number | null;
  readonly account: SharedAccount;
  readonly meId: number;
}): JSX.Element | null {
  const { t } = useTranslation();

  if (payer === null) {
    return (
      <p className="text-xs text-muted-foreground">
        {t("sharedAccounts.expense.openPayerHint")}
      </p>
    );
  }

  const other = account.members.find(
    (member) => member.id === payer && member.id !== meId,
  );

  return other === undefined ? null : (
    <p className="text-xs text-muted-foreground">
      {t("sharedAccounts.expense.otherPaid", { name: other.username })}
    </p>
  );
}

/**
 * Who paid. An expense may leave the payer open for a member to claim later (GEM-10). Once claimed, the payer
 * is fixed: the claimer gives the claim back instead (GEM-13).
 */
export function PayerField({
  form,
  account,
  meId,
  claimed,
}: FieldProps & {
  readonly account: SharedAccount;
  readonly meId: number;
  readonly claimed: boolean;
}): JSX.Element {
  const { t } = useTranslation();
  const payer = useWatch({ control: form.control, name: "paid_by" });
  const type = useWatch({ control: form.control, name: "type" });

  if (claimed) {
    return (
      <div className="flex flex-col gap-2">
        <p className="text-sm font-medium">
          {t("sharedAccounts.expense.paidBy")}
        </p>
        <p className="text-xs text-muted-foreground">
          {t("sharedAccounts.expense.claimedByYou")}
        </p>
      </div>
    );
  }

  const members = account.members.map((member) => ({
    value: String(member.id),
    label:
      member.id === meId ? t("sharedAccounts.expense.me") : member.username,
  }));

  return (
    <div className="flex flex-col gap-2">
      <Controller
        control={form.control}
        name="paid_by"
        render={({ field }) => (
          <OptionGroup
            label={t("sharedAccounts.expense.paidBy")}
            variant="chips"
            options={
              type === "expense"
                ? [
                    ...members,
                    {
                      value: OPEN,
                      label: t("sharedAccounts.expense.openPayer"),
                    },
                  ]
                : members
            }
            value={payerValue(field.value)}
            onChange={(value) => {
              field.onChange(value === OPEN ? null : Number(value));
            }}
          />
        )}
      />
      <PayerHint payer={payer} account={account} meId={meId} />
    </div>
  );
}
