import type { JSX } from "react";

import { CategoryCombobox } from "@/components/CategoryCombobox";
import { useFormField } from "@/components/ui/form";

interface CategoryControlProps {
  readonly value: number | null;
  readonly onChange: (id: number | null) => void;
  readonly onBlur: () => void;
  /** Name of `value` when the form starts with an existing entry. */
  readonly initialName?: string;
}

/** Category combobox wired to the surrounding `FormItem` (label, error state and message). */
export function CategoryControl({
  value,
  onChange,
  onBlur,
  initialName,
}: CategoryControlProps): JSX.Element {
  const { error, formItemId, formMessageId } = useFormField();

  return (
    <CategoryCombobox
      id={formItemId}
      value={value}
      onChange={onChange}
      onBlur={onBlur}
      invalid={error !== undefined}
      {...(initialName === undefined ? {} : { initialName })}
      {...(error === undefined ? {} : { "aria-describedby": formMessageId })}
    />
  );
}
