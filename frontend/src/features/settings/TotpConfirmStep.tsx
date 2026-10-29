import { zodResolver } from "@hookform/resolvers/zod";
import QRCode from "qrcode";
import { useEffect, useState, type JSX } from "react";
import { useForm } from "react-hook-form";
import { useTranslation } from "react-i18next";

import { TextField } from "@/components/form/TextField";
import { Button } from "@/components/ui/button";
import { Form } from "@/components/ui/form";
import { confirmTotpSetup, type TotpSetup } from "@/features/settings/api";
import {
  confirmCodeSchema,
  type ConfirmCodeValues,
} from "@/features/settings/schemas";
import { handleSubmitError } from "@/lib/forms/handleSubmitError";

const fields = ["code"] as const;

interface TotpConfirmStepProps {
  /** Lives only as long as this step is mounted: the secret is never cached. */
  readonly setup: TotpSetup;
  readonly onDone: () => Promise<void>;
  readonly onCancel: () => void;
}

/** QR code (drawn from the setup URL) plus the secret as text for manual entry. */
function TotpQr({ setup }: { readonly setup: TotpSetup }): JSX.Element {
  const { t } = useTranslation();
  const [qr, setQr] = useState<string | null>(null);

  useEffect(() => {
    let active = true;
    void QRCode.toDataURL(setup.otpauth_url, { margin: 1, width: 192 }).then(
      (url) => {
        if (active) {
          setQr(url);
        }
      },
    );

    return () => {
      active = false;
    };
  }, [setup.otpauth_url]);

  return (
    <>
      <p>{t("settings.twoFactor.scan")}</p>
      {qr === null ? null : (
        <img
          src={qr}
          alt={t("settings.twoFactor.qrAlt")}
          width={192}
          height={192}
          className="self-center rounded-lg bg-ink-200"
        />
      )}
      <div>
        <p className="text-muted-foreground">
          {t("settings.twoFactor.secretLabel")}
        </p>
        <code className="font-sans tracking-wider break-all tabular-nums select-all">
          {setup.secret}
        </code>
      </div>
    </>
  );
}

/** Shows the QR code and the secret text, then confirms the first code from the app. */
export function TotpConfirmStep({
  setup,
  onDone,
  onCancel,
}: TotpConfirmStepProps): JSX.Element {
  const { t } = useTranslation();
  const form = useForm<ConfirmCodeValues>({
    resolver: zodResolver(confirmCodeSchema),
    defaultValues: { code: "" },
  });

  const submit = async (values: ConfirmCodeValues): Promise<void> => {
    try {
      await confirmTotpSetup(values.code);
      await onDone();
    } catch (error) {
      handleSubmitError(error, form.setError, fields);
    }
  };

  return (
    <div className="flex flex-col gap-3">
      <TotpQr setup={setup} />
      <Form {...form}>
        <form
          noValidate
          className="flex flex-col gap-3"
          onSubmit={(event) => void form.handleSubmit(submit)(event)}
        >
          <TextField
            control={form.control}
            name="code"
            label={t("settings.twoFactor.confirmCode")}
            inputMode="numeric"
            autoComplete="one-time-code"
            spellCheck={false}
          />
          <div className="flex gap-2">
            <Button
              type="submit"
              variant="outline"
              className="min-h-11 border-primary bg-transparent text-primary hover:bg-primary/10 active:bg-primary/20"
              disabled={form.formState.isSubmitting}
              aria-busy={form.formState.isSubmitting}
            >
              {t("settings.twoFactor.confirm")}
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
    </div>
  );
}
