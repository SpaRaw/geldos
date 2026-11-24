import type { TFunction } from "i18next";
import { useId, useState, type JSX } from "react";
import { useTranslation } from "react-i18next";

import { Button } from "@/components/ui/button";
import { Input } from "@/components/ui/input";
import { Label } from "@/components/ui/label";
import { CARD_DIGITS_MAX_COUNT } from "@/features/accounts/schemas";
import { useCurrentUser } from "@/features/identity/queries";
import type { Member } from "@/features/shared-accounts/membersApi";
import { HolderSelect } from "@/features/shared-accounts/HolderSelect";
import { groupCardDigitsSchema } from "@/features/shared-accounts/schemas";

interface AddRowProps {
  readonly members: readonly Member[];
  readonly digitsInUse: readonly string[];
  readonly onAdd: (digits: string, holderId: number) => void;
}

/** Validates a draft against the card rules; returns the error message or `null`. */
function draftError(
  draft: string,
  digitsInUse: readonly string[],
  t: TFunction,
): string | null {
  if (!groupCardDigitsSchema.safeParse(draft).success) {
    return t("sharedAccounts.cards.validation.invalid");
  }

  return digitsInUse.includes(draft)
    ? t("sharedAccounts.cards.validation.duplicate")
    : null;
}

interface Draft {
  readonly digits: string;
  readonly holder: number | undefined;
  readonly error: string | null;
  readonly full: boolean;
  readonly setDigits: (value: string) => void;
  readonly setHolder: (id: number) => void;
  readonly add: () => void;
}

function useDraft({ members, digitsInUse, onAdd }: AddRowProps): Draft {
  const { t } = useTranslation();
  const me = useCurrentUser();
  const [typed, setTyped] = useState("");
  const [picked, setPicked] = useState<number | null>(null);
  const [error, setError] = useState<string | null>(null);
  const holder =
    picked ??
    members.find((member) => member.id === me.data?.id)?.id ??
    members[0]?.id;

  return {
    digits: typed,
    holder,
    error,
    full: digitsInUse.length >= CARD_DIGITS_MAX_COUNT,
    setDigits: (value) => {
      setTyped(value);
      setError(null);
    },
    setHolder: setPicked,
    add: () => {
      const problem = draftError(typed, digitsInUse, t);

      if (problem !== null || holder === undefined) {
        setError(problem);

        return;
      }

      onAdd(typed, holder);
      setTyped("");
      setError(null);
    },
  };
}

/** Draft row: 4 digits plus a holder from the members. */
export function AddCardRow(props: AddRowProps): JSX.Element {
  const { t } = useTranslation();
  const inputId = useId();
  const holderId = useId();
  const errorId = useId();
  const draft = useDraft(props);
  const { error, full, add } = draft;

  return (
    <div className="flex flex-col gap-2">
      <div className="flex flex-wrap items-end gap-2">
        <div className="flex flex-col gap-1">
          <Label htmlFor={inputId}>{t("sharedAccounts.cards.digits")}</Label>
          <Input
            id={inputId}
            className="h-11 w-28 tabular-nums"
            inputMode="numeric"
            maxLength={4}
            autoComplete="off"
            value={draft.digits}
            disabled={full}
            aria-invalid={error === null ? undefined : true}
            aria-describedby={error === null ? undefined : errorId}
            onChange={(event) => {
              draft.setDigits(event.target.value);
            }}
            onKeyDown={(event) => {
              if (event.key === "Enter") {
                event.preventDefault();
                add();
              }
            }}
          />
        </div>
        <div className="flex flex-col gap-1">
          <Label htmlFor={holderId}>{t("sharedAccounts.cards.holder")}</Label>
          <HolderSelect
            id={holderId}
            value={draft.holder}
            members={props.members}
            disabled={full}
            onChange={draft.setHolder}
          />
        </div>
        <Button
          type="button"
          variant="outline"
          className="min-h-11"
          disabled={full}
          onClick={add}
        >
          {t("sharedAccounts.cards.add")}
        </Button>
      </div>
      {error === null ? null : (
        <p id={errorId} role="alert" className="text-sm text-destructive">
          {error}
        </p>
      )}
      {full ? (
        <p className="text-xs text-muted-foreground">
          {t("sharedAccounts.cards.validation.tooMany")}
        </p>
      ) : null}
    </div>
  );
}
