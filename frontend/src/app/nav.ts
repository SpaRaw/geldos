import {
  HandCoins,
  LayoutDashboard,
  Settings,
  Users,
  Wallet,
  type LucideIcon,
} from "lucide-react";

interface NavItemShape {
  /** Route path the item links to. */
  readonly to: string;
  /** i18n key of the visible label (also used as the page heading). */
  readonly labelKey: string;
  readonly icon: LucideIcon;
}

/** Single source of truth for the side nav and the bottom tab bar. */
export const navItems = [
  { to: "/", labelKey: "nav.overview", icon: LayoutDashboard },
  { to: "/accounts", labelKey: "nav.accounts", icon: Wallet },
  { to: "/shared", labelKey: "nav.shared", icon: HandCoins },
  { to: "/friends", labelKey: "nav.friends", icon: Users },
  { to: "/settings", labelKey: "nav.settings", icon: Settings },
] as const satisfies readonly NavItemShape[];

export type NavItem = (typeof navItems)[number];
export type NavLabelKey = NavItem["labelKey"];
