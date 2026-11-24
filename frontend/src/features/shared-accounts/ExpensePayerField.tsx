import type { JSX } from "react";
import { Controller, useWatch, type UseFormReturn } from "react-hook-form";
import { useTranslation } from "react-i18next";

import { OptionGroup } from "@/features/ledger/OptionGroup";
import type { SharedAccount } from "@/features/shared-accounts/groupApi";
import type { SharedTransaction } from "@/features/shared-accounts/transactionsApi";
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

/** A card or the group fixes who paid: shown, not chosen. */
function FixedPayer({
  method,
  payer,
  options,
  account,
  meId,
}: {
  readonly method: string;
  readonly payer: number | null;
  readonly options: readonly { value: string; label: string }[];
  readonly account: SharedAccount;
  readonly meId: number;
}): JSX.Element {
  const { t } = useTranslation();
  const label =
    method === "shared_transfer" || method === "group_card"
      ? t("sharedAccounts.expense.paidByGroup")
      : (options.find((option) => option.value === payerValue(payer))?.label ??
        "");

  return (
    <div className="flex flex-col gap-2">
      <p className="text-sm font-medium">
        {t("sharedAccounts.expense.paidBy")}
      </p>
      <p className="text-sm">{label}</p>
      {payer === null ? null : (
        <PayerHint payer={payer} account={account} meId={meId} />
      )}
    </div>
  );
}

/**
 * Who paid. An expense may leave the payer open for a member to claim later (GEM-10). Once claimed, the payer
 * is fixed: the claimer gives the claim back instead (GEM-13). A rule
 * always needs a payer, so a repeating entry offers no open payer.
 */
export function PayerField({
  form,
  account,
  meId,
  entry,
}: FieldProps & {
  readonly account: SharedAccount;
  readonly meId: number;
  readonly entry: SharedTransaction | null;
}): JSX.Element {
  const { t } = useTranslation();
  const [payer, type, repeat, method] = useWatch({
    control: form.control,
    name: ["paid_by", "type", "repeat", "payment_method"],
  });

  if (entry?.claimed === true) {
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

  const options = account.members.map((member) => ({
    value: String(member.id),
    label:
      member.id === meId ? t("sharedAccounts.expense.me") : member.username,
  }));

  if (method !== "cash" && method !== "private_transfer") {
    return (
      <FixedPayer
        method={method}
        payer={payer}
        options={options}
        account={account}
        meId={meId}
      />
    );
  }
  if (type === "expense" && !repeat && method === "cash") {
    options.push({ value: OPEN, label: t("sharedAccounts.expense.openPayer") });
  }

  return (
    <div className="flex flex-col gap-2">
      <Controller
        control={form.control}
        name="paid_by"
        render={({ field }) => (
          <OptionGroup
            label={t("sharedAccounts.expense.paidBy")}
            variant="chips"
            options={options}
            value={payerValue(field.value)}
            onChange={(value) => {
              if (value !== String(meId)) {
                form.setValue("mirror_account_id", "");
              }
              field.onChange(value === OPEN ? null : Number(value));
            }}
          />
        )}
      />
      <PayerHint payer={payer} account={account} meId={meId} />
    </div>
  );
}
