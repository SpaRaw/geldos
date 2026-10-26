import type { JSX, ReactNode } from "react";
import { useTranslation } from "react-i18next";
import { Outlet } from "react-router";

import { LanguageSwitcher } from "@/features/settings/LanguageSwitcher";

/** Frame of the public pages (login, register): no app navigation. */
interface AuthLayoutProps {
  /** Content instead of the matched child route (used while the session check runs). */
  readonly children?: ReactNode;
}

export function AuthLayout({ children }: AuthLayoutProps): JSX.Element {
  const { t } = useTranslation();

  return (
    <div className="flex min-h-svh flex-col pt-safe pb-safe">
      <header className="flex h-14 shrink-0 items-center justify-between gap-2 px-4">
        <span className="min-w-0 truncate font-heading text-lg font-semibold">
          {t("app.name")}
        </span>
        <LanguageSwitcher />
      </header>
      <main
        id="main-content"
        className="mx-auto flex w-full max-w-md flex-1 flex-col justify-center p-4"
      >
        {children ?? <Outlet />}
      </main>
    </div>
  );
}
