import type { JSX } from "react";
import type { Control, FieldPath, FieldValues } from "react-hook-form";
import { useTranslation } from "react-i18next";

import { CategoryControl } from "@/components/form/CategoryControl";
import {
  FormField,
  FormItem,
  FormLabel,
  FormMessage,
} from "@/components/ui/form";

interface CategoryFieldProps<T extends FieldValues> {
  readonly control: Control<T>;
  readonly name: FieldPath<T>;
  /** Name of the current category when the form starts with an existing entry. */
  readonly initialName?: string | undefined;
}

/** Labelled category combobox bound to a react-hook-form field, with its error message. */
export function CategoryField<T extends FieldValues>({
  control,
  name,
  initialName,
}: CategoryFieldProps<T>): JSX.Element {
  const { t } = useTranslation();

  return (
    <FormField
      control={control}
      name={name}
      render={({ field }) => (
        <FormItem>
          <FormLabel>{t("ledger.fields.category")}</FormLabel>
          <CategoryControl
            value={typeof field.value === "number" ? field.value : null}
            onChange={field.onChange}
            onBlur={field.onBlur}
            {...(initialName === undefined ? {} : { initialName })}
          />
          <FormMessage />
        </FormItem>
      )}
    />
  );
}
