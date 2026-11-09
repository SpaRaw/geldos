import type { JSX } from "react";
import { Controller, useWatch, type UseFormReturn } from "react-hook-form";
import { useTranslation } from "react-i18next";

import { OptionGroup } from "@/features/ledger/OptionGroup";
import type {
  SharedAccount,
  SharedTransaction,
} from "@/features/shared-accounts/api";
import type { ExpenseInputValues } from "@/features/shared-accounts/expenseSchema";
import { usePot } from "@/features/shared-accounts/potQueries";
import { toSupportedLanguage } from "@/i18n";
import { parseAmountToCents } from "@/lib/money";

interface FieldProps {
  readonly form: UseFormReturn<ExpenseInputValues>;
}

const OPEN = "open";
const POT = "pot";

/** What the payer chips hold: a member id, "open" while nobody has claimed the expense yet, or "pot" (GEM-17). */
function payerValue(payer: number | null, fromPot: boolean): string {
  if (fromPot) {
    return POT;
  }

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

/** What an entry does to the pot balance: income raises it, an expense lowers it. */
function potEffect(type: ExpenseInputValues["type"], cents: number): number {
  return type === "income" ? cents : -cents;
}

/**
 * GEM-17, GEM-20: what the pot as payer means, and a warning when this booking takes it below zero. Saving stays
 * possible. An edited pot entry is already in the balance, so its old amount is given back first.
 */
function PotHint({
  form,
  balanceCents,
  entry,
}: FieldProps & {
  readonly balanceCents: number;
  readonly entry: SharedTransaction | null;
}): JSX.Element {
  const { t, i18n } = useTranslation();
  const lang = toSupportedLanguage(i18n.resolvedLanguage);
  const [amount, type] = useWatch({
    control: form.control,
    name: ["amount_cents", "type"],
  });
  const cents = parseAmountToCents(amount, lang) ?? 0;
  const before =
    entry?.paid_from_pot === true
      ? balanceCents - potEffect(entry.type, entry.amount_cents)
      : balanceCents;

  return (
    <>
      <p className="text-xs text-muted-foreground">
        {t("sharedAccounts.expense.potPayerHint")}
      </p>
      {before + potEffect(type, cents) < 0 ? (
        <p className="text-sm text-destructive">
          {t("sharedAccounts.expense.potGoesNegative")}
        </p>
      ) : null}
    </>
  );
}

/**
 * Who paid. An expense may leave the payer open for a member to claim later (GEM-10). Once claimed, the payer
 * is fixed: the claimer gives the claim back instead (GEM-13). While the pot is active it can pay too (GEM-17). A rule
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
  const pot = usePot(account.id);
  const [payer, fromPot, type, repeat] = useWatch({
    control: form.control,
    name: ["paid_by", "paid_from_pot", "type", "repeat"],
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
  const potActive = pot.data?.active === true;

  if (potActive) {
    options.push({ value: POT, label: t("sharedAccounts.expense.potPayer") });
  }
  if (type === "expense" && !repeat) {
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
            value={payerValue(field.value, fromPot)}
            onChange={(value) => {
              form.setValue("paid_from_pot", value === POT);
              if (value !== String(meId)) {
                form.setValue("mirror_account_id", "");
              }
              field.onChange(
                value === OPEN || value === POT ? null : Number(value),
              );
            }}
          />
        )}
      />
      {fromPot ? (
        <PotHint
          form={form}
          balanceCents={pot.data?.balance_cents ?? 0}
          entry={entry}
        />
      ) : (
        <PayerHint payer={payer} account={account} meId={meId} />
      )}
    </div>
  );
}
