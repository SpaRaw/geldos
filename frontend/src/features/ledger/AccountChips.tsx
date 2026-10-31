import type { JSX } from "react";
import type { Control, FieldPath, FieldValues } from "react-hook-form";
import { useTranslation } from "react-i18next";

import { FormField, FormItem, FormMessage } from "@/components/ui/form";
import { Skeleton } from "@/components/ui/skeleton";
import { useAccounts } from "@/features/accounts/queries";
import { OptionGroup } from "@/features/ledger/OptionGroup";

interface AccountChipsProps<T extends FieldValues> {
  readonly control: Control<T>;
  /** A form field that holds an account id as string (empty when nothing is chosen). */
  readonly name: FieldPath<T>;
  readonly label: string;
  /** Account id (as string) that cannot be chosen, e.g. the source of a transfer. */
  readonly exclude?: string;
}

/** Active accounts as single-choice chips, with skeleton, error and empty states. */
export function AccountChips<T extends FieldValues>({
  control,
  name,
  label,
  exclude,
}: AccountChipsProps<T>): JSX.Element {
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
            value={typeof field.value === "string" ? field.value : ""}
            onChange={field.onChange}
          />
          <FormMessage />
        </FormItem>
      )}
    />
  );
}
