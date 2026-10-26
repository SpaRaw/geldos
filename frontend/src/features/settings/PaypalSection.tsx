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
        className="h-40 animate-pulse rounded-lg bg-muted/40 motion-reduce:animate-none"
      />
    );
  }

  return <PaypalForm initial={settings.data.paypal_me_name} />;
}
