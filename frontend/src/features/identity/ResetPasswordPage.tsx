import { zodResolver } from "@hookform/resolvers/zod";
import type { JSX } from "react";
import { useForm } from "react-hook-form";
import { useTranslation } from "react-i18next";
import { Link, useNavigate, useSearchParams } from "react-router";
import { toast } from "sonner";

import { Button } from "@/components/ui/button";
import { Card, CardContent, CardHeader } from "@/components/ui/card";
import { Form } from "@/components/ui/form";
import { resetPassword } from "@/features/identity/api";
import { AuthFormFooter } from "@/features/identity/AuthFormFooter";
import { RateLimitNotice } from "@/features/identity/RateLimitNotice";
import {
  resetPasswordSchema,
  type ResetPasswordValues,
} from "@/features/identity/schemas";
import { TextField } from "@/features/identity/TextField";
import { useAuthSubmit } from "@/features/identity/useAuthSubmit";
import { useDocumentTitle } from "@/lib/hooks/useDocumentTitle";

const fields = ["password", "password_confirmation"] as const;

export function ResetPasswordPage(): JSX.Element {
  const { t } = useTranslation();
  useDocumentTitle(t("identity.reset.title"), t("app.name"));
  const navigate = useNavigate();
  const [params] = useSearchParams();
  const token = params.get("token") ?? "";
  const email = params.get("email") ?? "";
  const form = useForm<ResetPasswordValues>({
    resolver: zodResolver(resetPasswordSchema),
    defaultValues: { password: "", password_confirmation: "" },
  });
  const { wait, submit } = useAuthSubmit(form, fields);

  const onSubmit = submit(async (values) => {
    await resetPassword({ ...values, token, email });
    toast.success(t("identity.reset.success"));
    await navigate("/login", { replace: true });
  });

  return (
    <Card>
      <CardHeader>
        <h1 className="font-heading text-2xl font-semibold">
          {t("identity.reset.title")}
        </h1>
      </CardHeader>
      {token === "" || email === "" ? (
        <CardContent className="flex flex-col gap-4">
          <p role="alert">{t("identity.reset.invalidLink")}</p>
          <Button asChild className="min-h-11">
            <Link to="/forgot-password">{t("identity.reset.requestNew")}</Link>
          </Button>
        </CardContent>
      ) : (
        <Form {...form}>
          <form
            noValidate
            onSubmit={(event) => void form.handleSubmit(onSubmit)(event)}
          >
            <CardContent className="flex flex-col gap-4">
              <TextField
                control={form.control}
                name="password"
                label={t("identity.fields.password")}
                type="password"
                autoComplete="new-password"
                description={t("identity.register.passwordHint")}
              />
              <TextField
                control={form.control}
                name="password_confirmation"
                label={t("identity.fields.passwordConfirmation")}
                type="password"
                autoComplete="new-password"
              />
              {wait === null ? null : <RateLimitNotice wait={wait} />}
            </CardContent>
            <AuthFormFooter
              submitLabel={t("identity.reset.submit")}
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
