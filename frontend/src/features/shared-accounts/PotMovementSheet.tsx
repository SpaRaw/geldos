import { useEffect, useMemo, type JSX } from "react";
import {
  Controller,
  useForm,
  useWatch,
  type UseFormReturn,
} from "react-hook-form";
import { useTranslation } from "react-i18next";
import { toast } from "sonner";

import { BottomSheet } from "@/components/BottomSheet";
import { PendingButton } from "@/components/form/PendingButton";
import { TextField } from "@/components/form/TextField";
import { Dialog } from "@/components/ui/dialog";
import { Form } from "@/components/ui/form";
import { AmountField } from "@/features/accounts/AmountField";
import { useAccounts } from "@/features/accounts/queries";
import { OptionGroup } from "@/features/ledger/OptionGroup";
import { todayIso } from "@/features/savings/schemas";
import type { Member } from "@/features/shared-accounts/membersApi";
import type { PotMovementKind } from "@/features/shared-accounts/potApi";
import {
  potMovementSchema,
  type PotMovementInputValues,
} from "@/features/shared-accounts/potMovementSchema";
import {
  useCreatePotMovement,
  useCreatePotMovementRule,
} from "@/features/shared-accounts/potQueries";
import { RepeatSchedule } from "@/features/shared-accounts/RepeatSchedule";
import { toSupportedLanguage } from "@/i18n";
import { handleSubmitError } from "@/lib/forms/handleSubmitError";
import { zodInputResolver } from "@/lib/forms/zodInputResolver";
import { parseAmountToCents } from "@/lib/money";

const fields = [
  "amount_cents",
  "booked_on",
  "description",
  "account_id",
  "end_on",
] as const;

const scheduleNames = {
  repeat: "repeat",
  interval: "interval",
  start: "booked_on",
  end: "end_on",
} as const;

type Form = UseFormReturn<PotMovementInputValues>;

/** VER-05: starts on my target account of this group, or the main account if that one is archived or unset. */
export function AccountField({
  form,
  member,
}: {
  readonly form: Form;
  readonly member: Member | undefined;
}): JSX.Element {
  const { t } = useTranslation();
  const accounts = useAccounts(false).data;
  const { getValues, setValue } = form;

  useEffect(() => {
    if (accounts === undefined || getValues("account_id") !== "") {
      return;
    }
    const preferred =
      accounts.find((account) => account.id === member?.target_account_id) ??
      accounts.find((account) => account.is_main) ??
      accounts[0];
    if (preferred !== undefined) {
      setValue("account_id", String(preferred.id));
    }
  }, [accounts, member, getValues, setValue]);

  return (
    <Controller
      control={form.control}
      name="account_id"
      render={({ field, fieldState }) => (
        <div className="flex flex-col gap-2">
          <OptionGroup
            label={t("sharedAccounts.pot.movement.account")}
            variant="chips"
            options={(accounts ?? []).map((account) => ({
              value: String(account.id),
              label: account.name,
            }))}
            value={field.value}
            onChange={field.onChange}
          />
          {fieldState.error === undefined ? null : (
            <p role="alert" className="text-sm text-destructive">
              {fieldState.error.message}
            </p>
          )}
        </div>
      )}
    />
  );
}

/** GEM-20: a payout above the balance warns and blocks nothing. */
function PayoutWarning({
  form,
  balanceCents,
}: {
  readonly form: Form;
  readonly balanceCents: number;
}): JSX.Element | null {
  const { t, i18n } = useTranslation();
  const lang = toSupportedLanguage(i18n.resolvedLanguage);
  const amount = useWatch({ control: form.control, name: "amount_cents" });
  const cents = parseAmountToCents(amount, lang) ?? 0;

  return cents > balanceCents ? (
    <p className="text-sm text-destructive">
      {t("sharedAccounts.pot.movement.goesNegative")}
    </p>
  ) : null;
}

