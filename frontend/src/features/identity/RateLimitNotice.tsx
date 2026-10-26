import type { JSX } from "react";
import { useTranslation } from "react-i18next";

import type { RateLimitWait } from "@/features/identity/rateLimit";

interface RateLimitNoticeProps {
  readonly wait: RateLimitWait;
}

/** Shown after a 429: tells the user to wait instead of retrying blindly. */
export function RateLimitNotice({ wait }: RateLimitNoticeProps): JSX.Element {
  const { t } = useTranslation();

  return (
    <p role="alert" className="text-sm text-destructive">
      {wait.seconds === null
        ? t("identity.rateLimit.wait")
        : t("identity.rateLimit.waitSeconds", { seconds: wait.seconds })}
    </p>
  );
}
