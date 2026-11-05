import { readValidationErrors } from "@/lib/forms/applyServerErrors";

/** The server's own text of a 422 (for example "Open payments exist"), or `null` for every other failure. */
export function validationMessage(error: unknown): string | null {
  const errors = readValidationErrors(error);

  return errors === null ? null : Object.values(errors).flat().join(" ");
}
