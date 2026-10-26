import type { JSX } from "react";
import { useState } from "react";
import { useTranslation } from "react-i18next";
import { toast } from "sonner";

import { Button } from "@/components/ui/button";
import { resendVerification } from "@/features/identity/api";
import { useCurrentUser } from "@/features/identity/queries";
import { RateLimitNotice } from "@/features/identity/RateLimitNotice";
import {
  readRateLimit,
  type RateLimitWait,
} from "@/features/identity/rateLimit";

/** Shown on every app page while the signed-in user has not confirmed the email address. */
export function VerifyEmailBanner(): JSX.Element | null {
  const { t } = useTranslation();
  const { data } = useCurrentUser();
  const [pending, setPending] = useState(false);
  const [wait, setWait] = useState<RateLimitWait | null>(null);

  // `undefined` while loading or for a guest; only an explicit `null` means unverified.
  if (data?.email_verified_at !== null) {
    return null;
  }

  const resend = async (): Promise<void> => {
    setPending(true);
    setWait(null);

    try {
      await resendVerification();
      toast.success(t("identity.verify.resent"));
    } catch (error) {
      const limit = readRateLimit(error);

      if (limit === null) {
        toast.error(t("errors.generic"));
      } else {
        setWait(limit);
      }
    } finally {
      setPending(false);
    }
  };

  return (
    <section
      aria-label={t("identity.verify.banner")}
      className="flex flex-col gap-2 border-b bg-muted px-4 py-3 text-sm sm:flex-row sm:items-center sm:justify-between"
    >
      <p>{t("identity.verify.banner")}</p>
      <div className="flex flex-col gap-2">
        <Button
          variant="outline"
          className="min-h-11"
          disabled={pending}
          onClick={() => void resend()}
        >
          {t("identity.verify.resend")}
        </Button>
        {wait === null ? null : <RateLimitNotice wait={wait} />}
      </div>
    </section>
  );
}
