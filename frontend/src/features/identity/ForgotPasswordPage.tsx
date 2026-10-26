import { zodResolver } from "@hookform/resolvers/zod";
import type { JSX } from "react";
import { useState } from "react";
import { useForm } from "react-hook-form";
import { useTranslation } from "react-i18next";
import { Link } from "react-router";

import { Button } from "@/components/ui/button";
import { Card, CardContent, CardHeader } from "@/components/ui/card";
import { Form } from "@/components/ui/form";
import { forgotPassword } from "@/features/identity/api";
import { AuthFormFooter } from "@/features/identity/AuthFormFooter";
import { RateLimitNotice } from "@/features/identity/RateLimitNotice";
import {
  forgotPasswordSchema,
  type ForgotPasswordValues,
} from "@/features/identity/schemas";
import { TextField } from "@/features/identity/TextField";
import { useAuthSubmit } from "@/features/identity/useAuthSubmit";
import { useDocumentTitle } from "@/lib/hooks/useDocumentTitle";

const fields = ["email"] as const;

export function ForgotPasswordPage(): JSX.Element {
  const { t } = useTranslation();
  useDocumentTitle(t("identity.forgot.title"), t("app.name"));
  const [sent, setSent] = useState(false);
  const form = useForm<ForgotPasswordValues>({
    resolver: zodResolver(forgotPasswordSchema),
    defaultValues: { email: "" },
  });
  const { wait, submit } = useAuthSubmit(form, fields);

  const onSubmit = submit(async (values) => {
    await forgotPassword(values.email);
    setSent(true);
  });

  return (
    <Card>
      <CardHeader>
        <h1 className="font-heading text-2xl font-semibold">
          {t("identity.forgot.title")}
        </h1>
      </CardHeader>
      {sent ? (
        <CardContent className="flex flex-col gap-4">
          <p role="status">{t("identity.forgot.sent")}</p>
          <Button asChild variant="link" className="min-h-11">
            <Link to="/login">{t("identity.forgot.toLogin")}</Link>
          </Button>
        </CardContent>
      ) : (
        <Form {...form}>
          <form
            noValidate
            onSubmit={(event) => void form.handleSubmit(onSubmit)(event)}
          >
            <CardContent className="flex flex-col gap-4">
              <p className="text-sm text-muted-foreground">
                {t("identity.forgot.intro")}
              </p>
              <TextField
                control={form.control}
                name="email"
                label={t("identity.fields.email")}
                type="email"
                inputMode="email"
                autoComplete="email"
              />
              {wait === null ? null : <RateLimitNotice wait={wait} />}
            </CardContent>
            <AuthFormFooter
              submitLabel={t("identity.forgot.submit")}
              submitting={form.formState.isSubmitting}
              alternateTo="/login"
              alternateLabel={t("identity.forgot.toLogin")}
            />
          </form>
        </Form>
      )}
    </Card>
  );
}
