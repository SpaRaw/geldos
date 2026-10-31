import { useEffect, useMemo, type JSX } from "react";
import { Controller, useForm, type UseFormReturn } from "react-hook-form";
import { useTranslation } from "react-i18next";
import { toast } from "sonner";

import { BottomSheet } from "@/components/BottomSheet";
import { CategoryCombobox } from "@/components/CategoryCombobox";
import { PendingButton } from "@/components/form/PendingButton";
import { TextField } from "@/components/form/TextField";
import { Dialog } from "@/components/ui/dialog";
import {
  Form,
  FormField,
  FormItem,
  FormLabel,
  FormMessage,
  useFormField,
} from "@/components/ui/form";
import { AmountField } from "@/features/accounts/AmountField";
import { useAccounts } from "@/features/accounts/queries";
import { useCreateRecurring } from "@/features/accounts/recurringQueries";
import { AccountChips } from "@/features/ledger/AccountChips";
import { OptionGroup } from "@/features/ledger/OptionGroup";
import { DateAndRepeatFields } from "@/features/ledger/RepeatFields";
import { quickAddFailed } from "@/features/ledger/quickAddSubmitError";
import { useBook } from "@/features/ledger/queries";
import {
  repeatDefaults,
  transactionSchema,
  type TransactionInputValues,
} from "@/features/ledger/schemas";
import { toSupportedLanguage } from "@/i18n";
import { zodInputResolver } from "@/lib/forms/zodInputResolver";

interface QuickAddSheetProps {
  readonly open: boolean;
  readonly onOpenChange: (open: boolean) => void;
  /** Type and accounts the form starts with, e.g. Umbuchung from the accounts page. Read when the sheet opens. */
  readonly preset?: QuickAddPreset | undefined;
}

const fields = [
  "type",
  "amount_cents",
  "booked_on",
  "description",
  "category_id",
  "account_id",
  "to_account_id",
  "interval",
  "end_on",
] as const;

const types = ["expense", "income", "transfer"] as const;

const primaryOutline =
  "min-h-11 border-primary bg-transparent text-primary hover:bg-primary/10 active:bg-primary/20 dark:bg-transparent dark:hover:bg-primary/10";

/** Bottom sheet to book an income, expense or transfer. Its form unmounts on close, so every open starts with the defaults (or the preset). */
export function QuickAddSheet({
  open,
  onOpenChange,
  preset,
}: QuickAddSheetProps): JSX.Element {
  const { t } = useTranslation();

  return (
    <Dialog open={open} onOpenChange={onOpenChange}>
      <BottomSheet title={t("ledger.quickAdd.title")}>
        <QuickAddForm
          preset={preset}
          onDone={() => {
            onOpenChange(false);
          }}
        />
      </BottomSheet>
    </Dialog>
  );
}

/**
 * Selects the main account (else the first one) once the accounts are loaded, unless one is chosen already.
 * An account preset as transfer target (savings goal) is not taken as source.
 */
function useDefaultAccount(form: UseFormReturn<TransactionInputValues>): void {
  const accounts = useAccounts(false).data;
  const { getValues, setValue } = form;

  useEffect(() => {
    if (accounts === undefined || getValues("account_id") !== "") {
      return;
    }
    const target = getValues("to_account_id");
    const candidates = accounts.filter(
      (account) => String(account.id) !== target,
    );
    const preferred =
      candidates.find((account) => account.is_main) ?? candidates[0];
    if (preferred !== undefined) {
      setValue("account_id", String(preferred.id));
    }
  }, [accounts, getValues, setValue]);
}

function CategoryControl({
  value,
  onChange,
  onBlur,
}: {
  readonly value: number | null;
  readonly onChange: (id: number | null) => void;
  readonly onBlur: () => void;
}): JSX.Element {
  const { error, formItemId, formMessageId } = useFormField();

  return (
    <CategoryCombobox
      id={formItemId}
      value={value}
      onChange={onChange}
      onBlur={onBlur}
      invalid={error !== undefined}
      {...(error === undefined ? {} : { "aria-describedby": formMessageId })}
    />
  );
}

function CategoryField({
  form,
}: {
  readonly form: UseFormReturn<TransactionInputValues>;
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
          />
          <FormMessage />
        </FormItem>
      )}
    />
  );
}

