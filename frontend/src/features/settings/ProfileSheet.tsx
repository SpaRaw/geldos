import type { JSX } from "react";
import { useTranslation } from "react-i18next";

import { BottomSheet } from "@/components/BottomSheet";
import { Dialog, DialogTrigger } from "@/components/ui/dialog";
import { LogoutButton } from "@/features/identity/LogoutButton";
import { useCurrentUser } from "@/features/identity/queries";
import { LanguageSwitcher } from "@/features/settings/LanguageSwitcher";
import { PaypalSection } from "@/features/settings/PaypalSection";
import { TwoFactorSection } from "@/features/settings/TwoFactorSection";

const avatarClasses =
  "flex shrink-0 items-center justify-center rounded-full border border-brand-700 bg-brand-900 font-medium text-brand-200 select-none";

/** Avatar button in the header. It opens the profile sheet with language, PayPal.me name and logout. */
export function ProfileSheet(): JSX.Element {
  const { t } = useTranslation();
  const user = useCurrentUser().data;
  const initial = (user?.username ?? "").slice(0, 1).toUpperCase();

  return (
    <Dialog>
      <DialogTrigger asChild>
        <button
          type="button"
          aria-label={t("profile.open")}
          className="flex min-h-11 min-w-11 items-center justify-center rounded-md outline-none focus-visible:ring-2 focus-visible:ring-ring"
        >
          <span
            aria-hidden="true"
            className={`${avatarClasses} size-8.5 text-sm`}
          >
            {initial}
          </span>
        </button>
      </DialogTrigger>
      <BottomSheet title={t("profile.title")}>
        <div className="flex items-center gap-3">
          <span
            aria-hidden="true"
            className={`${avatarClasses} size-13 text-lg`}
          >
            {initial}
          </span>
          <div className="min-w-0">
            <p className="truncate text-lg font-medium">{user?.username}</p>
            <p className="truncate text-sm text-muted-foreground">
              {user?.email}
            </p>
          </div>
        </div>

        <div className="h-px rule-fade" aria-hidden="true" />

        <div className="flex flex-col gap-2">
          <span className="text-xs tracking-widest text-muted-foreground uppercase">
            {t("settings.language")}
          </span>
          <LanguageSwitcher />
        </div>

        <PaypalSection />

        <TwoFactorSection />

        <div className="h-px rule-fade" aria-hidden="true" />

        <LogoutButton />
      </BottomSheet>
    </Dialog>
  );
}
