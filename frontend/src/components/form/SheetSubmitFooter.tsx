import type { JSX, ReactNode } from "react";

import { PendingButton } from "@/components/form/PendingButton";

const primaryOutline =
  "min-h-11 border-primary bg-transparent text-primary hover:bg-primary/10 active:bg-primary/20 dark:bg-transparent dark:hover:bg-primary/10";

interface SheetSubmitFooterProps {
  readonly pending: boolean;
  readonly children: ReactNode;
}

/** Submit button pinned to the bottom of a scrolling bottom sheet (outlined primary, Nocturne). */
export function SheetSubmitFooter({
  pending,
  children,
}: SheetSubmitFooterProps): JSX.Element {
  return (
    <div className="sticky bottom-0 -mx-4 -mb-4 flex flex-col bg-card px-4 pt-2 pb-4">
      <PendingButton
        type="submit"
        variant="outline"
        className={primaryOutline}
        pending={pending}
      >
        {children}
      </PendingButton>
    </div>
  );
}
