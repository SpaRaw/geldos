import { zodResolver } from "@hookform/resolvers/zod";
import { useQueryClient } from "@tanstack/react-query";
import type { JSX } from "react";
import { useForm } from "react-hook-form";
import { useTranslation } from "react-i18next";
import { useSearchParams } from "react-router";

import { Card, CardContent, CardHeader } from "@/components/ui/card";
import { Form } from "@/components/ui/form";
import { register } from "@/features/identity/api";
import { AuthFormFooter } from "@/features/identity/AuthFormFooter";
import { currentUserKey } from "@/features/identity/queries";
import { RateLimitNotice } from "@/features/identity/RateLimitNotice";
import {
  registerSchema,
  type RegisterValues,
} from "@/features/identity/schemas";
import { TextField } from "@/features/identity/TextField";
import { useAuthSubmit } from "@/features/identity/useAuthSubmit";
import { useDocumentTitle } from "@/lib/hooks/useDocumentTitle";

const fields = [
  "username",
  "email",
  "password",
  "password_confirmation",
] as const;

export function RegisterPage(): JSX.Element {
  const { t } = useTranslation();
  useDocumentTitle(t("identity.register.title"), t("app.name"));
  const queryClient = useQueryClient();
  const [params] = useSearchParams();
  const form = useForm<RegisterValues>({
    resolver: zodResolver(registerSchema),
    defaultValues: {
      username: "",
      email: "",
      password: "",
      password_confirmation: "",
    },
  });
  const { wait, submit } = useAuthSubmit(form, fields);

  const onSubmit = submit(async (values) => {
    const user = await register(values);

    // The server logged the new user in. GuestOnly redirects once the user is in the cache.
    queryClient.setQueryData(currentUserKey, user);
  });

  const next = params.get("next");
  const loginTo =
    next === null ? "/login" : `/login?next=${encodeURIComponent(next)}`;

  return (
    <Card>
      <CardHeader>
        <h1 className="font-heading text-2xl font-semibold">
          {t("identity.register.title")}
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
              name="username"
              label={t("identity.fields.username")}
              autoComplete="username"
              spellCheck={false}
            />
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
              description={t("identity.register.passwordHint")}
              type="password"
              autoComplete="new-password"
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
            submitLabel={t("identity.register.submit")}
            submitting={form.formState.isSubmitting}
            alternateTo={loginTo}
            alternateLabel={t("identity.register.toLogin")}
          />
        </form>
      </Form>
    </Card>
  );
}
