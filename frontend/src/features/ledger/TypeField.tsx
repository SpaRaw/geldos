import type { JSX } from "react";
import { Controller } from "react-hook-form";
import type { Control, FieldPath, FieldValues } from "react-hook-form";
import { useTranslation } from "react-i18next";

import { OptionGroup } from "@/features/ledger/OptionGroup";
import type { FormType } from "@/features/ledger/schemas";

interface TypeFieldProps<T extends FieldValues> {
  readonly control: Control<T>;
  readonly name: FieldPath<T>;
  readonly types: readonly FormType[];
  /** Runs after the form value changed. */
  readonly onSelect?: (type: FormType) => void;
}

/** Segmented transaction type switch bound to a react-hook-form field. */
export function TypeField<T extends FieldValues>({
  control,
  name,
  types,
  onSelect,
}: TypeFieldProps<T>): JSX.Element {
  const { t } = useTranslation();

  return (
    <Controller
      control={control}
      name={name}
      render={({ field }) => (
        <OptionGroup
          label={t("ledger.fields.type")}
          variant="segmented"
          options={types.map((type) => ({
            value: type,
            label: t(`ledger.types.${type}`),
          }))}
          value={String(field.value)}
          onChange={(value) => {
            const type = types.find((option) => option === value) ?? "expense";
            field.onChange(type);
            onSelect?.(type);
          }}
        />
      )}
    />
  );
}
