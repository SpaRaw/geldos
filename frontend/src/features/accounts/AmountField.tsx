import type { JSX } from "react";
import { useTranslation } from "react-i18next";
import type { Control, FieldPath, FieldValues } from "react-hook-form";

import {
  FormControl,
  FormDescription,
  FormField,
  FormItem,
  FormLabel,
  useFormField,
} from "@/components/ui/form";
import { Input } from "@/components/ui/input";
import { cn } from "@/lib/utils";
import { amountErrorKeys } from "@/lib/money";

interface AmountFieldProps<T extends FieldValues> {
  readonly control: Control<T>;
  readonly name: FieldPath<T>;
  readonly label: string;
  readonly description?: string;
  readonly placeholder?: string;
  readonly inputClassName?: string;
}

/** Amount validation messages are i18n keys; server messages are plain text and pass through. */
function AmountMessage(): JSX.Element | null {
  const { t } = useTranslation();
  const { error, formMessageId } = useFormField();
  const message = error?.message;

  if (message === undefined || message === "") {
    return null;
  }

  const key = Object.values(amountErrorKeys).find((known) => known === message);

  return (
    <p id={formMessageId} role="alert" className="text-sm text-destructive">
      {key === undefined ? message : t(key)}
    </p>
  );
}

/** Labelled decimal input for a EUR amount typed in the UI language (parsed by `amountCentsSchema`). */
export function AmountField<T extends FieldValues>({
  control,
  name,
  label,
  description,
  placeholder,
  inputClassName,
}: AmountFieldProps<T>): JSX.Element {
  return (
    <FormField
      control={control}
      name={name}
      render={({ field }) => (
        <FormItem>
          <FormLabel>{label}</FormLabel>
          <FormControl>
            <Input
              {...field}
              inputMode="decimal"
              autoComplete="off"
              {...(placeholder === undefined ? {} : { placeholder })}
              className={cn("h-11", inputClassName)}
            />
          </FormControl>
          {description === undefined ? null : (
            <FormDescription>{description}</FormDescription>
          )}
          <AmountMessage />
        </FormItem>
      )}
    />
  );
}
