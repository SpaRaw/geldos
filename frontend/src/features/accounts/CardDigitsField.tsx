import { XIcon } from "@phosphor-icons/react";
import { useId, useState, type JSX } from "react";
import { useTranslation } from "react-i18next";

import { Button } from "@/components/ui/button";
import { Input } from "@/components/ui/input";
import { Label } from "@/components/ui/label";
import {
  CARD_DIGITS_MAX_COUNT,
  cardDigitSchema,
} from "@/features/accounts/schemas";

interface CardDigitsFieldProps {
  readonly value: readonly string[];
  readonly onChange: (value: string[]) => void;
  /** Message from the form or the server, shown under the input. */
  readonly error?: string | undefined;
}

function DigitList({
  value,
  onChange,
}: Pick<CardDigitsFieldProps, "value" | "onChange">): JSX.Element {
  const { t } = useTranslation();

  if (value.length === 0) {
    return (
      <p className="text-sm text-muted-foreground">
        {t("accounts.cardDigits.empty")}
      </p>
    );
  }

  return (
    <ul
      aria-label={t("accounts.cardDigits.list")}
      className="flex flex-wrap gap-2"
    >
      {value.map((digits) => (
        <li
          key={digits}
          className="flex items-center gap-1 rounded-md border pl-3 tabular-nums"
        >
          {digits}
          <Button
            type="button"
            variant="ghost"
            size="icon"
            className="size-11"
            aria-label={t("accounts.cardDigits.remove", { digits })}
            onClick={() => {
              onChange(value.filter((entry) => entry !== digits));
            }}
          >
            <XIcon aria-hidden />
          </Button>
        </li>
      ))}
    </ul>
  );
}

/** Editable list of 4-digit card endings: type digits, add them, remove entries. */
export function CardDigitsField({
  value,
  onChange,
  error,
}: CardDigitsFieldProps): JSX.Element {
  const { t } = useTranslation();
  const inputId = useId();
  const errorId = useId();
  const [draft, setDraft] = useState("");
  const [draftError, setDraftError] = useState<string | null>(null);
  const full = value.length >= CARD_DIGITS_MAX_COUNT;
  const shownError = draftError ?? error;

  const add = (): void => {
    if (!cardDigitSchema.safeParse(draft).success) {
      setDraftError(t("accounts.cardDigits.validation.invalid"));

      return;
    }

    if (value.includes(draft)) {
      setDraftError(t("accounts.cardDigits.validation.duplicate"));

      return;
    }

    onChange([...value, draft].sort());
    setDraft("");
    setDraftError(null);
  };

  return (
    <div className="flex flex-col gap-3">
      <div className="flex flex-col gap-2">
        <Label htmlFor={inputId}>{t("accounts.cardDigits.inputLabel")}</Label>
        <div className="flex gap-2">
          <Input
            id={inputId}
            className="h-11"
            inputMode="numeric"
            maxLength={4}
            autoComplete="off"
            value={draft}
            disabled={full}
            aria-invalid={shownError === undefined ? undefined : true}
            aria-describedby={shownError === undefined ? undefined : errorId}
            onChange={(event) => {
              setDraft(event.target.value);
              setDraftError(null);
            }}
            onKeyDown={(event) => {
              if (event.key === "Enter") {
                event.preventDefault();
                add();
              }
            }}
          />
          <Button
            type="button"
            variant="outline"
            className="min-h-11"
            disabled={full}
            onClick={add}
          >
            {t("accounts.cardDigits.add")}
          </Button>
        </div>
        {shownError === undefined ? null : (
          <p id={errorId} role="alert" className="text-sm text-destructive">
            {shownError}
          </p>
        )}
      </div>
      <DigitList value={value} onChange={onChange} />
    </div>
  );
}
