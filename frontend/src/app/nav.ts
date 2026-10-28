import {
  HandCoinsIcon,
  SquaresFourIcon,
  UsersIcon,
  WalletIcon,
  type Icon,
} from "@phosphor-icons/react";

interface NavItemShape {
  /** Route path the item links to. */
  readonly to: string;
  /** i18n key of the visible label. */
  readonly labelKey: string;
  readonly icon: Icon;
}

/** Single source of truth for the side nav and the bottom tab bar. Settings live in the profile sheet. */
export const navItems = [
  { to: "/", labelKey: "nav.overview", icon: SquaresFourIcon },
  { to: "/accounts", labelKey: "nav.accounts", icon: WalletIcon },
  { to: "/shared", labelKey: "nav.shared", icon: HandCoinsIcon },
  { to: "/friends", labelKey: "nav.friends", icon: UsersIcon },
] as const satisfies readonly NavItemShape[];

export type NavItem = (typeof navItems)[number];
export type NavLabelKey = NavItem["labelKey"];
