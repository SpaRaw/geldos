import type { ValidationErrors } from "@/lib/forms/applyServerErrors";

export function rowMessages(errors: ValidationErrors, index: number): string[] {
  const prefix = `cards.${String(index)}.`;

  return Object.entries(errors)
    .filter(([name]) => name.startsWith(prefix))
    .flatMap(([, messages]) => messages);
}

/** Messages for fields that are no card row (`cards`, `has_bank_account`). */
export function generalMessages(errors: ValidationErrors): string[] {
  return Object.entries(errors)
    .filter(([name]) => !name.startsWith("cards."))
    .flatMap(([, messages]) => messages);
}
