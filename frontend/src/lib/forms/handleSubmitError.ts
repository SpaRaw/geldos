import { isAxiosError } from "axios";
import type { FieldValues, Path, UseFormSetError } from "react-hook-form";
import { toast } from "sonner";
import { z } from "zod";

import { i18n } from "@/i18n";
import {
  applyValidationErrors,
  readValidationErrors,
} from "@/lib/forms/applyServerErrors";

const SERVER_ERROR_STATUS = 500;

const messageBodySchema = z.object({ message: z.string().min(1) });

/** Server-authored text for a client error (4xx). Server errors (5xx) never leak their text to the user. */
function readClientErrorMessage(error: unknown): string | null {
  if (
    !isAxiosError(error) ||
    error.response === undefined ||
    error.response.status >= SERVER_ERROR_STATUS
  ) {
    return null;
  }

  const body = messageBodySchema.safeParse(error.response.data);

  return body.success ? body.data.message : null;
}

/** Form fields plus the API names that differ from them (`{ start_on: "booked_on" }`). */
interface RenamedFields<T extends FieldValues> {
  readonly fields: readonly Path<T>[];
  readonly rename: Readonly<Record<string, string>>;
}

/**
 * Shared catch handler for form submissions.
 * - 422 with field errors: messages land on the known fields; messages of unknown fields go to a toast.
 * - With `{ fields, rename }`, API field names are renamed to form field names first.
 * - Everything else (500, network, 4xx): a toast with the server message (4xx only) or `errors.generic`.
 */
export function handleSubmitError<T extends FieldValues>(
  error: unknown,
  setError: UseFormSetError<T>,
  target: readonly Path<T>[] | RenamedFields<T>,
): void {
  const { fields, rename } =
    "rename" in target ? target : { fields: target, rename: {} };

  const validationErrors = readValidationErrors(error);

  if (validationErrors === null) {
    toast.error(readClientErrorMessage(error) ?? i18n.t("errors.generic"));

    return;
  }

  const unknownMessages = applyValidationErrors(
    Object.fromEntries(
      Object.entries(validationErrors).map(([name, messages]) => [
        rename[name] ?? name,
        messages,
      ]),
    ),
    setError,
    fields,
  );

  if (unknownMessages.length > 0) {
    toast.error(unknownMessages.join(" "));
  }
}
