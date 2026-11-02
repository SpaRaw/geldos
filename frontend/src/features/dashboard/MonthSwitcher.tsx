import { CaretLeftIcon, CaretRightIcon } from "@phosphor-icons/react";
import type { JSX } from "react";
import { useTranslation } from "react-i18next";

import { Button } from "@/components/ui/button";
import { monthLabel, shiftMonth } from "@/features/dashboard/month";
import { toSupportedLanguage } from "@/i18n";

interface MonthSwitcherProps {
  /** `YYYY-MM` */
  readonly month: string;
  readonly onChange: (month: string) => void;
}

/** Previous / next month controls around the name of the shown month. */
export function MonthSwitcher({
  month,
  onChange,
}: MonthSwitcherProps): JSX.Element {
  const { t, i18n } = useTranslation();
  const lang = toSupportedLanguage(i18n.resolvedLanguage);

  return (
    <div className="flex items-center justify-between">
      <Button
        variant="ghost"
        className="size-11 text-primary"
        aria-label={t("dashboard.free.prevMonth")}
        onClick={() => {
          onChange(shiftMonth(month, -1));
        }}
      >
        <CaretLeftIcon aria-hidden className="size-5" />
      </Button>
      <span aria-live="polite" className="text-sm font-medium">
        {monthLabel(month, lang)}
      </span>
      <Button
        variant="ghost"
        className="size-11 text-primary"
        aria-label={t("dashboard.free.nextMonth")}
        onClick={() => {
          onChange(shiftMonth(month, 1));
        }}
      >
        <CaretRightIcon aria-hidden className="size-5" />
      </Button>
    </div>
  );
}
