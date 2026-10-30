import type { JSX } from "react";

interface RadioOptionProps {
  readonly name: string;
  readonly label: string;
  readonly hint?: string;
  readonly checked: boolean;
  readonly disabled?: boolean;
  /** `card` for mode choices with a hint and a radio dot, `chip` for compact choices. */
  readonly variant?: "card" | "chip";
  readonly onSelect: () => void;
}

/** Touch-sized radio card or chip: a native radio under a bordered label, so keyboard and screen readers work as usual. */
export function RadioOption({
  name,
  label,
  hint,
  checked,
  disabled = false,
  variant = "card",
  onSelect,
}: RadioOptionProps): JSX.Element {
  const isCard = variant === "card";

  return (
    <label
      className={`relative flex min-h-11 cursor-pointer rounded-md border not-has-checked:hover:bg-brand-900 not-has-checked:active:bg-brand-800 has-checked:border-primary has-checked:bg-primary/10 has-checked:text-brand-300 has-focus-visible:ring-2 has-focus-visible:ring-ring has-disabled:cursor-not-allowed has-disabled:opacity-60 ${
        isCard
          ? "items-center gap-3 bg-card px-3 py-2"
          : "flex-col justify-center px-2.5 py-1.5"
      }`}
    >
      <input
        type="radio"
        name={name}
        checked={checked}
        disabled={disabled}
        onChange={onSelect}
        className="peer sr-only"
      />
      {isCard ? (
        <span
          aria-hidden="true"
          className="size-4 shrink-0 rounded-full border border-muted-foreground peer-checked:border-primary peer-checked:bg-primary peer-checked:inset-ring-2 peer-checked:inset-ring-card"
        />
      ) : null}
      <span className="flex min-w-0 flex-col">
        <span className="text-sm font-medium">{label}</span>
        {hint === undefined ? null : (
          <span className="text-xs text-muted-foreground">{hint}</span>
        )}
      </span>
    </label>
  );
}
