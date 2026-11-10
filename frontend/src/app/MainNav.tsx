import { PlusIcon } from "@phosphor-icons/react";
import { Fragment, type JSX } from "react";
import { useTranslation } from "react-i18next";
import { NavLink } from "react-router";

import { navItems, type NavItem } from "@/app/nav";
import { Button } from "@/components/ui/button";
import { cn } from "@/lib/utils";

interface AddProps {
  /** Opens the quick-add sheet. */
  readonly onAdd: () => void;
}

const addOutline =
  "border-primary bg-background text-primary hover:bg-primary/10 active:bg-primary/20 dark:bg-background";

// The raised FAB must stay opaque so the nav divider never shows through. The outline variant's
// `dark:hover:bg-input/50` is translucent, so hover and active set opaque fills for dark too.
const fabOutline =
  "relative z-10 border-primary bg-background text-primary hover:bg-brand-900 active:bg-brand-800 dark:bg-background dark:hover:bg-brand-900 dark:active:bg-brand-800";

/** The `+` sits in the middle of the tab bar: after the second of four items. */
const addPosition = 2;

type NavLayout = "side" | "bottom";

const sharedClasses =
  "relative transition-colors focus-visible:-outline-offset-2 focus-visible:outline-2 focus-visible:outline-ring";

// Active state is never colour-only: besides the accent colour and the filled icon a bar marks the item.
const layoutClasses: Record<NavLayout, { base: string; active: string }> = {
  side: {
    base: "flex min-h-11 items-center gap-3 rounded-md px-3 text-sm font-medium text-muted-foreground hover:bg-brand-900 hover:text-foreground",
    active:
      "bg-brand-900 text-brand-300 hover:text-brand-300 before:absolute before:inset-y-2 before:left-0 before:w-0.5 before:rounded-full before:bg-primary",
  },
  // Tabs are content-sized (flex-auto), so the four labels share the row. A glowing 2px bar marks the active tab.
  bottom: {
    base: "flex min-h-14 w-full flex-col items-center justify-center gap-0.5 px-0.5 text-center text-xs font-medium text-muted-foreground wrap-break-word hover:text-foreground",
    active:
      "text-primary hover:text-primary before:glow-primary before:absolute before:inset-x-3 before:top-0 before:h-0.5 before:rounded-full before:bg-primary",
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
      {({ isActive }) => (
        <>
          <Icon
            aria-hidden="true"
            weight={isActive ? "fill" : "regular"}
            className="size-6 shrink-0"
          />
          <span>{t(item.labelKey)}</span>
        </>
      )}
    </NavLink>
  );
}

/** Sidebar navigation, visible from the `md` breakpoint up. */
export function SideNav({ onAdd }: AddProps): JSX.Element {
  const { t } = useTranslation();

  return (
    <nav
      aria-label={t("nav.label")}
      className="hidden w-56 shrink-0 border-r border-border md:block"
    >
      <ul className="sticky top-13 flex flex-col gap-1 p-2">
        <li className="pb-2">
          <Button
            type="button"
            variant="outline"
            onClick={onAdd}
            className={cn("min-h-11 w-full gap-2", addOutline)}
          >
            <PlusIcon aria-hidden="true" className="size-5" />
            {t("ledger.addLong")}
          </Button>
        </li>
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
export function BottomNav({ onAdd }: AddProps): JSX.Element {
  const { t } = useTranslation();

  return (
    <nav
      aria-label={t("nav.label")}
      className="sticky bottom-0 z-10 bg-card/92 pb-safe backdrop-blur md:hidden"
    >
      <span
        aria-hidden="true"
        className="pointer-events-none absolute inset-x-0 top-0 h-px rule-fade-top"
      />
      <ul className="flex">
        {navItems.map((item, index) => (
          <Fragment key={item.to}>
            {index === addPosition ? (
              <li className="flex flex-none items-center justify-center px-2">
                <Button
                  type="button"
                  variant="outline"
                  aria-label={t("ledger.add")}
                  onClick={onAdd}
                  className={cn(
                    "-mt-3.5 size-13.5 rounded-full glow-primary",
                    fabOutline,
                  )}
                >
                  <PlusIcon aria-hidden="true" className="size-6.5" />
                </Button>
              </li>
            ) : null}
            <li className="flex min-w-0 flex-auto">
              <NavItemLink item={item} layout="bottom" />
            </li>
          </Fragment>
        ))}
      </ul>
    </nav>
  );
}