type FormProps = Omit<PotMovementSheetProps, "open" | "onOpenChange"> & {
  readonly onDone: () => void;
};

/** Form state and the booking or rule request of the sheet. */
function usePotMovementForm({ sharedAccountId, kind, onDone }: FormProps): {
  readonly form: Form;
  readonly onSubmit: (input: PotMovementInputValues) => Promise<void>;
} {
  const { t, i18n } = useTranslation();
  const lang = toSupportedLanguage(i18n.resolvedLanguage);
  const schema = useMemo(() => potMovementSchema(lang), [lang]);
  const create = useCreatePotMovement(sharedAccountId);
  const createRule = useCreatePotMovementRule(sharedAccountId);
  const form = useForm<PotMovementInputValues>({
    resolver: zodInputResolver(schema),
    defaultValues: {
      amount_cents: "",
      booked_on: todayIso(),
      description: "",
      account_id: "",
      repeat: false,
      interval: "monthly",
      end_on: "",
    },
  });

  const onSubmit = async (input: PotMovementInputValues): Promise<void> => {
    // The resolver validated `input`; parsing again yields the typed cents.
    const parsed = schema.safeParse(input);
    if (!parsed.success) {
      return;
    }
    const values = parsed.data;
    const common = {
      kind,
      amount_cents: values.amount_cents,
      ...(values.description === "" ? {} : { description: values.description }),
      account_id: Number(values.account_id),
    };

    try {
      if (values.repeat) {
        await createRule.mutateAsync({
          ...common,
          interval: values.interval,
          start_on: values.booked_on,
          ...(values.end_on === "" ? {} : { end_on: values.end_on }),
        });
        toast.success(t("recurring.create.success"));
      } else {
        await create.mutateAsync({ ...common, booked_on: values.booked_on });
        toast.success(t(`sharedAccounts.pot.movement.${kind}Saved`));
      }
      onDone();
    } catch (error) {
      handleSubmitError(error, form.setError, fields);
    }
  };

  return { form, onSubmit };
}

function PotMovementForm(props: FormProps): JSX.Element {
  const { t } = useTranslation();
  const { kind, balanceCents, member } = props;
  const { form, onSubmit } = usePotMovementForm(props);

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
        />
        {kind === "payout" ? (
          <PayoutWarning form={form} balanceCents={balanceCents} />
        ) : null}
        <TextField
          control={form.control}
          name="description"
          label={t("ledger.fields.description")}
          autoComplete="off"
        />
        <RepeatSchedule control={form.control} names={scheduleNames} />
        <AccountField form={form} member={member} />
        <PendingButton
          type="submit"
          variant="outline"
          className="min-h-11 w-full border-primary bg-transparent text-brand-300 hover:bg-primary/10 active:bg-primary/20 dark:bg-transparent dark:hover:bg-primary/10"
          pending={form.formState.isSubmitting}
        >
          {t("sharedAccounts.pot.movement.save")}
        </PendingButton>
      </form>
    </Form>
  );
}

export interface PotMovementSheetProps {
  readonly sharedAccountId: number;
  readonly kind: PotMovementKind;
  readonly balanceCents: number;
  /** Me as a member of this group: holds my target account (VER-05). */
  readonly member: Member | undefined;
  readonly open: boolean;
  readonly onOpenChange: (open: boolean) => void;
}

/** GEM-18: moves my own money into or out of the pot, once or on a schedule. */
export function PotMovementSheet({
  open,
  onOpenChange,
  ...props
}: PotMovementSheetProps): JSX.Element {
  const { t } = useTranslation();

  return (
    <Dialog open={open} onOpenChange={onOpenChange}>
      <BottomSheet title={t(`sharedAccounts.pot.movement.${props.kind}Title`)}>
        <PotMovementForm
          {...props}
          onDone={() => {
            onOpenChange(false);
          }}
        />
      </BottomSheet>
    </Dialog>
  );
}
