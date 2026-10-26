import type { JSX } from "react";
import type { Control } from "react-hook-form";

import {
  FormControl,
  FormField,
  FormItem,
  FormLabel,
} from "@/components/ui/form";
import type { LoginValues } from "@/features/identity/schemas";

interface RememberFieldProps {
  readonly control: Control<LoginValues>;
  readonly label: string;
}

/** "Stay logged in" checkbox with a touch-sized label. */
export function RememberField({
  control,
  label,
}: RememberFieldProps): JSX.Element {
  return (
    <FormField
      control={control}
      name="remember"
      render={({ field }) => (
        <FormItem className="flex min-h-11 items-center gap-3">
          <FormControl>
            <input
              type="checkbox"
              className="size-5 accent-primary focus-visible:ring-3 focus-visible:ring-ring focus-visible:outline-2 focus-visible:outline-transparent"
              checked={field.value}
              name={field.name}
              ref={field.ref}
              onBlur={field.onBlur}
              onChange={(event) => {
                field.onChange(event.target.checked);
              }}
            />
          </FormControl>
          <FormLabel className="min-h-11 flex-1">{label}</FormLabel>
        </FormItem>
      )}
    />
  );
}
