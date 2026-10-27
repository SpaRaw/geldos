import type { ComponentProps, JSX } from "react";
import type { Control, FieldPath, FieldValues } from "react-hook-form";

import {
  FormControl,
  FormDescription,
  FormField,
  FormItem,
  FormLabel,
  FormMessage,
} from "@/components/ui/form";
import { Input } from "@/components/ui/input";

interface TextFieldProps<T extends FieldValues> extends Pick<
  ComponentProps<"input">,
  "type" | "inputMode" | "autoComplete" | "spellCheck"
> {
  readonly control: Control<T>;
  readonly name: FieldPath<T>;
  readonly label: string;
  readonly description?: string;
  readonly descriptionClassName?: string;
}

/** Labelled, touch-sized text input bound to a react-hook-form field, with its error message. */
export function TextField<T extends FieldValues>({
  control,
  name,
  label,
  description,
  descriptionClassName,
  ...inputProps
}: TextFieldProps<T>): JSX.Element {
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
              {...inputProps}
              autoCapitalize="none"
              className="h-11"
            />
          </FormControl>
          {description === undefined ? null : (
            <FormDescription className={descriptionClassName}>
              {description}
            </FormDescription>
          )}
          <FormMessage />
        </FormItem>
      )}
    />
  );
}
