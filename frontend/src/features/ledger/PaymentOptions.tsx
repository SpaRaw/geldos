import type { JSX } from "react";
import { useTranslation } from "react-i18next";

import { OptionGroup } from "@/features/ledger/OptionGroup";
import type { PaymentMethod } from "@/features/ledger/api";

/** The payment of a form: `digits` is meaningful for the method `card` only. */
export interface PaymentChoice {
  readonly method: PaymentMethod;
  readonly digits: string;
}

const CARD_PREFIX = "card:";

function encode(choice: PaymentChoice): string {
  return choice.method === "card"
    ? `${CARD_PREFIX}${choice.digits}`
    : choice.method;
}

function decode(value: string): PaymentChoice {
  if (value.startsWith(CARD_PREFIX)) {
    return { method: "card", digits: value.slice(CARD_PREFIX.length) };
  }

  return { method: value === "transfer" ? "transfer" : "cash", digits: "" };
}

interface PaymentOptionsProps {
  readonly choice: PaymentChoice;
  /** Card endings of the account, plus the current card when it left the account (so it still shows). */
  readonly cards: readonly string[];
  readonly onChange: (choice: PaymentChoice) => void;
  /** Server or schema message for the field. */
  readonly error?: string | undefined;
}

/** TRA-06: cash, bank transfer or one of the card endings of the account, as one single-choice group. */
export function PaymentOptions({
  choice,
  cards,
  onChange,
  error,
}: PaymentOptionsProps): JSX.Element {
  const { t } = useTranslation();
  const shown =
    choice.method === "card" &&
    choice.digits !== "" &&
    !cards.includes(choice.digits)
      ? [...cards, choice.digits]
      : cards;

  return (
    <div className="flex flex-col gap-2">
      <OptionGroup
        label={t("ledger.fields.payment")}
        variant="chips"
        options={[
          { value: "cash", label: t("ledger.payment.cash") },
          { value: "transfer", label: t("ledger.payment.transfer") },
          ...shown.map((digits) => ({
            value: encode({ method: "card", digits }),
            label: t("ledger.payment.card", { digits }),
          })),
        ]}
        value={encode(choice)}
        onChange={(value) => {
          onChange(decode(value));
        }}
      />
      {shown.length === 0 ? (
        <p className="text-xs text-muted-foreground">
          {t("ledger.payment.noCards")}
        </p>
      ) : null}
      {error === undefined ? null : (
        <p role="alert" className="text-sm text-destructive">
          {error}
        </p>
      )}
    </div>
  );
}
