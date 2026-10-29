import { zodResolver } from "@hookform/resolvers/zod";
import type { JSX } from "react";
import { useForm } from "react-hook-form";
import { useTranslation } from "react-i18next";

import { TextField } from "@/components/form/TextField";
import { Button } from "@/components/ui/button";
import { Form } from "@/components/ui/form";
import {
  passwordSchema,
  type PasswordValues,
} from "@/features/settings/schemas";
import { handleSubmitError } from "@/lib/forms/handleSubmitError";

const fields = ["password"] as const;

interface PasswordStepProps {
  readonly submitLabel: string;
  readonly onSubmit: (password: string) => Promise<void>;
  readonly onCancel: () => void;
}

/** Asks for the current password before a 2FA change. Server errors land on the field. */
export function PasswordStep({
  submitLabel,
  onSubmit,
  onCancel,
}: PasswordStepProps): JSX.Element {
  const { t } = useTranslation();
  const form = useForm<PasswordValues>({
    resolver: zodResolver(passwordSchema),
    defaultValues: { password: "" },
  });

  const submit = async (values: PasswordValues): Promise<void> => {
    try {
      await onSubmit(values.password);
    } catch (error) {
      handleSubmitError(error, form.setError, fields);
    }
  };

  return (
    <Form {...form}>
      <form
        noValidate
        className="flex flex-col gap-3"
        onSubmit={(event) => void form.handleSubmit(submit)(event)}
      >
        <TextField
          control={form.control}
          name="password"
          label={t("settings.twoFactor.password")}
          type="password"
          autoComplete="current-password"
        />
        <div className="flex gap-2">
          <Button
            type="submit"
            variant="outline"
            className="min-h-11 border-primary bg-transparent text-primary hover:bg-primary/10 active:bg-primary/20"
            disabled={form.formState.isSubmitting}
            aria-busy={form.formState.isSubmitting}
          >
            {submitLabel}
          </Button>
          <Button
            type="button"
            variant="outline"
            className="min-h-11"
            onClick={onCancel}
          >
            {t("settings.twoFactor.cancel")}
          </Button>
        </div>
      </form>
    </Form>
  );
}
