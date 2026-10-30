import type { UseFormSetError } from "react-hook-form";
import { toast } from "sonner";

import type { RecurringFormInput } from "@/features/accounts/recurringSchemas";
import {
  applyValidationErrors,
  readValidationErrors,
} from "@/lib/forms/applyServerErrors";
import { handleSubmitError } from "@/lib/forms/handleSubmitError";

export const recurringFields = ["amount", "interval", "end_on"] as const;

/** Handles a failed save. The API names the amount `amount_cents`; the form field is `amount`. */
export function submitFailed(
  error: unknown,
  setError: UseFormSetError<RecurringFormInput>,
): void {
  const errors = readValidationErrors(error);

  if (errors === null) {
    handleSubmitError(error, setError, recurringFields);

    return;
  }

  const renamed = Object.fromEntries(
    Object.entries(errors).map(([name, messages]) => [
      name === "amount_cents" ? "amount" : name,
      messages,
    ]),
  );
  const unknownMessages = applyValidationErrors(
    renamed,
    setError,
    recurringFields,
  );

  if (unknownMessages.length > 0) {
    toast.error(unknownMessages.join(" "));
  }
}
