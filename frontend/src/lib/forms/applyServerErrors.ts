import { isAxiosError } from "axios";
import type { FieldValues, Path, UseFormSetError } from "react-hook-form";
import { z } from "zod";

const UNPROCESSABLE_ENTITY = 422;

/** Laravel validation failure body: `{ message, errors: { "<field>": ["<message>", ...] } }`. */
const validationBodySchema = z.object({
  errors: z
    .record(z.string(), z.array(z.string()).min(1))
    .refine((errors) => Object.keys(errors).length > 0),
});

/** Server messages per field name (dot notation for nested fields, same as react-hook-form). */
export type ValidationErrors = Readonly<Record<string, readonly string[]>>;

/** Returns the field errors of a 422 validation response, or `null` for any other failure (including a 422 without any field error). */
export function readValidationErrors(error: unknown): ValidationErrors | null {
  if (!isAxiosError(error) || error.response?.status !== UNPROCESSABLE_ENTITY) {
    return null;
  }

  const body = validationBodySchema.safeParse(error.response.data);

  return body.success ? body.data.errors : null;
}

/**
 * Sets the server messages on the form fields it knows and focuses the first one.
 * Returns the messages of fields the form does not know, so the caller can surface them elsewhere.
 */
export function applyValidationErrors<T extends FieldValues>(
  errors: ValidationErrors,
  setError: UseFormSetError<T>,
  fields: readonly Path<T>[],
): string[] {
  const unknownMessages: string[] = [];
  let focused = false;

  for (const [name, messages] of Object.entries(errors)) {
    const field = fields.find((candidate) => candidate === name);

    if (field === undefined) {
      unknownMessages.push(...messages);
      continue;
    }

    setError(
      field,
      { type: "server", message: messages.join(" ") },
      { shouldFocus: !focused },
    );
    focused = true;
  }

  return unknownMessages;
}

/**
 * Maps a 422 `{errors: {field: [message]}}` response onto react-hook-form fields via `setError`.
 * Returns the messages of unknown fields. Any other failure sets nothing and returns `[]`.
 */
export function applyServerErrors<T extends FieldValues>(
  error: unknown,
  setError: UseFormSetError<T>,
  fields: readonly Path<T>[],
): string[] {
  const errors = readValidationErrors(error);

  return errors === null ? [] : applyValidationErrors(errors, setError, fields);
}
