import {
  useEffect,
  useMemo,
  useRef,
  type JSX,
  type RefObject,
  type SubmitEvent,
} from "react";
import {
  Controller,
  useForm,
  type Control,
  type Path,
  type UseFormReturn,
} from "react-hook-form";
import { useTranslation } from "react-i18next";
import { toast } from "sonner";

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
import type { Account } from "@/features/accounts/api";
import type { AccountTransaction } from "@/features/accounts/transactionsApi";
import {
  editDefaults,
  editTransactionSchema,
  withChangedPayment,
  type EditInputValues,
} from "@/features/ledger/editSchema";
import { primaryOutline } from "@/features/ledger/formStyles";
import { PaymentOptions } from "@/features/ledger/PaymentOptions";
import { OptionGroup } from "@/features/ledger/OptionGroup";
import { useUpdateTransaction } from "@/features/ledger/queries";
import { accountRows } from "@/features/ledger/accountRows";
import { DetailList } from "@/features/ledger/TransactionDetails";
import { toSupportedLanguage } from "@/i18n";
import { zodInputResolver } from "@/lib/forms/zodInputResolver";
import { handleSubmitError } from "@/lib/forms/handleSubmitError";
import { cn } from "@/lib/utils";

interface EditTransactionFormProps {
  readonly transaction: AccountTransaction;
  readonly accounts: readonly Account[];
  /** Hidden (not unmounted) while the delete confirmation shows, so the typed input stays. */
  readonly hidden: boolean;
  readonly onDelete: () => void;
  readonly onDone: () => void;
}

const fields: readonly Path<EditInputValues>[] = [
  "type",
  "amount_cents",
  "booked_on",
  "description",
  "category_id",
  "payment_method",
  "card_digits",
];

/** An income can become an expense and back; a transfer keeps its type. */
const types = ["expense", "income"] as const;

function useEditForm(
  transaction: AccountTransaction,
  onDone: () => void,
): {
  readonly form: UseFormReturn<EditInputValues>;
  readonly submit: (event: SubmitEvent<HTMLFormElement>) => void;
} {
  const { t, i18n } = useTranslation();
  const language = toSupportedLanguage(i18n.resolvedLanguage);
  const schema = useMemo(() => editTransactionSchema(language), [language]);
  const update = useUpdateTransaction();
  const form = useForm<EditInputValues>({
    resolver: zodInputResolver(schema),
    defaultValues: editDefaults(transaction, language),
  });

  const onSubmit = async (input: EditInputValues): Promise<void> => {
    // The resolver validated `input`; parsing again yields the typed values.
    const parsed = schema.safeParse(input);
    if (!parsed.success) {
      return;
    }

    try {
      await update.mutateAsync({
        id: transaction.id,
        fields: withChangedPayment(
          parsed.data,
          editDefaults(transaction, language),
        ),
      });
      toast.success(t("ledger.edit.success"));
      onDone();
    } catch (error) {
      // The sheet stays open with everything the user typed.
      handleSubmitError(error, form.setError, fields);
    }
  };

  return {
    form,
    submit: (event) => void form.handleSubmit(onSubmit)(event),
  };
}

function TypeField({
  control,
}: {
  readonly control: Control<EditInputValues>;
}): JSX.Element {
  const { t } = useTranslation();

  return (
    <Controller
      control={control}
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
            field.onChange(types.find((type) => type === value) ?? "expense");
          }}
        />
      )}
    />
  );
}

function CategoryField({
  control,
  initialName,
}: {
  readonly control: Control<EditInputValues>;
  readonly initialName: string | undefined;
}): JSX.Element {
  const { t } = useTranslation();

  return (
    <FormField
      control={control}
      name="category_id"
      render={({ field }) => (
        <FormItem>
          <FormLabel>{t("ledger.fields.category")}</FormLabel>
          <CategoryControl
            value={field.value}
            onChange={field.onChange}
            onBlur={field.onBlur}
            {...(initialName === undefined ? {} : { initialName })}
          />
          <FormMessage />
        </FormItem>
      )}
    />
  );
}

function PaymentField({
  form,
  cards,
}: {
  readonly form: UseFormReturn<EditInputValues>;
  readonly cards: readonly string[];
}): JSX.Element {
  const { errors } = form.formState;

  return (
    <PaymentOptions
      choice={{
        method: form.watch("payment_method"),
        digits: form.watch("card_digits"),
      }}
      cards={cards}
      error={errors.card_digits?.message ?? errors.payment_method?.message}
      onChange={(choice) => {
        form.setValue("payment_method", choice.method, { shouldDirty: true });
        form.setValue("card_digits", choice.digits, { shouldDirty: true });
        form.clearErrors(["payment_method", "card_digits"]);
      }}
    />
  );
}

/** Delete and save pinned to the bottom of the scrolling sheet. */
function EditFooter({
  pending,
  deleteRef,
  onDelete,
}: {
  readonly pending: boolean;
  readonly deleteRef: RefObject<HTMLButtonElement | null>;
  readonly onDelete: () => void;
}): JSX.Element {
  const { t } = useTranslation();

  return (
    <div className="sticky bottom-0 -mx-4 -mb-4 flex gap-2 bg-card px-4 pt-2 pb-4">
      <Button
        ref={deleteRef}
        type="button"
        variant="outline"
        className="min-h-11 flex-1 text-destructive hover:text-destructive"
        onClick={onDelete}
      >
        {t("ledger.edit.delete.action")}
      </Button>
      <PendingButton
        type="submit"
        variant="outline"
        className={cn(primaryOutline, "flex-1")}
        pending={pending}
      >
        {t("ledger.edit.submit")}
      </PendingButton>
    </div>
  );
}

/** The quick-add fields, prefilled with a transaction. Save sends a `PATCH`; its accounts are shown, not editable. */
export function EditTransactionForm({
  transaction,
  accounts,
  hidden,
  onDelete,
  onDone,
}: EditTransactionFormProps): JSX.Element {
  const { t } = useTranslation();
  const { form, submit } = useEditForm(transaction, onDone);
  const transfer = transaction.type === "transfer";
  const deleteRef = useRef<HTMLButtonElement>(null);
  const wasHiddenRef = useRef(hidden);

  // Back from the delete confirmation: focus returns to the button that opened it.
  useEffect(() => {
    if (wasHiddenRef.current && !hidden) {
      deleteRef.current?.focus();
    }
    wasHiddenRef.current = hidden;
  }, [hidden]);

  return (
    <Form {...form}>
      <form
        noValidate
        hidden={hidden}
        className="flex flex-col gap-4"
        onSubmit={submit}
      >
        {transfer ? null : <TypeField control={form.control} />}
        <AmountField
          control={form.control}
          name="amount_cents"
          label={t("ledger.fields.amount")}
          inputClassName="h-auto py-2 text-4xl md:text-4xl"
        />
        {transfer ? null : (
          <CategoryField
            control={form.control}
            initialName={transaction.category?.name}
          />
        )}
        <TextField
          control={form.control}
          name="description"
          label={t("ledger.fields.description")}
          autoComplete="off"
        />
        <TextField
          control={form.control}
          name="booked_on"
          type="date"
          label={t("ledger.fields.date")}
        />
        {transfer ? null : (
          <PaymentField
            form={form}
            cards={
              accounts.find((a) => a.id === transaction.account_id)
                ?.card_digits ?? []
            }
          />
        )}
        <DetailList rows={accountRows(transaction, accounts, t)} />
        <EditFooter
          pending={form.formState.isSubmitting}
          deleteRef={deleteRef}
          onDelete={onDelete}
        />
      </form>
    </Form>
  );
}
