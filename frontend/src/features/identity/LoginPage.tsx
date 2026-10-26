import { zodResolver } from "@hookform/resolvers/zod";
import { useQueryClient } from "@tanstack/react-query";
import type { JSX } from "react";
import { useForm } from "react-hook-form";
import { useTranslation } from "react-i18next";
import { Link, useSearchParams } from "react-router";
import { toast } from "sonner";

import { Button } from "@/components/ui/button";
import { Card, CardContent, CardHeader } from "@/components/ui/card";
import { Form } from "@/components/ui/form";
import { fetchCurrentUser, login } from "@/features/identity/api";
import { AuthFormFooter } from "@/features/identity/AuthFormFooter";
import { currentUserKey } from "@/features/identity/queries";
import { RateLimitNotice } from "@/features/identity/RateLimitNotice";
import { RememberField } from "@/features/identity/RememberField";
import { loginSchema, type LoginValues } from "@/features/identity/schemas";
import { TextField } from "@/features/identity/TextField";
import { useAuthSubmit } from "@/features/identity/useAuthSubmit";
import { useDocumentTitle } from "@/lib/hooks/useDocumentTitle";

const fields = ["email", "password"] as const;

export function LoginPage(): JSX.Element {
  const { t } = useTranslation();
  useDocumentTitle(t("identity.login.title"), t("app.name"));
  const queryClient = useQueryClient();
  const [params] = useSearchParams();
  const form = useForm<LoginValues>({
    resolver: zodResolver(loginSchema),
    defaultValues: { email: "", password: "", remember: false },
  });
  const { wait, submit } = useAuthSubmit(form, fields);

  const onSubmit = submit(async (values) => {
    if ((await login(values)) === "two_factor") {
      toast.error(t("identity.login.twoFactorUnavailable"));

      return;
    }

    // GuestOnly redirects (to `next` or `/`) as soon as the user is in the cache.
    queryClient.setQueryData(currentUserKey, await fetchCurrentUser());
  });

  const next = params.get("next");
  const registerTo =
    next === null ? "/register" : `/register?next=${encodeURIComponent(next)}`;

  return (
    <Card>
      <CardHeader>
        <h1 className="font-heading text-2xl font-semibold">
          {t("identity.login.title")}
        </h1>
      </CardHeader>
      <Form {...form}>
        <form
          noValidate
          onSubmit={(event) => void form.handleSubmit(onSubmit)(event)}
        >
          <CardContent className="flex flex-col gap-4">
            <TextField
              control={form.control}
              name="email"
              label={t("identity.fields.email")}
              type="email"
              inputMode="email"
              autoComplete="email"
            />
            <TextField
              control={form.control}
              name="password"
              label={t("identity.fields.password")}
              type="password"
              autoComplete="current-password"
            />
            <RememberField
              control={form.control}
              label={t("identity.fields.remember")}
            />
            <Button asChild variant="link" className="min-h-11 self-start px-0">
              <Link to="/forgot-password">{t("identity.login.toForgot")}</Link>
            </Button>
            {wait === null ? null : <RateLimitNotice wait={wait} />}
          </CardContent>
          <AuthFormFooter
            submitLabel={t("identity.login.submit")}
            submitting={form.formState.isSubmitting}
            alternateTo={registerTo}
            alternateLabel={t("identity.login.toRegister")}
          />
        </form>
      </Form>
    </Card>
  );
}
