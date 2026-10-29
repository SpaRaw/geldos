import type { JSX } from "react";
import { useTranslation } from "react-i18next";

import type { TransactionType } from "@/features/ledger/api";
import { cn } from "@/lib/utils";

interface TypeToggleProps {
  readonly value: TransactionType;
  readonly onChange: (type: TransactionType) => void;
}

const types = ["expense", "income"] as const;

/** Segmented control for the transaction type (radio semantics, touch-sized). */
export function TypeToggle({ value, onChange }: TypeToggleProps): JSX.Element {
  const { t } = useTranslation();

  return (
    <div
      role="radiogroup"
      aria-label={t("ledger.fields.type")}
      className="grid grid-cols-2 gap-1 rounded-lg bg-muted p-1"
    >
      {types.map((type) => (
        <button
          key={type}
          type="button"
          role="radio"
          aria-checked={value === type}
          onClick={() => {
            onChange(type);
          }}
          className={cn(
            "min-h-11 rounded-md text-sm font-medium outline-none focus-visible:ring-2 focus-visible:ring-ring",
            value === type
              ? "bg-background text-foreground shadow-sm"
              : "text-muted-foreground",
          )}
        >
          {t(`ledger.types.${type}`)}
        </button>
      ))}
    </div>
  );
}
