import type { JSX } from "react";
import { Controller, useWatch, type UseFormReturn } from "react-hook-form";
import { useTranslation } from "react-i18next";

import { CategoryControl } from "@/components/form/CategoryControl";
import { PendingButton } from "@/components/form/PendingButton";
import { TextField } from "@/components/form/TextField";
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
import type {
  SharedAccount,
  SharedTransaction,
} from "@/features/shared-accounts/api";
import { ExpenseSplitSection } from "@/features/shared-accounts/ExpenseSplitSection";
import type { ExpenseInputValues } from "@/features/shared-accounts/expenseSchema";
import {
  useExpenseForm,
  type ExpenseFormOptions,
} from "@/features/shared-accounts/useExpenseForm";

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
            if (type === "income" && form.getValues("paid_by") === null) {
              form.setValue("paid_by", meId);
            }
          }}
        />
      )}
    />
  );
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
function PayerField({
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

/** Book (or change) a group expense: amount, category, payer and the split between the members. */
export function SharedExpenseForm(props: FormProps): JSX.Element {
  const { t } = useTranslation();
  const { account, meId, transaction, onDelete, hidden } = props;
  const { form, split, submit } = useExpenseForm(props);

  return (
    <Form {...form}>
      <form
        noValidate
        hidden={hidden}
        className="flex flex-col gap-4"
        onSubmit={submit}
      >
        <TypeField form={form} meId={meId} />
        <AmountField
          control={form.control}
          name="amount_cents"
          label={t("ledger.fields.amount")}
          placeholder={t("ledger.fields.amountPlaceholder")}
          inputClassName="h-auto py-2 text-4xl font-medium placeholder:text-ink-400 md:text-4xl"
        />
        <TextField
          control={form.control}
          name="description"
          label={t("ledger.fields.description")}
          autoComplete="off"
        />
        <CategoryField form={form} transaction={transaction} />
        <TextField
          control={form.control}
          name="booked_on"
          type="date"
          label={t("ledger.fields.date")}
        />
        <PayerField
          form={form}
          account={account}
          meId={meId}
          claimed={transaction?.claimed === true}
        />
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
