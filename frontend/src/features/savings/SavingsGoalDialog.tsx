import { useEffect, useMemo, type JSX } from "react";
import { useForm, type Control, type UseFormReturn } from "react-hook-form";
import { useTranslation } from "react-i18next";
import { toast } from "sonner";

import { PendingButton } from "@/components/form/PendingButton";
import { TextField } from "@/components/form/TextField";
import {
  Dialog,
  DialogContent,
  DialogDescription,
  DialogFooter,
  DialogHeader,
  DialogTitle,
} from "@/components/ui/dialog";
import {
  Form,
  FormControl,
  FormField,
  FormItem,
  FormLabel,
  FormMessage,
} from "@/components/ui/form";
import type { Account } from "@/features/accounts/api";
import { AmountField } from "@/features/accounts/AmountField";
import type { SavingsGoal, SavingsGoalInput } from "@/features/savings/api";
import {
  useCreateSavingsGoal,
  useUpdateSavingsGoal,
} from "@/features/savings/queries";
import {
  centsToInput,
  savingsGoalSchema,
  todayIso,
  type SavingsGoalInputValues,
} from "@/features/savings/schemas";
import { toSupportedLanguage } from "@/i18n";
import { handleSubmitError } from "@/lib/forms/handleSubmitError";
import { zodInputResolver } from "@/lib/forms/zodInputResolver";

/** `"new"` creates a goal, a goal edits it, `null` keeps the dialog closed. */
export type GoalDialogTarget = "new" | SavingsGoal | null;

interface SavingsGoalDialogProps {
  readonly target: GoalDialogTarget;
  /** Active accounts that no goal is linked to (plus the edited goal's own account). */
  readonly freeAccounts: readonly Account[];
  readonly onClose: () => void;
}

const fields = [
  "name",
  "target_cents",
  "monthly_rate_cents",
  "ends_on",
  "account_id",
] as const;

export function SavingsGoalDialog({
  target,
  freeAccounts,
  onClose,
}: SavingsGoalDialogProps): JSX.Element {
  return (
    <Dialog open={target !== null} onOpenChange={onClose}>
      <DialogContent>
        {target === null ? null : (
          <SavingsGoalForm
            goal={target === "new" ? null : target}
            freeAccounts={freeAccounts}
            onDone={onClose}
          />
        )}
      </DialogContent>
    </Dialog>
  );
}

const inputClass =
  "h-11 w-full rounded-md border border-input bg-transparent px-3 text-base";

function EndsOnField({
  control,
  editing,
}: {
  readonly control: Control<SavingsGoalInputValues>;
  readonly editing: boolean;
}): JSX.Element {
  const { t } = useTranslation();

  return (
    <FormField
      control={control}
      name="ends_on"
      render={({ field }) => (
        <FormItem>
          <FormLabel>{t("savings.fields.endsOn")}</FormLabel>
          <FormControl>
            <input
              {...field}
              type="date"
              min={editing ? undefined : todayIso()}
              className={inputClass}
            />
          </FormControl>
          <FormMessage />
        </FormItem>
      )}
    />
  );
}

function AccountField({
  control,
  freeAccounts,
}: {
  readonly control: Control<SavingsGoalInputValues>;
  readonly freeAccounts: readonly Account[];
}): JSX.Element {
  const { t } = useTranslation();

  return (
    <FormField
      control={control}
      name="account_id"
      render={({ field }) => (
        <FormItem>
          <FormLabel>{t("savings.fields.account")}</FormLabel>
          <FormControl>
            <select {...field} className={inputClass}>
              <option value="">{t("savings.fields.accountPlaceholder")}</option>
              {freeAccounts.map((account) => (
                <option key={account.id} value={String(account.id)}>
                  {account.name}
                </option>
              ))}
            </select>
          </FormControl>
          <FormMessage />
        </FormItem>
      )}
    />
  );
}

