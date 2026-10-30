import type { JSX } from "react";

interface RadioOptionProps {
  readonly name: string;
  readonly label: string;
  readonly hint?: string;
  readonly checked: boolean;
  readonly disabled?: boolean;
  readonly onSelect: () => void;
}

/** Touch-sized radio card or chip: a native radio under a bordered label, so keyboard and screen readers work as usual. */
export function RadioOption({
  name,
  label,
  hint,
  checked,
  disabled = false,
  onSelect,
}: RadioOptionProps): JSX.Element {
  return (
    <label className="relative flex min-h-11 flex-1 cursor-pointer flex-col justify-center rounded-lg border bg-card px-3 py-2 has-checked:border-brand-500 has-checked:bg-brand-900 has-focus-visible:ring-2 has-focus-visible:ring-ring has-disabled:cursor-not-allowed has-disabled:opacity-60">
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
