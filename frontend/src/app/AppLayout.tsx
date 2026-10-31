import { CaretLeftIcon } from "@phosphor-icons/react";
import { useState, type JSX } from "react";
import { useTranslation } from "react-i18next";
import { Link, Outlet, useMatches } from "react-router";

import { BottomNav, SideNav } from "@/app/MainNav";
import { isShellRouteHandle, type ShellRouteHandle } from "@/app/route-handle";
import { useVerifiedToast } from "@/features/identity/useVerifiedToast";
import { ContextQuickAddSheet } from "@/features/ledger/ContextQuickAddSheet";
import { VerifyEmailBanner } from "@/features/identity/VerifyEmailBanner";
import { NotificationBell } from "@/features/notifications/NotificationBell";
import { SharedAccountSettingsGear } from "@/features/shared-accounts/SettingsTriggers";
import { SharedExpenseSheet } from "@/features/shared-accounts/SharedExpenseSheet";
import { ProfileSheet } from "@/features/settings/ProfileSheet";
import { useServerLocale } from "@/features/settings/useServerLocale";

/** The deepest matched route that declares a `handle.titleKey` wins. */
function useShellHandle(): ShellRouteHandle | undefined {
  const handles = useMatches()
    .map((match) => match.handle)
    .filter(isShellRouteHandle);

  return handles.at(-1);
}

/** On a group screen the `+` books a group expense: the id of that group, else `null`. */
function useExpenseGroupId(
  handle: ShellRouteHandle | undefined,
): number | null {
  const id = Number(useMatches().at(-1)?.params["id"]);

  return handle?.sharedExpense === true && Number.isInteger(id) ? id : null;
}

/** Responsive shell: 52px header on top, side nav from `md`, bottom tab bar below `md`. */
export function AppLayout(): JSX.Element {
  const { t } = useTranslation();
  const handle = useShellHandle();
  const groupId = useExpenseGroupId(handle);
  const [adding, setAdding] = useState(false);
  const openAdd = (): void => {
    setAdding(true);
  };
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
      <header className="sticky top-0 z-10 flex h-13 shrink-0 items-center justify-between gap-2 border-b bg-background px-4">
        <div className="flex min-w-0 items-center gap-1">
          {handle?.back === undefined ? null : (
            <Link
              to={handle.back}
              aria-label={t("common.back")}
              className="-ml-3 flex min-h-11 min-w-11 items-center justify-center rounded-md text-foreground outline-none hover:bg-brand-900 focus-visible:ring-2 focus-visible:ring-ring"
            >
              <CaretLeftIcon aria-hidden="true" className="size-6" />
            </Link>
          )}
          <h1 className="min-w-0 truncate font-heading text-2xl font-medium tracking-tight">
            {handle === undefined ? t("app.name") : t(handle.titleKey)}
          </h1>
        </div>
        <div className="flex shrink-0 items-center gap-1">
          {handle?.sharedAccountSettings === true ? (
            <SharedAccountSettingsGear />
          ) : null}
          <NotificationBell />
          <ProfileSheet />
        </div>
      </header>
      <VerifyEmailBanner />
      <div className="flex flex-1">
        <SideNav onAdd={openAdd} />
        <main
          id="main-content"
          tabIndex={-1}
          className="min-w-0 flex-1 p-4 outline-none md:p-6"
        >
          <Outlet />
        </main>
      </div>
      <BottomNav onAdd={openAdd} />
      {groupId === null ? (
        <ContextQuickAddSheet open={adding} onOpenChange={setAdding} />
      ) : (
        <SharedExpenseSheet
          accountId={groupId}
          transaction={null}
          open={adding}
          onOpenChange={setAdding}
        />
      )}
    </div>
  );
}
