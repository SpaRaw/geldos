import type { JSX } from "react";
import { useTranslation } from "react-i18next";
import { Outlet } from "react-router";

import { BottomNav, SideNav } from "@/app/MainNav";
import { LogoutButton } from "@/features/identity/LogoutButton";
import { useVerifiedToast } from "@/features/identity/useVerifiedToast";
import { VerifyEmailBanner } from "@/features/identity/VerifyEmailBanner";
import { NotificationBell } from "@/features/notifications/NotificationBell";
import { LanguageSwitcher } from "@/features/settings/LanguageSwitcher";
import { useServerLocale } from "@/features/settings/useServerLocale";

/** Responsive shell: header on top, side nav from `md`, bottom tab bar below `md`. */
export function AppLayout(): JSX.Element {
  const { t } = useTranslation();
  useVerifiedToast();
  useServerLocale();

  return (
    <div className="flex min-h-svh flex-col">
      <a
        href="#main-content"
        className="sr-only focus:not-sr-only focus:fixed focus:top-2 focus:left-2 focus:z-50 focus:flex focus:min-h-11 focus:items-center focus:rounded-lg focus:bg-background focus:px-4 focus:text-sm focus:font-medium focus:text-foreground focus:outline-2 focus:outline-foreground"
      >
        {t("nav.skipToContent")}
      </a>
      <header className="sticky top-0 z-10 flex h-14 shrink-0 items-center justify-between gap-2 border-b bg-background px-4">
        <span className="min-w-0 truncate font-heading text-lg font-semibold">
          {t("app.name")}
        </span>
        <div className="flex items-center gap-1">
          <NotificationBell />
          <LanguageSwitcher />
          <LogoutButton />
        </div>
      </header>
      <VerifyEmailBanner />
      <div className="flex flex-1">
        <SideNav />
        <main
          id="main-content"
          tabIndex={-1}
          className="min-w-0 flex-1 p-4 outline-none md:p-6"
        >
          <Outlet />
        </main>
      </div>
      <BottomNav />
    </div>
  );
}
