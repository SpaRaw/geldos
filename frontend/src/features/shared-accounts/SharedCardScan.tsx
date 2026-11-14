import type { JSX } from "react";
import { Controller, useWatch, type UseFormReturn } from "react-hook-form";
import { useTranslation } from "react-i18next";

import { CardHint } from "@/components/receipt/ReceiptReview";
import { useAccounts } from "@/features/accounts/queries";
import { OptionGroup } from "@/features/ledger/OptionGroup";
import type { ExpenseInputValues } from "@/features/shared-accounts/expenseSchema";
import type { SharedCardScan } from "@/features/shared-accounts/useSharedCardScan";

type Form = UseFormReturn<ExpenseInputValues>;

/** The account that gets this expense's mirror, shown once a scanned card chose it. The user can change it (OCR-04). */
function MirrorAccountField({
  form,
  meId,
  matchedAccountId,
}: {
  readonly form: Form;
  readonly meId: number;
  readonly matchedAccountId: string | null;
}): JSX.Element | null {
  const { t } = useTranslation();
  const accounts = useAccounts(false).data ?? [];
  const [mirror, payer] = useWatch({
    control: form.control,
    name: ["mirror_account_id", "paid_by"],
  });

  if (mirror === "" || payer !== meId) {
    return null;
  }

  return (
    <div className="flex flex-col gap-2">
      <Controller
        control={form.control}
        name="mirror_account_id"
        render={({ field }) => (
          <OptionGroup
            label={t("sharedAccounts.expense.mirrorAccount")}
            variant="chips"
            options={accounts.map((own) => ({
              value: String(own.id),
              label: own.name,
            }))}
            value={field.value}
            onChange={field.onChange}
          />
        )}
      />
      <CardHint shown={mirror === matchedAccountId} />
    </div>
  );
}

/** OCR-07: my account for the mirror, chosen by the scanned card. */
export function CardPayerHints({
  form,
  meId,
  card,
}: {
  readonly form: Form;
  readonly meId: number;
  readonly card: SharedCardScan;
}): JSX.Element {
  return (
    <MirrorAccountField
      form={form}
      meId={meId}
      matchedAccountId={card.matchedAccountId}
    />
  );
}
