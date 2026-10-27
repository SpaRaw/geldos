import type { JSX } from "react";
import { useTranslation } from "react-i18next";

import { Button } from "@/components/ui/button";
import { PaypalForm } from "@/features/settings/PaypalForm";
import { useSettings } from "@/features/settings/queries";

/** Loads the settings and shows the PayPal.me form, a skeleton or a retry prompt. */
export function PaypalSection(): JSX.Element {
  const { t } = useTranslation();
  const settings = useSettings();

  if (settings.isError) {
    return (
      <div className="flex flex-col items-start gap-2">
        <p role="alert">{t("settings.loadFailed")}</p>
        <Button className="min-h-11" onClick={() => void settings.refetch()}>
          {t("common.retry")}
        </Button>
      </div>
    );
  }

  if (settings.data === undefined) {
    return (
      <div
        role="status"
        aria-label={t("common.loading")}
        className="flex animate-pulse flex-col gap-3 motion-reduce:animate-none"
      >
        <div className="flex flex-col gap-2">
          <div className="h-3.5 w-1/3 rounded bg-muted/40" />
          <div className="h-11 rounded-lg bg-muted/40" />
          <div className="min-h-10" />
        </div>
        <div className="min-h-5" />
        <div className="min-h-11 w-24 rounded-lg bg-muted/40" />
      </div>
    );
  }

  return <PaypalForm initial={settings.data.paypal_me_name} />;
}
