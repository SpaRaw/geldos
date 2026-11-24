import { useMemo, useState, type JSX, type SubmitEvent } from "react";
import { useForm, type Control, type UseFormReturn } from "react-hook-form";
import { useTranslation } from "react-i18next";
import { toast } from "sonner";

import { BottomSheet } from "@/components/BottomSheet";
import { PendingButton } from "@/components/form/PendingButton";
import { Button } from "@/components/ui/button";
import { Dialog, DialogFooter } from "@/components/ui/dialog";
import {
  Form,
  FormControl,
  FormField,
  FormItem,
  FormLabel,
  FormMessage,
} from "@/components/ui/form";
import { AmountField } from "@/features/accounts/AmountField";
import { formatShortDate } from "@/features/accounts/recurringDate";
import type { Recurring } from "@/features/accounts/recurringApi";
import {
  useEndRecurring,
  useUpdateRecurring,
} from "@/features/accounts/recurringQueries";
import {
  recurringFormSchema,
  type RecurringFormInput,
} from "@/features/accounts/recurringSchemas";
import { centsToInput } from "@/features/savings/schemas";
import { OptionGroup } from "@/features/ledger/OptionGroup";
import { handleSubmitError } from "@/lib/forms/handleSubmitError";
import { recurringTitle } from "@/features/accounts/recurringTitle";
import { toSupportedLanguage } from "@/i18n";
import { zodInputResolver } from "@/lib/forms/zodInputResolver";

interface EditRecurringDialogProps {
  /** The rule to edit; `null` keeps the sheet closed. */
  readonly rule: Recurring | null;
  readonly accountName: string | undefined;
  readonly onClose: () => void;
}

export function EditRecurringDialog({
  rule,
  accountName,
  onClose,
}: EditRecurringDialogProps): JSX.Element {
  return (
    <Dialog open={rule !== null} onOpenChange={onClose}>
      {rule === null ? null : (
        <EditRecurringContent
          rule={rule}
          accountName={accountName}
          onDone={onClose}
        />
      )}
    </Dialog>
  );
}

function useRecurringForm(
  rule: Recurring,
  onDone: () => void,
): {
  readonly form: UseFormReturn<RecurringFormInput>;
  readonly submit: (event: SubmitEvent<HTMLFormElement>) => void;
} {
  const { t, i18n } = useTranslation();
  const language = toSupportedLanguage(i18n.resolvedLanguage);
  const schema = useMemo(() => recurringFormSchema(language), [language]);
  const update = useUpdateRecurring();
  const form = useForm<RecurringFormInput>({
    resolver: zodInputResolver(schema),
    defaultValues: {
      amount: centsToInput(rule.amount_cents, language),
      interval: rule.interval,
      end_on: rule.end_on ?? "",
    },
  });

  const onSubmit = async (input: RecurringFormInput): Promise<void> => {
    // The resolver validated `input`; parsing again yields the typed values.
    const parsed = schema.safeParse(input);
    if (!parsed.success) {
      return;
    }

    try {
      await update.mutateAsync({
        id: rule.id,
        change: {
          amount_cents: parsed.data.amount,
          interval: parsed.data.interval,
          end_on: parsed.data.end_on,
        },
      });
      toast.success(t("recurring.edit.success"));
      onDone();
    } catch (error) {
      handleSubmitError(error, form.setError, {
        fields: recurringFields,
        rename: { amount_cents: "amount" },
      });
    }
  };

  return {
    form,
    submit: (event) => void form.handleSubmit(onSubmit)(event),
  };
}

function EditRecurringContent({
  rule,
  accountName,
  onDone,
}: {
  readonly rule: Recurring;
  readonly accountName: string | undefined;
  readonly onDone: () => void;
}): JSX.Element {
  const [confirmingEnd, setConfirmingEnd] = useState(false);

  const { t } = useTranslation();

  return (
    <BottomSheet
      title={
        confirmingEnd ? t("recurring.end.title") : t("recurring.edit.title")
      }
    >
      {confirmingEnd ? (
        <EndRecurringConfirm
          rule={rule}
          onBack={() => {
            setConfirmingEnd(false);
          }}
          onDone={onDone}
        />
      ) : (
        <EditRecurringForm
          rule={rule}
          accountName={accountName}
          onEnd={() => {
            setConfirmingEnd(true);
          }}
          onDone={onDone}
        />
      )}
    </BottomSheet>
  );
}

