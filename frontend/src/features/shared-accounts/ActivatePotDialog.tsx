import { useMemo, type JSX } from "react";
import { useForm } from "react-hook-form";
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
import { Form } from "@/components/ui/form";
import { AmountField } from "@/features/accounts/AmountField";
import { openingBalanceSchema } from "@/features/accounts/schemas";
import { useActivatePot } from "@/features/shared-accounts/potQueries";
import { toSupportedLanguage } from "@/i18n";
import { handleSubmitError } from "@/lib/forms/handleSubmitError";
import { zodInputResolver } from "@/lib/forms/zodInputResolver";
import { z } from "zod";

const fields = ["opening_balance_cents"] as const;

interface ActivatePotDialogProps {
  readonly sharedAccountId: number;
  readonly open: boolean;
  readonly onOpenChange: (open: boolean) => void;
}

/** GEM-16: the start balance is optional and may be negative. It is fixed once the pot runs. */
export function ActivatePotDialog({
  sharedAccountId,
  open,
  onOpenChange,
}: ActivatePotDialogProps): JSX.Element {
  return (
    <Dialog open={open} onOpenChange={onOpenChange}>
      <DialogContent>
        <ActivatePotForm
          sharedAccountId={sharedAccountId}
          onDone={() => {
            onOpenChange(false);
          }}
        />
      </DialogContent>
    </Dialog>
  );
}

function ActivatePotForm({
  sharedAccountId,
  onDone,
}: {
  readonly sharedAccountId: number;
  readonly onDone: () => void;
}): JSX.Element {
  const { t, i18n } = useTranslation();
  const language = toSupportedLanguage(i18n.resolvedLanguage);
  const schema = useMemo(
    () => z.object({ opening_balance_cents: openingBalanceSchema(language) }),
    [language],
  );
  const activate = useActivatePot(sharedAccountId);
  const form = useForm<z.input<typeof schema>>({
    resolver: zodInputResolver(schema),
    defaultValues: { opening_balance_cents: "" },
  });

  const onSubmit = async (input: z.input<typeof schema>): Promise<void> => {
    // The resolver validated `input`; parsing again yields the typed cents.
    const parsed = schema.safeParse(input);
    if (!parsed.success) {
      return;
    }

    try {
      await activate.mutateAsync(parsed.data.opening_balance_cents);
      toast.success(t("sharedAccounts.pot.activated"));
      onDone();
    } catch (error) {
      handleSubmitError(error, form.setError, fields);
    }
  };

  return (
    <>
      <DialogHeader>
        <DialogTitle>{t("sharedAccounts.pot.activateTitle")}</DialogTitle>
        <DialogDescription>
          {t("sharedAccounts.pot.description")}
        </DialogDescription>
      </DialogHeader>
      <Form {...form}>
        <form
          noValidate
          className="flex flex-col gap-4"
          onSubmit={(event) => void form.handleSubmit(onSubmit)(event)}
        >
          <AmountField
            control={form.control}
            name="opening_balance_cents"
            label={t("sharedAccounts.pot.startBalance")}
            description={t("sharedAccounts.pot.startBalanceHint")}
          />
          <DialogFooter>
            <PendingButton
              type="submit"
              variant="outline"
              className="min-h-11 border-primary bg-transparent text-brand-300 hover:bg-primary/10 active:bg-primary/20 dark:bg-transparent dark:hover:bg-primary/10"
              pending={form.formState.isSubmitting}
            >
              {t("sharedAccounts.pot.activateSubmit")}
            </PendingButton>
          </DialogFooter>
        </form>
      </Form>
    </>
  );
}
