import { zodResolver } from "@hookform/resolvers/zod";
import type { JSX } from "react";
import { useForm, useWatch } from "react-hook-form";
import { useTranslation } from "react-i18next";
import { toast } from "sonner";

import { PendingButton } from "@/components/form/PendingButton";
import {
  Dialog,
  DialogContent,
  DialogDescription,
  DialogFooter,
  DialogHeader,
  DialogTitle,
} from "@/components/ui/dialog";
import type { Account } from "@/features/accounts/api";
import { CardDigitsField } from "@/features/accounts/CardDigitsField";
import { useReplaceCardDigits } from "@/features/accounts/queries";
import {
  replaceCardDigitsSchema,
  type ReplaceCardDigitsValues,
} from "@/features/accounts/schemas";
import { i18n } from "@/i18n";
import { readValidationErrors } from "@/lib/forms/applyServerErrors";

interface CardDigitsDialogProps {
  /** The account whose card endings are edited; `null` keeps the dialog closed. */
  readonly account: Account | null;
  readonly onClose: () => void;
}

export function CardDigitsDialog({
  account,
  onClose,
}: CardDigitsDialogProps): JSX.Element {
  return (
    <Dialog open={account !== null} onOpenChange={onClose}>
      <DialogContent>
        {account === null ? null : (
          <CardDigitsForm account={account} onDone={onClose} />
        )}
      </DialogContent>
    </Dialog>
  );
}

function CardDigitsForm({
  account,
  onDone,
}: {
  readonly account: Account;
  readonly onDone: () => void;
}): JSX.Element {
  const { t } = useTranslation();
  const replace = useReplaceCardDigits();
  const form = useForm<ReplaceCardDigitsValues>({
    resolver: zodResolver(replaceCardDigitsSchema),
    defaultValues: { card_digits: account.card_digits },
  });

  const cardDigits = useWatch({ control: form.control, name: "card_digits" });

  const onSubmit = async (values: ReplaceCardDigitsValues): Promise<void> => {
    try {
      await replace.mutateAsync({
        id: account.id,
        cardDigits: values.card_digits,
      });
      toast.success(t("accounts.cardDigits.success"));
      onDone();
    } catch (error) {
      const errors = readValidationErrors(error);

      if (errors === null) {
        toast.error(i18n.t("errors.generic"));

        return;
      }

      form.setError("card_digits", {
        type: "server",
        message: Object.values(errors).flat().join(" "),
      });
    }
  };

  return (
    <>
      <DialogHeader>
        <DialogTitle>{t("accounts.cardDigits.title")}</DialogTitle>
        <DialogDescription>
          {t("accounts.cardDigits.description", { name: account.name })}
        </DialogDescription>
      </DialogHeader>
      <form
        noValidate
        className="flex flex-col gap-4"
        onSubmit={(event) => void form.handleSubmit(onSubmit)(event)}
      >
        <CardDigitsField
          value={cardDigits}
          error={form.formState.errors.card_digits?.message}
          onChange={(value) => {
            form.setValue("card_digits", value, { shouldDirty: true });
            form.clearErrors("card_digits");
          }}
        />
        <DialogFooter>
          <PendingButton
            type="submit"
            className="min-h-11"
            pending={form.formState.isSubmitting}
          >
            {t("accounts.cardDigits.submit")}
          </PendingButton>
        </DialogFooter>
      </form>
    </>
  );
}
