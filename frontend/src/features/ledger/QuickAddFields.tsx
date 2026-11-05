import type { JSX } from "react";
import { Controller, type UseFormReturn } from "react-hook-form";
import { useTranslation } from "react-i18next";

import { CategoryControl } from "@/components/form/CategoryControl";
import { PendingButton } from "@/components/form/PendingButton";
import {
  FormField,
  FormItem,
  FormLabel,
  FormMessage,
} from "@/components/ui/form";
import { OptionGroup } from "@/features/ledger/OptionGroup";
import type { TransactionInputValues } from "@/features/ledger/schemas";

const types = ["expense", "income", "transfer"] as const;

const primaryOutline =
  "min-h-11 border-primary bg-transparent text-primary hover:bg-primary/10 active:bg-primary/20 dark:bg-transparent dark:hover:bg-primary/10";

export function CategoryField({
  form,
}: {
  readonly form: UseFormReturn<TransactionInputValues>;
}): JSX.Element {
  const { t } = useTranslation();

  return (
    <FormField
      control={form.control}
      name="category_id"
      render={({ field }) => (
        <FormItem>
          <FormLabel>{t("ledger.fields.category")}</FormLabel>
          <CategoryControl
            value={field.value}
            onChange={field.onChange}
            onBlur={field.onBlur}
          />
          <FormMessage />
        </FormItem>
      )}
    />
  );
}

/** Save button pinned to the bottom of the scrolling sheet. */
export function SubmitFooter({
  pending,
}: {
  readonly pending: boolean;
}): JSX.Element {
  const { t } = useTranslation();

  return (
    <div className="sticky bottom-0 -mx-4 -mb-4 flex flex-col bg-card px-4 pt-2 pb-4">
      <PendingButton
        type="submit"
        variant="outline"
        className={primaryOutline}
        pending={pending}
      >
        {t("ledger.quickAdd.submit")}
      </PendingButton>
    </div>
  );
}

export function TypeField({
  form,
}: {
  readonly form: UseFormReturn<TransactionInputValues>;
}): JSX.Element {
  const { t } = useTranslation();

  return (
    <Controller
      control={form.control}
      name="type"
      render={({ field }) => (
        <OptionGroup
          label={t("ledger.fields.type")}
          variant="segmented"
          options={types.map((type) => ({
            value: type,
            label: t(`ledger.types.${type}`),
          }))}
          value={field.value}
          onChange={(value) => {
            field.onChange(types.find((type) => type === value) ?? "expense");
          }}
        />
      )}
    />
  );
}
