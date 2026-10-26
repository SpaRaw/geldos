import { zodResolver } from "@hookform/resolvers/zod";
import type { FieldValues, Resolver } from "react-hook-form";
import type { z } from "zod";

/**
 * zod resolver for forms whose schema transforms the typed strings (e.g. into cents).
 * react-hook-form keeps the raw input as the form value, so field components stay typed `Control<Input>`;
 * the submit handler parses the validated input again with `schema.parse`.
 */
export function zodInputResolver<Input extends FieldValues, Output>(
  schema: z.ZodType<Output, Input>,
): Resolver<Input> {
  const resolve = zodResolver(schema);

  return async (values, context, options) => {
    const result = await resolve(values, context, options);

    return Object.keys(result.errors).length === 0
      ? { values, errors: {} }
      : { values: {}, errors: result.errors };
  };
}
