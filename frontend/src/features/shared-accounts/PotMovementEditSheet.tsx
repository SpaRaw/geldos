import { useMemo, useState, type JSX } from "react";
import { useForm, type UseFormReturn } from "react-hook-form";
import { useTranslation } from "react-i18next";
import { toast } from "sonner";

import { BottomSheet } from "@/components/BottomSheet";
import { PendingButton } from "@/components/form/PendingButton";
import { TextField } from "@/components/form/TextField";
import { Button } from "@/components/ui/button";
import { Dialog, DialogFooter } from "@/components/ui/dialog";
import { Form } from "@/components/ui/form";
import { AmountField } from "@/features/accounts/AmountField";
import { centsToInput } from "@/features/savings/schemas";
import type { PotMovement } from "@/features/shared-accounts/potApi";
import {
  potMovementSchema,
  type PotMovementInputValues,
} from "@/features/shared-accounts/potMovementSchema";
import {
  useDeletePotMovement,
  useUpdatePotMovement,
} from "@/features/shared-accounts/potQueries";
import { AccountField } from "@/features/shared-accounts/PotMovementSheet";
import { toSupportedLanguage } from "@/i18n";
import { handleSubmitError } from "@/lib/forms/handleSubmitError";
import { zodInputResolver } from "@/lib/forms/zodInputResolver";

const fields = [
  "amount_cents",
  "booked_on",
  "description",
  "account_id",
] as const;

interface StepProps {
  readonly sharedAccountId: number;
  readonly movement: PotMovement;
  readonly onClose: () => void;
}

/** Form state and the update request of the edit step. */
function useEditForm({ sharedAccountId, movement, onClose }: StepProps): {
  readonly form: UseFormReturn<PotMovementInputValues>;
  readonly onSubmit: (input: PotMovementInputValues) => Promise<void>;
} {
  const { t, i18n } = useTranslation();
  const lang = toSupportedLanguage(i18n.resolvedLanguage);
  const schema = useMemo(() => potMovementSchema(lang), [lang]);
  const update = useUpdatePotMovement(sharedAccountId);
  const form = useForm<PotMovementInputValues>({
    resolver: zodInputResolver(schema),
    defaultValues: {
      amount_cents: centsToInput(movement.amount_cents, lang),
      booked_on: movement.booked_on,
      description: movement.description ?? "",
      account_id: String(movement.account_id ?? ""),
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
    const accountId = Number(parsed.data.account_id);

    try {
      await update.mutateAsync({
        id: movement.id,
        input: {
          amount_cents: parsed.data.amount_cents,
          booked_on: parsed.data.booked_on,
          description:
            parsed.data.description === "" ? null : parsed.data.description,
          // An archived account stays on the movement until the booker picks another one.
          ...(accountId === movement.account_id
            ? {}
            : { account_id: accountId }),
        },
      });
      toast.success(t("sharedAccounts.pot.movement.updated"));
      onClose();
    } catch (error) {
      handleSubmitError(error, form.setError, fields);
    }
  };

  return { form, onSubmit };
}

function EditForm({
  onDelete,
  ...props
}: StepProps & { readonly onDelete: () => void }): JSX.Element {
  const { t } = useTranslation();
  const { form, onSubmit } = useEditForm(props);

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
        />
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
        <AccountField form={form} member={undefined} />
        <DialogFooter>
          <Button
            type="button"
            variant="outline"
            className="min-h-11"
            onClick={onDelete}
          >
            {t("sharedAccounts.pot.movement.delete")}
          </Button>
          <PendingButton
            type="submit"
            variant="outline"
            className="min-h-11 border-primary bg-transparent text-brand-300 hover:bg-primary/10 active:bg-primary/20 dark:bg-transparent dark:hover:bg-primary/10"
            pending={form.formState.isSubmitting}
          >
            {t("sharedAccounts.pot.movement.save")}
          </PendingButton>
        </DialogFooter>
      </form>
    </Form>
  );
}

function DeleteConfirm({
  sharedAccountId,
  movement,
  onClose,
  onBack,
}: StepProps & { readonly onBack: () => void }): JSX.Element {
  const { t } = useTranslation();
  const remove = useDeletePotMovement(sharedAccountId);

  const confirm = async (): Promise<void> => {
    try {
      await remove.mutateAsync(movement.id);
      toast.success(t("sharedAccounts.pot.movement.deleted"));
      onClose();
    } catch {
      toast.error(t("errors.generic"));
    }
  };

  return (
    <>
      <p className="text-sm text-muted-foreground">
        {t("sharedAccounts.pot.movement.deleteDescription")}
      </p>
      <DialogFooter>
        <Button variant="outline" className="min-h-11" onClick={onBack}>
          {t("common.back")}
        </Button>
        <PendingButton
          variant="destructive"
          className="min-h-11"
          pending={remove.isPending}
          onClick={() => void confirm()}
        >
          {t("sharedAccounts.pot.movement.deleteSubmit")}
        </PendingButton>
      </DialogFooter>
    </>
  );
}

/** GEM-18, VER-07: the booker changes or removes an own movement. Its private row follows. The kind stays fixed. */
export function PotMovementEditSheet(props: StepProps): JSX.Element {
  const { t } = useTranslation();
  const [confirming, setConfirming] = useState(false);

  return (
    <Dialog
      open
      onOpenChange={(open) => {
        if (!open) {
          props.onClose();
        }
      }}
    >
      <BottomSheet title={t("sharedAccounts.pot.movement.editTitle")}>
        {confirming ? (
          <DeleteConfirm
            {...props}
            onBack={() => {
              setConfirming(false);
            }}
          />
        ) : (
          <EditForm
            {...props}
            onDelete={() => {
              setConfirming(true);
            }}
          />
        )}
      </BottomSheet>
    </Dialog>
  );
}