interface SavingsGoalFormState {
  readonly form: UseFormReturn<SavingsGoalInputValues>;
  readonly onSubmit: (input: SavingsGoalInputValues) => Promise<void>;
}

function useSavingsGoalForm(
  goal: SavingsGoal | null,
  onDone: () => void,
): SavingsGoalFormState {
  const { t, i18n } = useTranslation();
  const language = toSupportedLanguage(i18n.resolvedLanguage);
  const editing = goal !== null;
  const schema = useMemo(
    () => savingsGoalSchema(language, !editing),
    [language, editing],
  );
  const create = useCreateSavingsGoal();
  const update = useUpdateSavingsGoal();
  const form = useForm<SavingsGoalInputValues>({
    resolver: zodInputResolver(schema),
    defaultValues: {
      name: goal?.name ?? "",
      target_cents:
        goal === null ? "" : centsToInput(goal.target_cents, language),
      monthly_rate_cents:
        goal === null ? "" : centsToInput(goal.monthly_rate_cents, language),
      ends_on: goal?.ends_on ?? "",
      account_id: goal === null ? "" : String(goal.account_id),
    },
  });
  const { trigger, getFieldState } = form;

  // A shown amount error was produced by the old language's schema: validate again with the new one.
  useEffect(() => {
    for (const name of ["target_cents", "monthly_rate_cents"] as const) {
      if (getFieldState(name).invalid) {
        void trigger(name);
      }
    }
  }, [schema, trigger, getFieldState]);

  const onSubmit = async (input: SavingsGoalInputValues): Promise<void> => {
    // The resolver validated `input`; parsing again yields the typed cents.
    const parsed = schema.safeParse(input);
    if (!parsed.success) {
      return;
    }
    const body: SavingsGoalInput = parsed.data;

    try {
      if (goal === null) {
        await create.mutateAsync(body);
      } else {
        await update.mutateAsync({ id: goal.id, input: body });
      }
      toast.success(
        t(editing ? "savings.edit.success" : "savings.create.success"),
      );
      onDone();
    } catch (error) {
      handleSubmitError(error, form.setError, fields);
    }
  };

  return { form, onSubmit };
}

function SavingsGoalForm({
  goal,
  freeAccounts,
  onDone,
}: {
  readonly goal: SavingsGoal | null;
  readonly freeAccounts: readonly Account[];
  readonly onDone: () => void;
}): JSX.Element {
  const { t } = useTranslation();
  const editing = goal !== null;
  const { form, onSubmit } = useSavingsGoalForm(goal, onDone);

  return (
    <>
      <DialogHeader>
        <DialogTitle>
          {t(editing ? "savings.edit.title" : "savings.create.title")}
        </DialogTitle>
        <DialogDescription>{t("savings.hint")}</DialogDescription>
      </DialogHeader>
      <Form {...form}>
        <form
          noValidate
          className="flex flex-col gap-4"
          onSubmit={(event) => void form.handleSubmit(onSubmit)(event)}
        >
          <TextField
            control={form.control}
            name="name"
            label={t("savings.fields.name")}
            autoComplete="off"
          />
          <AmountField
            control={form.control}
            name="target_cents"
            label={t("savings.fields.target")}
          />
          <AmountField
            control={form.control}
            name="monthly_rate_cents"
            label={t("savings.fields.monthlyRate")}
            description={t("savings.fields.monthlyRateHint")}
          />
          <EndsOnField control={form.control} editing={editing} />
          <AccountField control={form.control} freeAccounts={freeAccounts} />
          <DialogFooter>
            <PendingButton
              type="submit"
              className="min-h-11 border-primary bg-transparent text-brand-300 hover:bg-primary/10 active:bg-primary/20"
              pending={form.formState.isSubmitting}
            >
              {t(editing ? "savings.edit.submit" : "savings.create.submit")}
            </PendingButton>
          </DialogFooter>
        </form>
      </Form>
    </>
  );
}
