import { useId, useRef, type JSX, type KeyboardEvent } from "react";

import { cn } from "@/lib/utils";

export interface Option {
  readonly value: string;
  readonly label: string;
}

interface OptionGroupProps {
  readonly label: string;
  /** `segmented`: bordered group with the label hidden. `chips`: wrapping chips with a visible label. */
  readonly variant: "segmented" | "chips";
  readonly options: readonly Option[];
  readonly value: string;
  readonly onChange: (value: string) => void;
}

const optionClass: Record<
  OptionGroupProps["variant"],
  { group: string; option: string; active: string; idle: string }
> = {
  segmented: {
    group: "flex overflow-hidden rounded-md border border-border",
    option: "min-h-11 flex-1 px-2 text-sm font-medium",
    active: "text-brand-300 ring-1 ring-primary ring-inset",
    idle: "text-muted-foreground",
  },
  chips: {
    group: "flex flex-wrap gap-2",
    option:
      "min-h-11 rounded-md border px-2.5 py-1.5 text-sm hover:bg-primary/10",
    active: "border-primary bg-primary/10 text-brand-300",
    idle: "border-border",
  },
};

const forward = new Set(["ArrowRight", "ArrowDown"]);
const backward = new Set(["ArrowLeft", "ArrowUp"]);

function arrowStep(key: string): number {
  if (forward.has(key)) {
    return 1;
  }

  return backward.has(key) ? -1 : 0;
}

/** Single choice with radio semantics and roving focus (arrow keys move and select). */
export function OptionGroup({
  label,
  variant,
  options,
  value,
  onChange,
}: OptionGroupProps): JSX.Element {
  const labelId = useId();
  const buttonsRef = useRef<(HTMLButtonElement | null)[]>([]);
  const classes = optionClass[variant];
  const selected = options.some((option) => option.value === value);

  function move(event: KeyboardEvent, index: number): void {
    const step = arrowStep(event.key);
    if (step === 0) {
      return;
    }
    event.preventDefault();
    const next = options[(index + step + options.length) % options.length];
    if (next !== undefined) {
      onChange(next.value);
      buttonsRef.current[options.indexOf(next)]?.focus();
    }
  }

  return (
    <div className="flex flex-col gap-2">
      <span
        id={labelId}
        className={variant === "chips" ? "text-sm font-medium" : "sr-only"}
      >
        {label}
      </span>
      <div
        role="radiogroup"
        aria-labelledby={labelId}
        className={classes.group}
      >
        {options.map((option, index) => (
          <button
            key={option.value}
            ref={(element) => {
              buttonsRef.current[index] = element;
            }}
            type="button"
            role="radio"
            aria-checked={option.value === value}
            tabIndex={
              option.value === value || (!selected && index === 0) ? 0 : -1
            }
            onClick={() => {
              onChange(option.value);
            }}
            onKeyDown={(event) => {
              move(event, index);
            }}
            className={cn(
              "outline-none focus-visible:ring-2 focus-visible:ring-ring",
              classes.option,
              option.value === value ? classes.active : classes.idle,
            )}
          >
            {option.label}
          </button>
        ))}
      </div>
    </div>
  );
}
