import { XIcon } from "@phosphor-icons/react";
import { Dialog as DialogPrimitive } from "radix-ui";
import type { JSX, ReactNode } from "react";
import { useTranslation } from "react-i18next";

import { Button } from "@/components/ui/button";
import {
  DialogClose,
  DialogOverlay,
  DialogPortal,
  DialogTitle,
} from "@/components/ui/dialog";

interface BottomSheetProps {
  /** Accessible name of the sheet. Shown as the sheet heading. */
  readonly title: string;
  readonly children: ReactNode;
  /** Runs before Esc closes the sheet; `event.preventDefault()` keeps it open. */
  readonly onEscapeKeyDown?: (event: KeyboardEvent) => void;
}

/**
 * Nocturne bottom sheet content: grab handle, `rounded-t-lg bg-card shadow-lg`, scrolling body.
 * Use inside a `Dialog`. Esc and the close button return focus to the trigger (Radix).
 */
export function BottomSheet({
  title,
  children,
  onEscapeKeyDown,
}: BottomSheetProps): JSX.Element {
  const { t } = useTranslation();

  return (
    <DialogPortal>
      <DialogOverlay />
      <DialogPrimitive.Content
        aria-describedby={undefined}
        {...(onEscapeKeyDown === undefined ? {} : { onEscapeKeyDown })}
        className="fixed inset-x-0 bottom-0 z-50 mx-auto flex max-h-[90svh] w-full max-w-md flex-col rounded-t-lg bg-card pb-safe shadow-lg outline-none data-open:animate-in data-open:slide-in-from-bottom data-closed:animate-out data-closed:slide-out-to-bottom"
      >
        <div
          aria-hidden="true"
          className="mx-auto mt-2 h-1 w-9 shrink-0 rounded-full bg-ink-600"
        />
        <div className="flex shrink-0 items-center justify-between gap-2 pr-2 pl-4">
          <DialogTitle className="font-heading text-lg font-medium">
            {title}
          </DialogTitle>
          <DialogClose asChild>
            <Button variant="ghost" className="min-h-11 min-w-11">
              <XIcon aria-hidden="true" />
              <span className="sr-only">{t("common.close")}</span>
            </Button>
          </DialogClose>
        </div>
        <div className="flex flex-col gap-6 overflow-y-auto p-4 pt-2">
          {children}
        </div>
      </DialogPrimitive.Content>
    </DialogPortal>
  );
}
