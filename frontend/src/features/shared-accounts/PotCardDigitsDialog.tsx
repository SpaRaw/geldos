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
import { CardDigitsField } from "@/features/accounts/CardDigitsField";
import {
  replaceCardDigitsSchema,
  type ReplaceCardDigitsValues,
} from "@/features/accounts/schemas";
import { useReplacePotCardDigits } from "@/features/shared-accounts/potQueries";
import { readValidationErrors } from "@/lib/forms/applyServerErrors";

interface PotCardDigitsDialogProps {
  readonly sharedAccountId: number;
  readonly cardDigits: readonly string[];
  readonly onClose: () => void;
}

/** GEM-22: every member sees and changes the card endings of the shared bank card. */
export function PotCardDigitsDialog({
  sharedAccountId,
  cardDigits,
  onClose,
}: PotCardDigitsDialogProps): JSX.Element {
  const { t } = useTranslation();
  const replace = useReplacePotCardDigits(sharedAccountId);
  const form = useForm<ReplaceCardDigitsValues>({
    resolver: zodResolver(replaceCardDigitsSchema),
    defaultValues: { card_digits: [...cardDigits] },
  });
  const digits = useWatch({ control: form.control, name: "card_digits" });

  const onSubmit = async (values: ReplaceCardDigitsValues): Promise<void> => {
    try {
      await replace.mutateAsync(values.card_digits);
      toast.success(t("accounts.cardDigits.success"));
      onClose();
    } catch (error) {
      const errors = readValidationErrors(error);

      if (errors === null) {
        toast.error(t("errors.generic"));

        return;
      }

      form.setError("card_digits", {
        type: "server",
        message: Object.values(errors).flat().join(" "),
      });
    }
  };

  return (
    <Dialog open onOpenChange={onClose}>
      <DialogContent>
        <DialogHeader>
          <DialogTitle>{t("sharedAccounts.pot.cardDigits.title")}</DialogTitle>
          <DialogDescription>
            {t("sharedAccounts.pot.cardDigits.description")}
          </DialogDescription>
        </DialogHeader>
        <form
          noValidate
          className="flex flex-col gap-4"
          onSubmit={(event) => void form.handleSubmit(onSubmit)(event)}
        >
          <CardDigitsField
            value={digits}
            error={form.formState.errors.card_digits?.message}
            onChange={(value) => {
              form.setValue("card_digits", value, { shouldDirty: true });
              form.clearErrors("card_digits");
            }}
          />
          <DialogFooter>
            <PendingButton
              type="submit"
              variant="outline"
              className="min-h-11 border-primary bg-transparent text-brand-300 hover:bg-primary/10 active:bg-primary/20 dark:bg-transparent dark:hover:bg-primary/10"
              pending={form.formState.isSubmitting}
            >
              {t("accounts.cardDigits.submit")}
            </PendingButton>
          </DialogFooter>
        </form>
      </DialogContent>
    </Dialog>
  );
}
