import { useState, type JSX } from "react";
import { Controller, type UseFormReturn } from "react-hook-form";
import { useTranslation } from "react-i18next";

import { CategoryControl } from "@/components/form/CategoryControl";
import { PendingButton } from "@/components/form/PendingButton";
import { TextField } from "@/components/form/TextField";
import { ReceiptPreview, ScanHint } from "@/components/receipt/ReceiptReview";
import { ReceiptScanButton } from "@/components/receipt/ReceiptScanButton";
import { Button } from "@/components/ui/button";
import {
  Form,
  FormField,
  FormItem,
  FormLabel,
  FormMessage,
} from "@/components/ui/form";
import { AmountField } from "@/features/accounts/AmountField";
import { OptionGroup } from "@/features/ledger/OptionGroup";
import { receiptValues } from "@/features/ledger/receiptValues";
import type { SharedTransaction } from "@/features/shared-accounts/api";
import { PayerField } from "@/features/shared-accounts/ExpensePayerField";
import { CardPayerHints } from "@/features/shared-accounts/SharedCardScan";
import { useSharedCardScan } from "@/features/shared-accounts/useSharedCardScan";
import { SharedRepeatFields } from "@/features/shared-accounts/SharedRepeatFields";
import { ExpenseSplitSection } from "@/features/shared-accounts/ExpenseSplitSection";
import type { ExpenseInputValues } from "@/features/shared-accounts/expenseSchema";
import {
  useExpenseForm,
  type ExpenseFormOptions,
} from "@/features/shared-accounts/useExpenseForm";
import { toSupportedLanguage } from "@/i18n";
import type { ReceiptScan } from "@/lib/receipt/scan";

const types = ["expense", "income"] as const;

const primaryOutline =
  "min-h-11 flex-1 border-primary bg-transparent text-brand-300 hover:bg-primary/10 active:bg-primary/20 dark:bg-transparent dark:hover:bg-primary/10";

interface FormProps extends ExpenseFormOptions {
  readonly onDelete: () => void;
  /** Hidden while the delete confirmation is shown; the typed input stays. */
  readonly hidden: boolean;
}

interface FieldProps {
  readonly form: UseFormReturn<ExpenseInputValues>;
}

/** Income always has a payer, so switching to it replaces an open payer with me (GEM-10). */
function TypeField({
  form,
  meId,
}: FieldProps & { readonly meId: number }): JSX.Element {
  const { t } = useTranslation();

  return (
    <Controller
      control={form.control}
      name="type"
      render={({ field }) => (
        <OptionGroup
          label={t("ledger.fields.type")}
          variant="segmented"
          options={types.map((type) => ({
            value: type,
            label: t(`ledger.types.${type}`),
          }))}
          value={field.value}
          onChange={(value) => {
            const type = types.find((option) => option === value) ?? "expense";
            field.onChange(type);
            if (
              type === "income" &&
              form.getValues("paid_by") === null &&
              !form.getValues("paid_from_pot")
            ) {
              form.setValue("paid_by", meId);
            }
          }}
        />
      )}
    />
  );
}

function CategoryField({
  form,
  transaction,
}: FieldProps & {
  readonly transaction: SharedTransaction | null;
}): JSX.Element {
  const { t } = useTranslation();

  return (
    <FormField
      control={form.control}
      name="category_id"
      render={({ field }) => (
        <FormItem>
          <FormLabel>{t("ledger.fields.category")}</FormLabel>
          <CategoryControl
            value={field.value}
            onChange={field.onChange}
            onBlur={field.onBlur}
            {...(transaction === null
              ? {}
              : { initialName: transaction.category.name })}
          />
          <FormMessage />
        </FormItem>
      )}
    />
  );
}

/** Save (and, for an existing entry, delete) pinned to the bottom of the scrolling sheet. */
function FormFooter({
  editing,
  canSave,
  pending,
  onDelete,
}: {
  readonly editing: boolean;
  readonly canSave: boolean;
  readonly pending: boolean;
  readonly onDelete: () => void;
}): JSX.Element {
  const { t } = useTranslation();

  return (
    <div className="sticky bottom-0 -mx-4 -mb-4 flex gap-2 bg-card px-4 pt-2 pb-4">
      {editing ? (
        <Button
          type="button"
          variant="outline"
          className="min-h-11 flex-1 text-destructive"
          onClick={onDelete}
        >
          {t("sharedAccounts.expense.delete.action")}
        </Button>
      ) : null}
      <PendingButton
        type="submit"
        variant="outline"
        className={primaryOutline}
        disabled={!canSave}
        pending={pending}
      >
        {t("sharedAccounts.expense.submit")}
      </PendingButton>
    </div>
  );
}

/** OCR-05: a new group expense can start from a scanned receipt. Its values replace what the form holds. */
function ScanReceipt({
  form,
  onScanned,
}: FieldProps & {
  readonly onScanned: (scan: ReceiptScan) => void;
}): JSX.Element {
  const { i18n } = useTranslation();

  return (
    <ReceiptScanButton
      onScanned={(scan) => {
        const values = receiptValues(
          scan,
          toSupportedLanguage(i18n.resolvedLanguage),
        );
        form.setValue("type", "expense");
        form.setValue("amount_cents", values.amount_cents);
        form.setValue("description", values.description);
        form.setValue("booked_on", values.booked_on);
        onScanned(scan);
      }}
    />
  );
}

/** Book (or change) a group expense: amount, category, payer and the split between the members. */
export function SharedExpenseForm(props: FormProps): JSX.Element {
  const { t } = useTranslation();
  const { account, meId, transaction, onDelete, hidden } = props;
  const { form, split, submit } = useExpenseForm(props);
  const card = useSharedCardScan({ form, account, meId, preset: props.preset });
  const [scan, setScan] = useState<ReceiptScan | null>(
    props.preset?.scan ?? null,
  );

  return (
    <Form {...form}>
      <form
        noValidate
        hidden={hidden}
        className="flex flex-col gap-4"
        onSubmit={submit}
      >
        {transaction === null ? (
          <ScanReceipt
            form={form}
            onScanned={(next) => {
              setScan(next);
              card.onScanned(next);
            }}
          />
        ) : null}
        <ReceiptPreview scan={scan} />
        <TypeField form={form} meId={meId} />
        <AmountField
          control={form.control}
          name="amount_cents"
          label={t("ledger.fields.amount")}
          placeholder={t("ledger.fields.amountPlaceholder")}
          inputClassName="h-auto py-2 text-4xl font-medium placeholder:text-ink-400 md:text-4xl"
        />
        <ScanHint scan={scan} field="totalCents" />
        <TextField
          control={form.control}
          name="description"
          label={t("ledger.fields.description")}
          autoComplete="off"
        />
        <ScanHint scan={scan} field="merchant" />
        <CategoryField form={form} transaction={transaction} />
        {transaction === null ? (
          <SharedRepeatFields form={form} meId={meId} />
        ) : (
          <TextField
            control={form.control}
            name="booked_on"
            type="date"
            label={t("ledger.fields.date")}
          />
        )}
        <ScanHint scan={scan} field="bookedOn" />
        <PayerField
          form={form}
          account={account}
          meId={meId}
          entry={transaction}
        />
        <CardPayerHints form={form} meId={meId} card={card} />
        <ExpenseSplitSection
          form={form}
          members={account.members}
          meId={meId}
          split={split}
        />
        <FormFooter
          editing={transaction !== null}
          canSave={split.complete}
          pending={form.formState.isSubmitting}
          onDelete={onDelete}
        />
      </form>
    </Form>
  );
}
