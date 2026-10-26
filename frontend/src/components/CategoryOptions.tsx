import { CheckIcon } from "lucide-react";
import type { JSX } from "react";
import { useTranslation } from "react-i18next";

import type { Category } from "@/components/categoryApi";
import type { SearchStatus } from "@/components/useCategorySearch";
import {
  CommandEmpty,
  CommandGroup,
  CommandItem,
  CommandList,
} from "@/components/ui/command";

interface CategoryOptionsProps {
  readonly id: string;
  readonly results: readonly Category[];
  readonly selectedId: number | null;
  readonly status: SearchStatus;
  readonly searchFailed: boolean;
  readonly createFailed: boolean;
  readonly createLabel: string | null;
  readonly onSelect: (category: Category) => void;
  readonly onCreate: () => void;
}

function ErrorLine({ message }: { readonly message: string }): JSX.Element {
  return (
    <p role="alert" className="px-2 py-3 text-sm text-destructive">
      {message}
    </p>
  );
}

/** Option list: found categories, a "create" option for an unknown name, empty and error states. */
export function CategoryOptions({
  id,
  results,
  selectedId,
  status,
  searchFailed,
  createFailed,
  createLabel,
  onSelect,
  onCreate,
}: CategoryOptionsProps): JSX.Element {
  const { t } = useTranslation();
  const settled = status === "idle";
  const statusText = {
    idle: "",
    loading: t("category.loading"),
    creating: t("category.creating"),
  }[status];
  const isEmpty =
    settled && !searchFailed && results.length === 0 && createLabel === null;

  return (
    <CommandList id={id}>
      {searchFailed ? <ErrorLine message={t("category.searchError")} /> : null}
      {createFailed ? <ErrorLine message={t("category.createError")} /> : null}
      <p
        role="status"
        className={
          settled ? "sr-only" : "px-2 py-3 text-sm text-muted-foreground"
        }
      >
        {statusText}
      </p>
      {isEmpty ? <CommandEmpty>{t("category.empty")}</CommandEmpty> : null}
      <CommandGroup>
        {results.map((category) => (
          <CommandItem
            key={category.id}
            value={String(category.id)}
            onSelect={() => {
              onSelect(category);
            }}
          >
            <span className="min-w-0 truncate">{category.name}</span>
            {category.id === selectedId ? (
              <CheckIcon aria-hidden="true" className="ml-auto" />
            ) : null}
          </CommandItem>
        ))}
        {createLabel === null ? null : (
          <CommandItem value="__create__" onSelect={onCreate}>
            {createLabel}
          </CommandItem>
        )}
      </CommandGroup>
    </CommandList>
  );
}
