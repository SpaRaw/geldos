import { zodResolver } from "@hookform/resolvers/zod";
import type { JSX } from "react";
import { useForm, useWatch } from "react-hook-form";
import { useTranslation } from "react-i18next";
import { toast } from "sonner";

import { Button } from "@/components/ui/button";
import { Form } from "@/components/ui/form";
import { TextField } from "@/features/identity/TextField";
import { useUpdateSettings } from "@/features/settings/queries";
import { paypalSchema, type PaypalValues } from "@/features/settings/schemas";
import { handleSubmitError } from "@/lib/forms/handleSubmitError";

interface PaypalFormProps {
  readonly initial: string | null;
}

/** PayPal.me name with a live link preview. An empty value clears the stored name. */
export function PaypalForm({ initial }: PaypalFormProps): JSX.Element {
  const { t } = useTranslation();
  const { mutateAsync } = useUpdateSettings();
  const form = useForm<PaypalValues>({
    resolver: zodResolver(paypalSchema),
    defaultValues: { paypal_me_name: initial ?? "" },
  });
  const typed = useWatch({ control: form.control, name: "paypal_me_name" });
  const name = typed.trim();
  const previewable = paypalSchema.safeParse({ paypal_me_name: name }).success;

  const onSubmit = async (values: PaypalValues): Promise<void> => {
    try {
      const saved = await mutateAsync({
        paypal_me_name: values.paypal_me_name,
      });
      form.reset({ paypal_me_name: saved.paypal_me_name ?? "" });
      toast.success(t("settings.saved"));
    } catch (error) {
      handleSubmitError(error, form.setError, ["paypal_me_name"]);
    }
  };

  return (
    <Form {...form}>
      <form
        noValidate
        className="flex flex-col gap-3"
        onSubmit={(event) => void form.handleSubmit(onSubmit)(event)}
      >
        <TextField
          control={form.control}
          name="paypal_me_name"
          label={t("settings.paypal.label")}
          description={t("settings.paypal.hint")}
          descriptionClassName="min-h-10"
          autoComplete="off"
          spellCheck={false}
        />
        <p aria-live="polite" className="min-h-5 text-sm text-muted-foreground">
          {name !== "" && previewable
            ? t("settings.paypal.preview", { link: `paypal.me/${name}` })
            : null}
        </p>
        <Button
          type="submit"
          className="min-h-11 self-start"
          disabled={form.formState.isSubmitting}
          aria-busy={form.formState.isSubmitting}
        >
          {t("settings.save")}
        </Button>
      </form>
    </Form>
  );
}