const recurringFields = ["amount", "interval", "end_on"] as const;

const dateClass =
  "h-11 w-full rounded-md border border-input bg-transparent px-3 text-base";

function IntervalField({
  control,
}: {
  readonly control: Control<RecurringFormInput>;
}): JSX.Element {
  const { t } = useTranslation();

  return (
    <FormField
      control={control}
      name="interval"
      render={({ field }) => (
        <OptionGroup
          label={t("recurring.fields.interval")}
          variant="segmented"
          options={[
            { value: "monthly", label: t("recurring.option.monthly") },
            { value: "yearly", label: t("recurring.option.yearly") },
          ]}
          value={field.value}
          onChange={field.onChange}
        />
      )}
    />
  );
}

function EndOnField({
  control,
  min,
}: {
  readonly control: Control<RecurringFormInput>;
  readonly min: string;
}): JSX.Element {
  const { t } = useTranslation();

  return (
    <FormField
      control={control}
      name="end_on"
      render={({ field }) => (
        <FormItem>
          <FormLabel>{t("recurring.fields.endOn")}</FormLabel>
          <FormControl>
            <input {...field} type="date" min={min} className={dateClass} />
          </FormControl>
          <FormMessage />
        </FormItem>
      )}
    />
  );
}

function EditRecurringForm({
  rule,
  accountName,
  onEnd,
  onDone,
}: {
  readonly rule: Recurring;
  readonly accountName: string | undefined;
  readonly onEnd: () => void;
  readonly onDone: () => void;
}): JSX.Element {
  const { t, i18n } = useTranslation();
  const lang = toSupportedLanguage(i18n.resolvedLanguage);
  const { form, submit } = useRecurringForm(rule, onDone);
  const title = recurringTitle(rule, t);

  return (
    <>
      <p className="text-sm text-muted-foreground">
        {[title, accountName].filter((part) => part !== undefined).join(" · ")}
      </p>
      <Form {...form}>
        <form noValidate className="flex flex-col gap-4" onSubmit={submit}>
          <AmountField
            control={form.control}
            name="amount"
            label={t("recurring.fields.amount")}
          />
          <IntervalField control={form.control} />
          <EndOnField control={form.control} min={rule.start_on} />
          <p className="text-sm text-muted-foreground">
            {rule.next_on === null
              ? t("recurring.ended")
              : t("recurring.nextLong", {
                  date: formatShortDate(rule.next_on, lang),
                })}
          </p>
          <DialogFooter>
            <Button
              type="button"
              variant="outline"
              className="min-h-11"
              onClick={onEnd}
            >
              {t("recurring.end.action")}
            </Button>
            <PendingButton
              type="submit"
              className="min-h-11 border-primary bg-transparent text-brand-300 hover:bg-primary/10 active:bg-primary/20"
              pending={form.formState.isSubmitting}
            >
              {t("recurring.edit.submit")}
            </PendingButton>
          </DialogFooter>
        </form>
      </Form>
    </>
  );
}

function EndRecurringConfirm({
  rule,
  onBack,
  onDone,
}: {
  readonly rule: Recurring;
  readonly onBack: () => void;
  readonly onDone: () => void;
}): JSX.Element {
  const { t } = useTranslation();
  const end = useEndRecurring();

  const confirm = async (): Promise<void> => {
    try {
      await end.mutateAsync(rule.id);
      toast.success(t("recurring.end.success"));
      onDone();
    } catch {
      toast.error(t("errors.generic"));
    }
  };

  return (
    <>
      <p className="text-sm text-muted-foreground">
        {t("recurring.end.description", {
          name: recurringTitle(rule, t),
        })}
      </p>
      <DialogFooter>
        <Button variant="outline" className="min-h-11" onClick={onBack}>
          {t("recurring.end.cancel")}
        </Button>
        <PendingButton
          variant="destructive"
          className="min-h-11"
          pending={end.isPending}
          onClick={() => void confirm()}
        >
          {t("recurring.end.submit")}
        </PendingButton>
      </DialogFooter>
    </>
  );
}
