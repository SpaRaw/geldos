import { useEffect, useMemo, useState, type JSX } from "react";
import { useForm, type UseFormReturn } from "react-hook-form";
import { useTranslation } from "react-i18next";
import { toast } from "sonner";

import { BottomSheet } from "@/components/BottomSheet";
import { TextField } from "@/components/form/TextField";
import {
  CardHint,
  ReceiptPreview,
  ScanHint,
} from "@/components/receipt/ReceiptReview";
import { ReceiptScanButton } from "@/components/receipt/ReceiptScanButton";
import { Dialog } from "@/components/ui/dialog";
import { Form } from "@/components/ui/form";
import { AmountField } from "@/features/accounts/AmountField";
import { useAccounts } from "@/features/accounts/queries";
import { useCreateRecurring } from "@/features/accounts/recurringQueries";
import { AccountChips } from "@/features/ledger/AccountChips";
import { PotScanSheet, type PotScan } from "@/features/ledger/PotScanSheet";
import {
  CategoryField,
  SubmitFooter,
  TypeField,
} from "@/features/ledger/QuickAddFields";
import { QuickAddPayment } from "@/features/ledger/QuickAddPayment";
import { DateAndRepeatFields } from "@/features/ledger/RepeatFields";
import {
  quickAddDefaults,
  type QuickAddPreset,
} from "@/features/ledger/quickAddPreset";
import { quickAddFailed } from "@/features/ledger/quickAddSubmitError";
import { useBook } from "@/features/ledger/queries";
import { useCardMatch } from "@/features/ledger/useCardMatch";
import { receiptValues } from "@/features/ledger/receiptValues";
import {
  transactionSchema,
  type TransactionInputValues,
} from "@/features/ledger/schemas";
import { toSupportedLanguage, type SupportedLanguage } from "@/i18n";
import { zodInputResolver } from "@/lib/forms/zodInputResolver";
import type { ReceiptScan } from "@/lib/receipt/scan";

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
  "payment_method",
  "card_digits",
  "account_id",
  "to_account_id",
  "interval",
  "end_on",
] as const;

/** Bottom sheet to book an income, expense or transfer. Its form unmounts on close, so every open starts with the defaults (or the preset). */
export function QuickAddSheet({
  open,
  onOpenChange,
  preset,
}: QuickAddSheetProps): JSX.Element {
  const { t } = useTranslation();
  const [potScan, setPotScan] = useState<PotScan | null>(null);

  return (
    <>
      <Dialog open={open} onOpenChange={onOpenChange}>
        <BottomSheet title={t("ledger.quickAdd.title")}>
          <QuickAddForm
            preset={preset}
            onDone={() => {
              onOpenChange(false);
            }}
            onPotScan={(next) => {
              setPotScan(next);
              onOpenChange(false);
            }}
          />
        </BottomSheet>
      </Dialog>
      <PotScanSheet
        potScan={potScan}
        onClose={() => {
          setPotScan(null);
        }}
      />
    </>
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

/** A scanned receipt is an expense: its values replace what the form holds (OCR-04: the user checks them next). */
function applyScan(
  form: UseFormReturn<TransactionInputValues>,
  scan: ReceiptScan,
  lang: SupportedLanguage,
): void {
  const values = receiptValues(scan, lang);
  form.setValue("type", "expense");
  form.setValue("amount_cents", values.amount_cents);
  form.setValue("description", values.description);
  form.setValue("booked_on", values.booked_on);
}

interface QuickAddFormState {
  readonly form: UseFormReturn<TransactionInputValues>;
  readonly language: SupportedLanguage;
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
    defaultValues: quickAddDefaults(preset, language),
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

  return { form, language, onSubmit };
}

/**
 * OCR-07: a scanned card of a private account preselects it, one of a pot leaves quick add for that group's form.
 * The returned id is the account chosen by the card, if any, so the field can say so.
 */
function useScanCard(
  form: UseFormReturn<TransactionInputValues>,
  preset: QuickAddPreset | undefined,
  onPotScan: (potScan: PotScan) => void,
): {
  readonly matchedId: string | null;
  readonly onCard: (scan: ReceiptScan) => void;
} {
  const match = useCardMatch();
  const [matchedId, setMatchedId] = useState<string | null>(
    preset?.cardMatched === true && preset.accountId !== undefined
      ? String(preset.accountId)
      : null,
  );

  return {
    matchedId,
    onCard: (scan) => {
      setMatchedId(null);
      void match(scan.cardDigits).then((hit) => {
        if (hit?.kind === "pot") {
          onPotScan({ sharedAccountId: hit.id, scan });
        } else if (hit?.kind === "account" && scan.cardDigits !== null) {
          form.setValue("account_id", String(hit.id));
          form.setValue("payment_method", "card");
          form.setValue("card_digits", scan.cardDigits);
          setMatchedId(String(hit.id));
        } else {
          form.setValue("payment_method", "cash");
          form.setValue("card_digits", "");
        }
      });
    },
  };
}

function QuickAddForm({
  onDone,
  onPotScan,
  preset,
}: {
  readonly onDone: () => void;
  readonly onPotScan: (potScan: PotScan) => void;
  readonly preset: QuickAddPreset | undefined;
}): JSX.Element {
  const { t } = useTranslation();
  const { form, language, onSubmit } = useQuickAddForm(onDone, preset);
  const [scan, setScan] = useState<ReceiptScan | null>(preset?.scan ?? null);
  const card = useScanCard(form, preset, onPotScan);
  const transfer = form.watch("type") === "transfer";

  return (
    <Form {...form}>
      <form
        noValidate
        className="flex flex-col gap-4"
        onSubmit={(event) => void form.handleSubmit(onSubmit)(event)}
      >
        <ReceiptScanButton
          onScanned={(next) => {
            setScan(next);
            applyScan(form, next, language);
            card.onCard(next);
          }}
        />
        <ReceiptPreview scan={scan} />
        <TypeField form={form} />
        <AmountField
          control={form.control}
          name="amount_cents"
          label={t("ledger.fields.amount")}
          placeholder={t("ledger.fields.amountPlaceholder")}
          inputClassName="h-auto py-2 text-4xl placeholder:text-ink-400 md:text-4xl"
        />
        <ScanHint scan={scan} field="totalCents" />
        {transfer ? null : <CategoryField form={form} />}
        <TextField
          control={form.control}
          name="description"
          label={t("ledger.fields.description")}
          autoComplete="off"
        />
        <ScanHint scan={scan} field="merchant" />
        <DateAndRepeatFields form={form} />
        <ScanHint scan={scan} field="bookedOn" />
        <AccountChips
          control={form.control}
          name="account_id"
          label={t(transfer ? "ledger.fields.from" : "ledger.fields.account")}
        />
        <CardHint
          shown={
            card.matchedId !== null &&
            form.watch("account_id") === card.matchedId
          }
        />
        {transfer ? null : <QuickAddPayment form={form} />}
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
