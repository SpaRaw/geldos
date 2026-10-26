import { useId, useState } from "react";
import type { JSX } from "react";
import { useTranslation } from "react-i18next";

import type { Category } from "@/components/categoryApi";
import { CategoryOptions } from "@/components/CategoryOptions";
import { CategoryTrigger } from "@/components/CategoryTrigger";
import { useCategorySearch } from "@/components/useCategorySearch";
import { Command, CommandInput } from "@/components/ui/command";
import {
  Popover,
  PopoverContent,
  PopoverTrigger,
} from "@/components/ui/popover";

interface CategoryComboboxProps {
  /** Selected category id, `null` for none. */
  readonly value: number | null;
  readonly onChange: (id: number | null) => void;
  readonly onBlur?: () => void;
  readonly id?: string;
  readonly disabled?: boolean;
  readonly invalid?: boolean;
  /** Name shown for `value` when it was set from outside (e.g. editing an existing entry). */
  readonly initialName?: string;
  readonly className?: string;
  readonly "aria-describedby"?: string;
}

/**
 * Autocomplete for the global category list; typing an unknown name offers to create it.
 * With react-hook-form wrap it in `Controller` (value = category id).
 */
export function CategoryCombobox({
  value,
  onChange,
  onBlur,
  id,
  disabled = false,
  invalid = false,
  initialName,
  className,
  "aria-describedby": describedBy,
}: CategoryComboboxProps): JSX.Element {
  const { t } = useTranslation();
  const listId = useId();
  const [open, setOpen] = useState(false);
  const [typed, setTyped] = useState("");
  const [picked, setPicked] = useState<Category | null>(null);

  const search = useCategorySearch(open, typed, (category) => {
    select(category);
  });

  const label = value === null ? null : shownName(picked, value, initialName);
  const triggerText = label ?? t("category.placeholder");
  const createLabel = search.canCreate
    ? t("category.create", { name: typed.trim() })
    : null;

  function select(category: Category): void {
    setPicked(category);
    onChange(category.id);
    setOpen(false);
    setTyped("");
    search.resetCreate();
  }

  function handleOpenChange(next: boolean): void {
    setOpen(next);

    if (!next) {
      setTyped("");
      search.resetCreate();
      onBlur?.();
    }
  }

  return (
    <Popover open={open} onOpenChange={handleOpenChange}>
      <PopoverTrigger asChild>
        <CategoryTrigger
          id={id}
          text={triggerText}
          isPlaceholder={label === null}
          open={open}
          listId={listId}
          disabled={disabled}
          invalid={invalid}
          describedBy={describedBy}
          className={className}
        />
      </PopoverTrigger>
      <PopoverContent
        align="start"
        className="w-(--radix-popover-trigger-width) p-0"
      >
        <Command shouldFilter={false} label={t("category.searchLabel")}>
          <CommandInput
            value={typed}
            onValueChange={setTyped}
            placeholder={t("category.search")}
          />
          <CategoryOptions
            id={listId}
            results={search.results}
            selectedId={value}
            settled={search.settled}
            searchFailed={search.searchFailed}
            createFailed={search.createFailed}
            createLabel={createLabel}
            onSelect={select}
            onCreate={search.create}
          />
        </Command>
      </PopoverContent>
    </Popover>
  );
}

function shownName(
  picked: Category | null,
  value: number,
  initialName: string | undefined,
): string | null {
  return picked?.id === value ? picked.name : (initialName ?? null);
}
