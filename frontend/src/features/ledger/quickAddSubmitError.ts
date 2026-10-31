import type { Path, UseFormSetError } from "react-hook-form";
import { toast } from "sonner";

import type { TransactionInputValues } from "@/features/ledger/schemas";
import {
  applyValidationErrors,
  readValidationErrors,
} from "@/lib/forms/applyServerErrors";
import { handleSubmitError } from "@/lib/forms/handleSubmitError";

/** Handles a failed save. The API names the start of a rule `start_on`; the form's date field is `booked_on`. */
export function quickAddFailed(
  error: unknown,
  setError: UseFormSetError<TransactionInputValues>,
  fields: readonly Path<TransactionInputValues>[],
): void {
  const errors = readValidationErrors(error);

  if (errors === null) {
    handleSubmitError(error, setError, fields);

    return;
  }

  const renamed = Object.fromEntries(
    Object.entries(errors).map(([name, messages]) => [
      name === "start_on" ? "booked_on" : name,
      messages,
    ]),
  );
  const unknownMessages = applyValidationErrors(renamed, setError, fields);

  if (unknownMessages.length > 0) {
    toast.error(unknownMessages.join(" "));
  }
}
