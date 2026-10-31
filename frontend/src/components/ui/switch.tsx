import * as React from "react";
import { cn } from "cn";
import { Switch as SwitchPrimitive } from "radix-ui";

/**
 * Radix marks the state with `data-state="checked|unchecked"` (and `data-disabled`); the variants below select
 * on that. Track and knob follow the Nocturne prototype: brand-800 track with brand-700 border and a
 * `primary` knob when on, a bare `border` track with an ink-500 knob when off.
 */
function Switch({
  className,
  ...props
}: React.ComponentProps<typeof SwitchPrimitive.Root>) {
  return (
    <SwitchPrimitive.Root
      data-slot="switch"
      className={cn(
        "peer relative inline-flex h-5.5 w-9.5 shrink-0 items-center rounded-full border px-0.5 transition-colors outline-none after:absolute after:-inset-x-3 after:-inset-y-2 focus-visible:ring-3 focus-visible:ring-ring aria-invalid:border-destructive aria-invalid:ring-3 aria-invalid:ring-destructive/20 data-[state=checked]:border-brand-700 data-[state=checked]:bg-brand-800 data-[state=unchecked]:border-border data-[state=unchecked]:bg-transparent dark:aria-invalid:border-destructive/50 dark:aria-invalid:ring-destructive/40 data-disabled:cursor-not-allowed data-disabled:opacity-50",
        className,
      )}
      {...props}
    >
      <SwitchPrimitive.Thumb
        data-slot="switch-thumb"
        className="pointer-events-none block size-4 rounded-full ring-0 transition-transform data-[state=checked]:translate-x-4 data-[state=checked]:bg-primary data-[state=unchecked]:translate-x-0 data-[state=unchecked]:bg-ink-500"
      />
    </SwitchPrimitive.Root>
  );
}

export { Switch };
