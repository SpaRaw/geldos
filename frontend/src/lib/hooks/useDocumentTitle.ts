import { useEffect } from "react";

/** Sets `document.title` to `<page> · <app>` (WCAG 2.4.2). Pass already translated strings. */
export function useDocumentTitle(page: string, appName: string): void {
  useEffect(() => {
    document.title = `${page} · ${appName}`;
  }, [page, appName]);
}
