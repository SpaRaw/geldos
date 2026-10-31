import { useQuery } from "@tanstack/react-query";
import { useState, type JSX } from "react";
import { useTranslation } from "react-i18next";

import { searchCategories, type Category } from "@/components/categoryApi";
import { Input } from "@/components/ui/input";
import { Label } from "@/components/ui/label";
import type { TransactionFilters } from "@/features/accounts/transactionsApi";
import { useDebouncedValue } from "@/lib/hooks/useDebouncedValue";
import { cn } from "@/lib/utils";

const SEARCH_DEBOUNCE_MS = 200;

interface TransactionFilterBarProps {
  readonly filters: TransactionFilters;
  readonly onChange: (filters: TransactionFilters) => void;
}

const chipClass =
  "inline-flex min-h-11 shrink-0 items-center rounded-md border px-2.5 py-1.5 text-sm hover:bg-primary/10";
const chipActiveClass = "border-primary bg-primary/10 text-brand-300";

function DateField({
  id,
  label,
  value,
  min,
  max,
  onPick,
}: {
  readonly id: string;
  readonly label: string;
  readonly value: string;
  readonly min?: string;
  readonly max?: string;
  readonly onPick: (day: string) => void;
}): JSX.Element {
  return (
    <div className="flex flex-col gap-1">
      <Label htmlFor={id}>{label}</Label>
      <Input
        id={id}
        type="date"
        className="h-11"
        value={value}
        min={min}
        max={max}
        onChange={(event) => {
          // An incomplete date is ignored until it is valid.
          if (event.target.value !== "") {
            onPick(event.target.value);
          }
        }}
      />
    </div>
  );
}

function Chip({
  active,
  label,
  onSelect,
}: {
  readonly active: boolean;
  readonly label: string;
  readonly onSelect: () => void;
}): JSX.Element {
  return (
    <button
      type="button"
      aria-pressed={active}
      className={cn(chipClass, active && chipActiveClass)}
      onClick={onSelect}
    >
      {label}
    </button>
  );
}

function searchStatus(
  pending: boolean,
  noMatch: boolean,
  t: (
    key:
      "accounts.detail.categoriesLoading" | "accounts.detail.categoriesEmpty",
  ) => string,
): string {
  if (pending) {
    return t("accounts.detail.categoriesLoading");
  }

  return noMatch ? t("accounts.detail.categoriesEmpty") : "";
}

/**
 * Chip row fed by the debounced category search (the API lists at most 10 per request),
 * so any category is reachable by typing part of its name.
 */
function CategoryChips({
  filters,
  onChange,
}: TransactionFilterBarProps): JSX.Element {
  const { t } = useTranslation();
  const [typed, setTyped] = useState("");
  const [picked, setPicked] = useState<Category | null>(null);
  const term = useDebouncedValue(typed, SEARCH_DEBOUNCE_MS).trim();
  const search = useQuery({
    queryKey: ["categories", "search", term],
    queryFn: async ({ signal }) => searchCategories(term, signal),
  });
  const found = search.data ?? [];
  // The chosen category stays on screen while a later search no longer lists it.
  const results =
    picked !== null &&
    picked.id === filters.categoryId &&
    !found.some((category) => category.id === picked.id)
      ? [picked, ...found]
      : found;

  return (
    <>
      <div className="flex flex-col gap-1">
        <Label htmlFor="tx-category-search">
          {t("accounts.detail.categorySearch")}
        </Label>
        <Input
          id="tx-category-search"
          type="search"
          className="h-11"
          value={typed}
          onChange={(event) => {
            setTyped(event.target.value);
          }}
        />
      </div>
      <div
        role="group"
        aria-label={t("accounts.detail.category")}
        className="-mx-4 -my-1 flex gap-2 overflow-x-auto px-4 py-1"
      >
        <Chip
          active={filters.categoryId === null}
          label={t("accounts.detail.all")}
          onSelect={() => {
            onChange({ ...filters, categoryId: null });
          }}
        />
        {results.map((category) => (
          <Chip
            key={category.id}
            active={filters.categoryId === category.id}
            label={category.name}
            onSelect={() => {
              setPicked(category);
              onChange({ ...filters, categoryId: category.id });
            }}
          />
        ))}
      </div>
      <p
        role="status"
        aria-live="polite"
        className="min-h-4 text-xs text-muted-foreground"
      >
        {searchStatus(
          search.isPending,
          search.isSuccess && found.length === 0,
          t,
        )}
      </p>
      {search.isError ? (
        <p role="alert" className="text-sm">
          {t("accounts.detail.categoriesError")}
        </p>
      ) : null}
    </>
  );
}

/** Period (native date inputs) and category chips. */
export function TransactionFilterBar({
  filters,
  onChange,
}: TransactionFilterBarProps): JSX.Element {
  const { t } = useTranslation();

  return (
    <form
      aria-label={t("accounts.detail.filters")}
      className="flex flex-col gap-3"
      onSubmit={(event) => {
        event.preventDefault();
      }}
    >
      <div className="grid grid-cols-2 gap-3">
        <DateField
          id="tx-from"
          label={t("accounts.detail.from")}
          value={filters.from}
          max={filters.to}
          onPick={(from) => {
            onChange({ ...filters, from });
          }}
        />
        <DateField
          id="tx-to"
          label={t("accounts.detail.to")}
          value={filters.to}
          min={filters.from}
          onPick={(to) => {
            onChange({ ...filters, to });
          }}
        />
      </div>
      <CategoryChips filters={filters} onChange={onChange} />
    </form>
  );
}
