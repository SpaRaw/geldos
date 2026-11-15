import type { JSX } from "react";
import { useTranslation } from "react-i18next";

import { RadioOption } from "@/features/shared-accounts/RadioOption";

const choices = [true, false] as const;

interface BankAccountChoiceProps {
  /** `undefined` while nothing is chosen: GEM-23 has no default. */
  readonly value: boolean | undefined;
  readonly onChange: (value: boolean) => void;
}

/** "Gemeinsames Bankkonto" Ja/Nein radio cards (GEM-23), shared by the create dialog and the settings sheet. */
export function BankAccountChoice({
  value,
  onChange,
}: BankAccountChoiceProps): JSX.Element {
  const { t } = useTranslation();

  return (
    <>
      <p id="bank-account-label" className="text-sm font-medium">
        {t("sharedAccounts.bankAccount.label")}
      </p>
      <div
        role="radiogroup"
        aria-labelledby="bank-account-label"
        className="flex flex-col gap-2"
      >
        {choices.map((choice) => {
          const key = choice ? "yes" : "no";

          return (
            <RadioOption
              key={key}
              name="has_bank_account"
              label={t(`sharedAccounts.bankAccount.${key}`)}
              hint={t(`sharedAccounts.bankAccount.${key}Hint`)}
              checked={value === choice}
              onSelect={() => {
                onChange(choice);
              }}
            />
          );
        })}
      </div>
    </>
  );
}
