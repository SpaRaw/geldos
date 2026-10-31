import { useEffect, useMemo, type JSX } from "react";
import { useForm, type UseFormReturn } from "react-hook-form";
import { useTranslation } from "react-i18next";
import { toast } from "sonner";

import { BottomSheet } from "@/components/BottomSheet";
import { SheetSubmitFooter } from "@/components/form/SheetSubmitFooter";
import { TextField } from "@/components/form/TextField";
import { Dialog } from "@/components/ui/dialog";
import { Form } from "@/components/ui/form";
import { AmountField } from "@/features/accounts/AmountField";
import { useAccounts } from "@/features/accounts/queries";
import {
  transferSchema,
  type TransferInputValues,
} from "@/features/accounts/transferSchema";
import { AccountChips } from "@/features/ledger/AccountChips";
import { useBook } from "@/features/ledger/queries";
import { todayIso } from "@/features/savings/schemas";
import { toSupportedLanguage } from "@/i18n";
import { handleSubmitError } from "@/lib/forms/handleSubmitError";
import { zodInputResolver } from "@/lib/forms/zodInputResolver";

interface TransferSheetProps {
  readonly open: boolean;
  readonly onOpenChange: (open: boolean) => void;
}

const fields = [
  "from_account_id",
  "to_account_id",
  "amount_cents",
  "booked_on",
  "description",
] as const;

/** Bottom sheet to move money between two own accounts (KON-04). Its form unmounts on close, so every open starts with the defaults. */
export function TransferSheet({
  open,
  onOpenChange,
}: TransferSheetProps): JSX.Element {
  const { t } = useTranslation();

  return (
    <Dialog open={open} onOpenChange={onOpenChange}>
      <BottomSheet title={t("accounts.transfer.title")}>
        <TransferForm
          onDone={() => {
            onOpenChange(false);
          }}
        />
      </BottomSheet>
    </Dialog>
  );
}

/** Selects the main account (else the first one) as source once the accounts are loaded, unless the user chose already. */
function useDefaultSource(form: UseFormReturn<TransferInputValues>): void {
  const accounts = useAccounts(false).data;
  const { getValues, setValue } = form;

  useEffect(() => {
    if (accounts === undefined || getValues("from_account_id") !== "") {
      return;
    }
    const preferred =
      accounts.find((account) => account.is_main) ?? accounts[0];
    if (preferred !== undefined) {
      setValue("from_account_id", String(preferred.id));
    }
  }, [accounts, getValues, setValue]);
}

interface TransferFormState {
  readonly form: UseFormReturn<TransferInputValues>;
  readonly onSubmit: (input: TransferInputValues) => Promise<void>;
}

function useTransferForm(onDone: () => void): TransferFormState {
  const { t, i18n } = useTranslation();
  const language = toSupportedLanguage(i18n.resolvedLanguage);
  const schema = useMemo(() => transferSchema(language), [language]);
  const book = useBook();
  const form = useForm<TransferInputValues>({
    resolver: zodInputResolver(schema),
    defaultValues: {
      from_account_id: "",
      to_account_id: "",
      amount_cents: "",
      booked_on: todayIso(),
      description: "",
    },
  });
  const { trigger, getFieldState, setFocus } = form;
  useDefaultSource(form);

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

  const onSubmit = async (input: TransferInputValues): Promise<void> => {
    // The resolver validated `input`; parsing again yields the typed values.
    const parsed = schema.safeParse(input);
    if (!parsed.success) {
      return;
    }

    try {
      await book.mutateAsync({ kind: "transfer", input: parsed.data });
      toast.success(t("accounts.transfer.success"));
      onDone();
    } catch (error) {
      handleSubmitError(error, form.setError, fields);
    }
  };

  return { form, onSubmit };
}

function TransferForm({
  onDone,
}: {
  readonly onDone: () => void;
}): JSX.Element {
  const { t } = useTranslation();
  const { form, onSubmit } = useTransferForm(onDone);

  return (
    <Form {...form}>
      <form
        noValidate
        className="flex flex-col gap-4"
        onSubmit={(event) => void form.handleSubmit(onSubmit)(event)}
      >
        <AmountField
          control={form.control}
          name="amount_cents"
          label={t("ledger.fields.amount")}
          placeholder={t("ledger.fields.amountPlaceholder")}
          inputClassName="h-auto py-2 text-4xl placeholder:text-ink-400 md:text-4xl"
        />
        <AccountChips
          control={form.control}
          name="from_account_id"
          label={t("ledger.fields.from")}
        />
        <AccountChips
          control={form.control}
          name="to_account_id"
          label={t("ledger.fields.to")}
          exclude={form.watch("from_account_id")}
        />
        <TextField
          control={form.control}
          name="booked_on"
          type="date"
          label={t("ledger.fields.date")}
        />
        <TextField
          control={form.control}
          name="description"
          label={t("ledger.fields.description")}
          autoComplete="off"
        />
        <SheetSubmitFooter pending={form.formState.isSubmitting}>
          {t("accounts.transfer.submit")}
        </SheetSubmitFooter>
      </form>
    </Form>
  );
}
