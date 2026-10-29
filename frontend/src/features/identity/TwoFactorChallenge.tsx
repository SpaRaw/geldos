import { zodResolver } from "@hookform/resolvers/zod";
import type { JSX } from "react";
import { useForm } from "react-hook-form";
import { useTranslation } from "react-i18next";
import { toast } from "sonner";

import { TextField } from "@/components/form/TextField";
import { Button } from "@/components/ui/button";
import {
  Card,
  CardContent,
  CardFooter,
  CardHeader,
} from "@/components/ui/card";
import { Form } from "@/components/ui/form";
import {
  resendTwoFactorCode,
  submitTwoFactorCode,
  type TwoFactorMethod,
} from "@/features/identity/api";
import { RateLimitNotice } from "@/features/identity/RateLimitNotice";
import {
  twoFactorCodeSchema,
  type TwoFactorCodeValues,
} from "@/features/identity/schemas";
import { useAuthSubmit } from "@/features/identity/useAuthSubmit";

interface TwoFactorChallengeProps {
  readonly method: TwoFactorMethod;
  /** Called after the server accepted the code and started the session. */
  readonly onVerified: () => Promise<void>;
  readonly onBack: () => void;
}

const fields = ["code"] as const;

/** Second login step: one-time code field, a resend for email codes, and a way back. */
export function TwoFactorChallenge({
  method,
  onVerified,
  onBack,
}: TwoFactorChallengeProps): JSX.Element {
  const { t } = useTranslation();
  const form = useForm<TwoFactorCodeValues>({
    resolver: zodResolver(twoFactorCodeSchema),
    defaultValues: { code: "" },
  });
  const verify = useAuthSubmit(form, fields);
  const resend = useAuthSubmit(form, fields);

  const onSubmit = verify.submit(async (values) => {
    await submitTwoFactorCode(values.code);
    await onVerified();
  });

  const onResend = resend.submit(async () => {
    await resendTwoFactorCode();
    toast.success(t("identity.twoFactor.resent"));
  });

  const wait = verify.wait ?? resend.wait;

  return (
    <Card>
      <CardHeader>
        <h1 className="font-heading text-2xl font-semibold">
          {t("identity.twoFactor.title")}
        </h1>
        <p className="text-sm text-muted-foreground">
          {t(`identity.twoFactor.${method}`)}
        </p>
      </CardHeader>
      <Form {...form}>
        <form
          noValidate
          onSubmit={(event) => void form.handleSubmit(onSubmit)(event)}
        >
          <CardContent className="flex flex-col gap-4">
            <TextField
              control={form.control}
              name="code"
              label={t("identity.twoFactor.code")}
              inputMode="numeric"
              autoComplete="one-time-code"
              spellCheck={false}
            />
            {wait === null ? null : <RateLimitNotice wait={wait} />}
          </CardContent>
          <CardFooter className="mt-4 flex flex-col items-stretch gap-3">
            <Button
              type="submit"
              className="min-h-11"
              disabled={form.formState.isSubmitting}
              aria-busy={form.formState.isSubmitting}
            >
              {t("identity.twoFactor.submit")}
            </Button>
            {method === "email" ? (
              <Button
                type="button"
                variant="outline"
                className="min-h-11"
                onClick={() => void onResend({ code: "" })}
              >
                {t("identity.twoFactor.resend")}
              </Button>
            ) : null}
            <Button
              type="button"
              variant="link"
              className="min-h-11"
              onClick={onBack}
            >
              {t("identity.twoFactor.back")}
            </Button>
          </CardFooter>
        </form>
      </Form>
    </Card>
  );
}
