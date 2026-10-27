import { useEffect, useMemo, type JSX } from "react";
import { useForm } from "react-hook-form";
import { useTranslation } from "react-i18next";
import { toast } from "sonner";

import {
  Dialog,
  DialogContent,
  DialogFooter,
  DialogHeader,
  DialogTitle,
} from "@/components/ui/dialog";
import { Form } from "@/components/ui/form";
import { AmountField } from "@/features/accounts/AmountField";
import { useCreateAccount } from "@/features/accounts/queries";
import {
  createAccountSchema,
  type CreateAccountInputValues,
} from "@/features/accounts/schemas";
import { PendingButton } from "@/components/form/PendingButton";
import { TextField } from "@/components/form/TextField";
import { toSupportedLanguage } from "@/i18n";
import { handleSubmitError } from "@/lib/forms/handleSubmitError";
import { zodInputResolver } from "@/lib/forms/zodInputResolver";

interface CreateAccountDialogProps {
  readonly open: boolean;
  readonly onOpenChange: (open: boolean) => void;
}

const fields = ["name", "opening_balance_cents"] as const;

export function CreateAccountDialog({
  open,
  onOpenChange,
}: CreateAccountDialogProps): JSX.Element {
  return (
    <Dialog open={open} onOpenChange={onOpenChange}>
      <DialogContent>
        <CreateAccountForm
          onDone={() => {
            onOpenChange(false);
          }}
        />
      </DialogContent>
    </Dialog>
  );
}

function CreateAccountForm({
  onDone,
}: {
  readonly onDone: () => void;
}): JSX.Element {
  const { t, i18n } = useTranslation();
  const language = toSupportedLanguage(i18n.resolvedLanguage);
  const schema = useMemo(() => createAccountSchema(language), [language]);
  const create = useCreateAccount();
  const form = useForm<CreateAccountInputValues>({
    resolver: zodInputResolver(schema),
    defaultValues: { name: "", opening_balance_cents: "" },
  });
  const { trigger, getFieldState } = form;

  // A shown amount error was produced by the old language's schema: validate again with the new one.
  useEffect(() => {
    if (getFieldState("opening_balance_cents").invalid) {
      void trigger("opening_balance_cents");
    }
  }, [schema, trigger, getFieldState]);

  const onSubmit = async (input: CreateAccountInputValues): Promise<void> => {
    // The resolver validated `input`; parsing again yields the typed cents.
    const parsed = schema.safeParse(input);
    if (!parsed.success) {
      return;
    }
    const { name, opening_balance_cents: cents } = parsed.data;

    try {
      await create.mutateAsync(
        cents === 0 ? { name } : { name, opening_balance_cents: cents },
      );
      toast.success(t("accounts.create.success"));
      onDone();
    } catch (error) {
      handleSubmitError(error, form.setError, fields);
    }
  };

  return (
    <>
      <DialogHeader>
        <DialogTitle>{t("accounts.create.title")}</DialogTitle>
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
            label={t("accounts.fields.name")}
            autoComplete="off"
          />
          <AmountField
            control={form.control}
            name="opening_balance_cents"
            label={t("accounts.fields.opening")}
            description={t("accounts.fields.openingHint")}
          />
          <DialogFooter>
            <PendingButton
              type="submit"
              className="min-h-11"
              pending={form.formState.isSubmitting}
            >
              {t("accounts.create.submit")}
            </PendingButton>
          </DialogFooter>
        </form>
      </Form>
    </>
  );
}
