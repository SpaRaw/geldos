import type { ParseKeys } from "i18next";

/** Data a route may attach through `handle`: the header reads it to show the screen title and back caret. */
export interface ShellRouteHandle {
  /** i18n key of the screen title. It is rendered as the page `h1` in the header. */
  readonly titleKey: ParseKeys;
  /** Path the back caret links to. No caret when absent. */
  readonly back?: string;
  /** Show the shared-account settings gear in the header (needs an `:id` route param). */
  readonly sharedAccountSettings?: boolean;
}

/** Narrows the untyped `handle` of a matched route. */
export function isShellRouteHandle(value: unknown): value is ShellRouteHandle {
  if (typeof value !== "object" || value === null) {
    return false;
  }
  if (!("titleKey" in value) || typeof value.titleKey !== "string") {
    return false;
  }

  return !("back" in value) || typeof value.back === "string";
}
