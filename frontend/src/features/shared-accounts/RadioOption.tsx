import type { JSX } from "react";

interface RadioOptionProps {
  readonly name: string;
  readonly label: string;
  readonly hint?: string;
  readonly checked: boolean;
  readonly disabled?: boolean;
  /** `card` for mode choices with a hint, `chip` for compact choices. */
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
  return (
    <label
      className={`relative flex cursor-pointer flex-col justify-center rounded-md border has-checked:border-primary has-checked:bg-primary/10 has-checked:text-primary has-focus-visible:ring-2 has-focus-visible:ring-ring has-disabled:cursor-not-allowed has-disabled:opacity-60 ${
        variant === "chip"
          ? "min-h-11 px-2.5 py-1.5"
          : "min-h-11 flex-1 bg-card px-3 py-2"
      }`}
    >
      <input
        type="radio"
        name={name}
        checked={checked}
        disabled={disabled}
        onChange={onSelect}
        className="sr-only"
      />
      <span className="text-sm font-medium">{label}</span>
      {hint === undefined ? null : (
        <span className="text-xs text-muted-foreground">{hint}</span>
      )}
    </label>
  );
}
