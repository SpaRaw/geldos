import type { JSX } from "react";
import { useTranslation } from "react-i18next";

import { Toaster } from "@/components/ui/sonner";

/** The single toast outlet of the app. Features call `toast.*` from `sonner`; they never mount their own. */
export function AppToaster(): JSX.Element {
  const { t } = useTranslation();

  // Top placement: bottom toasts would cover the sticky mobile BottomNav.
  return (
    <Toaster
      position="top-center"
      containerAriaLabel={t("notifications.label")}
    />
  );
}
