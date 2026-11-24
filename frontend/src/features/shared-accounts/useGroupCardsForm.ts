import { zodResolver } from "@hookform/resolvers/zod";
import { useState, type SubmitEvent } from "react";
import { useFieldArray, useForm, type FieldArrayWithId } from "react-hook-form";
import { useTranslation } from "react-i18next";
import { toast } from "sonner";

import type { SharedAccount } from "@/features/shared-accounts/groupApi";
import { generalMessages } from "@/features/shared-accounts/cardErrors";
import { useReplaceGroupCards } from "@/features/shared-accounts/queries";
import {
  groupCardsSchema,
  type GroupCardsValues,
} from "@/features/shared-accounts/schemas";
import { i18n } from "@/i18n";
import {
  readValidationErrors,
  type ValidationErrors,
} from "@/lib/forms/applyServerErrors";

interface GroupCardsForm {
  readonly fields: FieldArrayWithId<GroupCardsValues, "cards">[];
  readonly serverErrors: ValidationErrors;
  readonly listErrors: readonly string[];
  readonly pending: boolean;
  readonly submit: (event: SubmitEvent<HTMLFormElement>) => void;
  readonly add: (digits: string, holderId: number) => void;
  readonly setHolder: (index: number, holderId: number) => void;
  readonly removeAt: (index: number) => void;
}

/** Form state of the group cards: the whole set is edited locally and saved with one `PUT`. */
export function useGroupCardsForm(
  account: SharedAccount,
  onDone: () => void,
): GroupCardsForm {
  const { t } = useTranslation();
  const replace = useReplaceGroupCards(account.id);
  const [serverErrors, setServerErrors] = useState<ValidationErrors>({});
  const form = useForm<GroupCardsValues>({
    resolver: zodResolver(groupCardsSchema),
    defaultValues: {
      cards: account.cards.map((card) => ({
        digits: card.digits,
        holder_id: card.holder.id,
      })),
    },
  });
  const {
    fields,
    remove,
    update,
    replace: replaceRows,
  } = useFieldArray({ control: form.control, name: "cards" });
  const clientError =
    form.formState.errors.cards?.message ??
    form.formState.errors.cards?.root?.message;
  const listErrors = [
    ...(clientError === undefined ? [] : [clientError]),
    ...generalMessages(serverErrors),
  ];

  const onSubmit = async (values: GroupCardsValues): Promise<void> => {
    try {
      await replace.mutateAsync(values.cards);
      toast.success(t("sharedAccounts.cards.saved"));
      onDone();
    } catch (error) {
      // The sheet stays open with the input intact.
      const errors = readValidationErrors(error);

      if (errors === null) {
        toast.error(i18n.t("errors.generic"));
      } else {
        setServerErrors(errors);
      }
    }
  };

  const edited = (): void => {
    setServerErrors({});
    form.clearErrors("cards");
  };

  const add = (digits: string, holderId: number): void => {
    // Sorted by digits like the server's answer, so error indexes line up.
    replaceRows(
      [...form.getValues("cards"), { digits, holder_id: holderId }].sort(
        (a, b) => a.digits.localeCompare(b.digits),
      ),
    );
    edited();
  };

  return {
    fields,
    serverErrors,
    listErrors,
    pending: replace.isPending,
    submit: (event) => void form.handleSubmit(onSubmit)(event),
    add,
    setHolder: (index, holderId) => {
      const current = form.getValues("cards")[index];

      if (current !== undefined) {
        update(index, { digits: current.digits, holder_id: holderId });
        edited();
      }
    },
    removeAt: (index) => {
      remove(index);
      edited();
    },
  };
}
