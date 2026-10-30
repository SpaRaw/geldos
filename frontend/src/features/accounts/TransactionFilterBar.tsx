import type { JSX } from "react";
import { useTranslation } from "react-i18next";

import { Input } from "@/components/ui/input";
import { Label } from "@/components/ui/label";
import { useCategoryOptions } from "@/features/accounts/transactionsQueries";
import type { TransactionFilters } from "@/features/accounts/transactionsApi";

interface TransactionFilterBarProps {
  readonly filters: TransactionFilters;
  readonly onChange: (filters: TransactionFilters) => void;
}

/** Period (native date inputs) and category. An incomplete date is ignored until it is valid. */
export function TransactionFilterBar({
  filters,
  onChange,
}: TransactionFilterBarProps): JSX.Element {
  const { t } = useTranslation();
  const categories = useCategoryOptions();

  return (
    <form
      aria-label={t("accounts.detail.filters")}
      className="grid grid-cols-2 gap-3 sm:grid-cols-3"
      onSubmit={(event) => {
        event.preventDefault();
      }}
    >
      <div className="flex flex-col gap-1">
        <Label htmlFor="tx-from">{t("accounts.detail.from")}</Label>
        <Input
          id="tx-from"
          type="date"
          className="h-11"
          value={filters.from}
          max={filters.to}
          onChange={(event) => {
            if (event.target.value !== "") {
              onChange({ ...filters, from: event.target.value });
            }
          }}
        />
      </div>
      <div className="flex flex-col gap-1">
        <Label htmlFor="tx-to">{t("accounts.detail.to")}</Label>
        <Input
          id="tx-to"
          type="date"
          className="h-11"
          value={filters.to}
          min={filters.from}
          onChange={(event) => {
            if (event.target.value !== "") {
              onChange({ ...filters, to: event.target.value });
            }
          }}
        />
      </div>
      <div className="col-span-2 flex flex-col gap-1 sm:col-span-1">
        <Label htmlFor="tx-category">{t("accounts.detail.category")}</Label>
        <select
          id="tx-category"
          className="h-11 w-full rounded-lg border border-input bg-transparent px-2.5 text-base outline-none focus-visible:border-ring focus-visible:ring-3 focus-visible:ring-ring md:text-sm dark:bg-input/30"
          value={filters.categoryId === null ? "" : String(filters.categoryId)}
          onChange={(event) => {
            const id = Number.parseInt(event.target.value, 10);
            onChange({
              ...filters,
              categoryId: Number.isNaN(id) ? null : id,
            });
          }}
        >
          <option value="">{t("accounts.detail.allCategories")}</option>
          {(categories.data ?? []).map((category) => (
            <option key={category.id} value={String(category.id)}>
              {category.name}
            </option>
          ))}
        </select>
      </div>
    </form>
  );
}
