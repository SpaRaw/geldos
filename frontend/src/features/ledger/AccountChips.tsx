import type { JSX } from "react";
import type { Control } from "react-hook-form";
import { useTranslation } from "react-i18next";

import { FormField, FormItem, FormMessage } from "@/components/ui/form";
import { Skeleton } from "@/components/ui/skeleton";
import { useAccounts } from "@/features/accounts/queries";
import { OptionGroup } from "@/features/ledger/OptionGroup";
import type { TransactionInputValues } from "@/features/ledger/schemas";

interface AccountChipsProps {
  readonly control: Control<TransactionInputValues>;
  readonly name: "account_id" | "to_account_id";
  readonly label: string;
  /** Account id (as string) that cannot be chosen, e.g. the source of a transfer. */
  readonly exclude?: string;
}

/** Active accounts as single-choice chips, with skeleton, error and empty states. */
export function AccountChips({
  control,
  name,
  label,
  exclude,
}: AccountChipsProps): JSX.Element {
  const { t } = useTranslation();
  const accounts = useAccounts(false);

  if (accounts.isError) {
    return (
      <p role="alert" className="text-sm text-destructive">
        {t("ledger.accounts.loadError")}
      </p>
    );
  }
  if (accounts.data === undefined) {
    return (
      <Skeleton
        role="status"
        aria-label={t("accounts.loading")}
        className="h-11 w-full"
      />
    );
  }

  const options = accounts.data
    .filter((account) => String(account.id) !== exclude)
    .map((account) => ({ value: String(account.id), label: account.name }));

  if (options.length === 0) {
    return (
      <p className="text-sm text-muted-foreground">
        {t(
          accounts.data.length === 0
            ? "ledger.accounts.empty"
            : "ledger.accounts.noTarget",
        )}
      </p>
    );
  }

  return (
    <FormField
      control={control}
      name={name}
      render={({ field }) => (
        <FormItem>
          <OptionGroup
            label={label}
            variant="chips"
            options={options}
            value={field.value}
            onChange={field.onChange}
          />
          <FormMessage />
        </FormItem>
      )}
    />
  );
}
