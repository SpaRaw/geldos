import { ChevronsUpDownIcon } from "lucide-react";
import type { ComponentProps, JSX } from "react";
import { useTranslation } from "react-i18next";

import { Button } from "@/components/ui/button";
import { cn } from "@/lib/utils";

interface CategoryTriggerProps extends Omit<
  ComponentProps<"button">,
  "id" | "className" | "disabled"
> {
  readonly id: string | undefined;
  /** Selected name, or the placeholder. */
  readonly text: string;
  readonly isPlaceholder: boolean;
  readonly open: boolean;
  readonly listId: string;
  readonly disabled: boolean;
  readonly invalid: boolean;
  readonly describedBy: string | undefined;
  readonly className: string | undefined;
}

/** The button that opens the list. A combobox takes no name from content, so the name is an explicit aria-label. */
export function CategoryTrigger({
  id,
  text,
  isPlaceholder,
  open,
  listId,
  disabled,
  invalid,
  describedBy,
  className,
  ...slotProps
}: CategoryTriggerProps): JSX.Element {
  const { t } = useTranslation();

  return (
    <Button
      {...slotProps}
      id={id}
      type="button"
      variant="outline"
      role="combobox"
      aria-label={`${t("category.label")}: ${text}`}
      aria-expanded={open}
      aria-haspopup="listbox"
      aria-controls={open ? listId : undefined}
      aria-invalid={invalid}
      aria-describedby={describedBy}
      disabled={disabled}
      className={cn(
        "min-h-11 w-full justify-between px-3 font-normal",
        isPlaceholder && "text-muted-foreground",
        className,
      )}
    >
      <span className="truncate">{text}</span>
      <ChevronsUpDownIcon aria-hidden="true" className="opacity-50" />
    </Button>
  );
}
