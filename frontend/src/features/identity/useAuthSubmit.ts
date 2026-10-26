import { useState } from "react";
import type {
  FieldValues,
  Path,
  UseFormReturn,
  UseFormSetError,
} from "react-hook-form";

import {
  readRateLimit,
  type RateLimitWait,
} from "@/features/identity/rateLimit";
import { handleSubmitError } from "@/lib/forms/handleSubmitError";

interface AuthSubmit<T extends FieldValues> {
  /** Set after a 429, cleared when the next submit starts. */
  readonly wait: RateLimitWait | null;
  /** Wraps a submit action: clears `wait`, maps failures to field errors, a toast or `wait`. */
  readonly submit: (
    action: (values: T) => Promise<void>,
  ) => (values: T) => Promise<void>;
}

/** Shared failure handling of the login and register forms. */
export function useAuthSubmit<T extends FieldValues>(
  form: Pick<UseFormReturn<T>, "setError">,
  fields: readonly Path<T>[],
): AuthSubmit<T> {
  const [wait, setWait] = useState<RateLimitWait | null>(null);
  const setError: UseFormSetError<T> = form.setError;

  const submit =
    (action: (values: T) => Promise<void>) =>
    async (values: T): Promise<void> => {
      setWait(null);

      try {
        await action(values);
      } catch (error) {
        const limit = readRateLimit(error);

        if (limit === null) {
          handleSubmitError(error, setError, fields);
        } else {
          setWait(limit);
        }
      }
    };

  return { wait, submit };
}