/** Save button pinned to the bottom of the scrolling sheet. */
function SubmitFooter({ pending }: { readonly pending: boolean }): JSX.Element {
  const { t } = useTranslation();

  return (
    <div className="sticky bottom-0 -mx-4 -mb-4 flex flex-col bg-card px-4 pt-2 pb-4">
      <PendingButton
        type="submit"
        variant="outline"
        className={primaryOutline}
        pending={pending}
      >
        {t("ledger.quickAdd.submit")}
      </PendingButton>
    </div>
  );
}

interface QuickAddFormState {
  readonly form: UseFormReturn<TransactionInputValues>;
  readonly onSubmit: (input: TransactionInputValues) => Promise<void>;
}

function useQuickAddForm(
  onDone: () => void,
  preset: QuickAddPreset | undefined,
): QuickAddFormState {
  const { t, i18n } = useTranslation();
  const language = toSupportedLanguage(i18n.resolvedLanguage);
  const schema = useMemo(() => transactionSchema(language), [language]);
  const book = useBook();
  const createRecurring = useCreateRecurring();
  const form = useForm<TransactionInputValues>({
    resolver: zodInputResolver(schema),
    defaultValues: {
      type: "expense",
      amount_cents: "",
      booked_on: todayIso(),
      description: "",
      category_id: null,
      account_id: "",
      to_account_id: "",
      ...repeatDefaults,
    },
  });
  const { trigger, getFieldState, setFocus } = form;
  useDefaultAccount(form);

  // The amount is the first thing to type. Focus it when the sheet opens (no `autoFocus` prop: a11y lint).
  useEffect(() => {
    setFocus("amount_cents");
  }, [setFocus]);

  // A shown amount error was produced by the old language's schema: validate again with the new one.
  useEffect(() => {
    if (getFieldState("amount_cents").invalid) {
      void trigger("amount_cents");
    }
  }, [schema, trigger, getFieldState]);

  const onSubmit = async (input: TransactionInputValues): Promise<void> => {
    // The resolver validated `input`; parsing again yields the typed values.
    const parsed = schema.safeParse(input);
    if (!parsed.success) {
      return;
    }

    try {
      const booking = parsed.data;
      if (booking.kind === "recurring") {
        await createRecurring.mutateAsync(booking.input);
        toast.success(t("recurring.create.success"));
      } else {
        await book.mutateAsync(booking);
        toast.success(t("ledger.quickAdd.success"));
      }
      onDone();
    } catch (error) {
      quickAddFailed(error, form.setError, fields);
    }
  };

  return { form, onSubmit };
}

function QuickAddForm({
  onDone,
  preset,
}: {
  readonly onDone: () => void;
  readonly preset: QuickAddPreset | undefined;
}): JSX.Element {
  const { t } = useTranslation();
  const { form, onSubmit } = useQuickAddForm(onDone, preset);
  const transfer = form.watch("type") === "transfer";

  return (
    <Form {...form}>
      <form
        noValidate
        className="flex flex-col gap-4"
        onSubmit={(event) => void form.handleSubmit(onSubmit)(event)}
      >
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
                field.onChange(
                  types.find((type) => type === value) ?? "expense",
                );
              }}
            />
          )}
        />
        <AmountField
          control={form.control}
          name="amount_cents"
          label={t("ledger.fields.amount")}
          placeholder={t("ledger.fields.amountPlaceholder")}
          inputClassName="h-auto py-2 text-4xl placeholder:text-ink-400 md:text-4xl"
        />
        {transfer ? null : <CategoryField form={form} />}
        <TextField
          control={form.control}
          name="description"
          label={t("ledger.fields.description")}
          autoComplete="off"
        />
        <DateAndRepeatFields form={form} />
        <AccountChips
          control={form.control}
          name="account_id"
          label={t(transfer ? "ledger.fields.from" : "ledger.fields.account")}
        />
        {transfer ? (
          <AccountChips
            control={form.control}
            name="to_account_id"
            label={t("ledger.fields.to")}
            exclude={form.watch("account_id")}
          />
        ) : null}
        <SubmitFooter pending={form.formState.isSubmitting} />
      </form>
    </Form>
  );
}
