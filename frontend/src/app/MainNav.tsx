import type { JSX } from "react";
import { useTranslation } from "react-i18next";
import { NavLink } from "react-router";

import { navItems, type NavItem } from "@/app/nav";
import { cn } from "@/lib/utils";

type NavLayout = "side" | "bottom";

const sharedClasses =
  "relative transition-colors hover:bg-sidebar-accent hover:text-sidebar-accent-foreground focus-visible:-outline-offset-2 focus-visible:outline-2 focus-visible:outline-sidebar-foreground";

// Active state is never colour-only: besides the accent background a bar marks the item.
const layoutClasses: Record<NavLayout, { base: string; active: string }> = {
  side: {
    base: "flex min-h-11 items-center gap-3 rounded-lg px-3 text-sm font-medium",
    active:
      "bg-sidebar-accent text-sidebar-accent-foreground before:absolute before:inset-y-2 before:left-0 before:w-1 before:rounded-full before:bg-sidebar-foreground",
  },
  // The type scale allows text-xs for these five tab bar labels only (.claude/agents/ui-designer.md).
  // Tabs are content-sized (flex-auto), so the five labels share the row. At 320 px text-sm needs
  // about 334 px for them but only about 300 px are free: the built app overflows (scrollWidth 323)
  // and fails the e2e "narrowest supported viewport" check, which also keeps labels on one line.
  bottom: {
    base: "flex min-h-14 w-full flex-col items-center justify-center gap-0.5 px-0.5 text-center text-xs font-medium wrap-break-word",
    active:
      "bg-sidebar-accent text-sidebar-accent-foreground before:absolute before:inset-x-3 before:top-0 before:h-0.5 before:rounded-full before:bg-sidebar-foreground",
  },
};

interface NavItemLinkProps {
  readonly item: NavItem;
  readonly layout: NavLayout;
}

function NavItemLink({ item, layout }: NavItemLinkProps): JSX.Element {
  const { t } = useTranslation();
  const Icon = item.icon;
  const classes = layoutClasses[layout];

  return (
    <NavLink
      to={item.to}
      end={item.to === "/"}
      className={({ isActive }) =>
        cn(sharedClasses, classes.base, isActive && classes.active)
      }
    >
      <Icon aria-hidden="true" className="size-5 shrink-0" />
      <span>{t(item.labelKey)}</span>
    </NavLink>
  );
}

/** Sidebar navigation, visible from the `md` breakpoint up. */
export function SideNav(): JSX.Element {
  const { t } = useTranslation();

  return (
    <nav
      aria-label={t("nav.label")}
      className="hidden w-56 shrink-0 border-r border-sidebar-border bg-sidebar text-sidebar-foreground md:block"
    >
      <ul className="sticky top-14 flex flex-col gap-1 p-2">
        {navItems.map((item) => (
          <li key={item.to}>
            <NavItemLink item={item} layout="side" />
          </li>
        ))}
      </ul>
    </nav>
  );
}

/** Bottom tab bar, visible below the `md` breakpoint. Respects the device safe area. */
export function BottomNav(): JSX.Element {
  const { t } = useTranslation();

  return (
    <nav
      aria-label={t("nav.label")}
      className="sticky bottom-0 z-10 border-t border-sidebar-border bg-sidebar pb-safe text-sidebar-foreground md:hidden"
    >
      <ul className="flex">
        {navItems.map((item) => (
          <li key={item.to} className="flex min-w-0 flex-auto">
            <NavItemLink item={item} layout="bottom" />
          </li>
        ))}
      </ul>
    </nav>
  );
}
