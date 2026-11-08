import { RepeatIcon } from "@phosphor-icons/react";
import type { JSX } from "react";
import type { UseFormReturn } from "react-hook-form";
import { useTranslation } from "react-i18next";

import { TextField } from "@/components/form/TextField";
import {
  FormControl,
  FormField,
  FormItem,
  FormLabel,
  FormMessage,
} from "@/components/ui/form";
import { Switch } from "@/components/ui/switch";
import {
  dayOfMonth,
  formatNumericDate,
  formatShortDate,
  isIsoDate,
} from "@/features/accounts/recurringDate";
import type { RecurrenceInterval } from "@/features/accounts/recurringApi";
import { OptionGroup } from "@/features/ledger/OptionGroup";
import type { TransactionInputValues } from "@/features/ledger/schemas";
import { toSupportedLanguage } from "@/i18n";
import { cn } from "@/lib/utils";

type Form = UseFormReturn<TransactionInputValues>;

const intervals: readonly RecurrenceInterval[] = ["monthly", "yearly"];

/**
 * The booking date and, for an expense or income, the "Automatisch wiederholen" toggle below it.
 * With the toggle on, the date field becomes the start of the rule and the interval, an optional end and a hint appear.
 */
export function DateAndRepeatFields({
  form,
}: {
  readonly form: Form;
}): JSX.Element {
  const { t } = useTranslation();
  const transfer = form.watch("type") === "transfer";
  const repeat = form.watch("repeat");

  if (transfer) {
    return <DateField form={form} />;
  }

  return (
    <>
      {repeat ? null : <DateField form={form} />}
      <div
        className={cn(
          "flex flex-col gap-3 rounded-md border px-3",
          repeat ? "border-brand-700" : "border-border",
        )}
      >
        <FormField
          control={form.control}
          name="repeat"
          render={({ field }) => (
            <FormItem className="flex flex-row items-center gap-3">
              <RepeatIcon
                aria-hidden="true"
                className="size-4.5 shrink-0 text-primary"
              />
              <FormLabel className="min-h-11 flex-1 cursor-pointer">
                {t("recurring.repeat.label")}
              </FormLabel>
              <FormControl>
                <Switch
                  ref={field.ref}
                  checked={field.value}
                  onCheckedChange={field.onChange}
                  onBlur={field.onBlur}
                />
              </FormControl>
            </FormItem>
          )}
        />
        {repeat ? <Schedule form={form} /> : null}
      </div>
    </>
  );
}

function DateField({ form }: { readonly form: Form }): JSX.Element {
  const { t } = useTranslation();

  return (
    <TextField
      control={form.control}
      name="booked_on"
      type="date"
      label={t("ledger.fields.date")}
    />
  );
}

/** Interval, start (the booking date field), optional end and the hint of a rule. */
function Schedule({ form }: { readonly form: Form }): JSX.Element {
  const { t } = useTranslation();

  return (
    <div className="flex flex-col gap-3 pb-3">
      <FormField
        control={form.control}
        name="interval"
        render={({ field }) => (
          <FormItem>
            <OptionGroup
              label={t("recurring.fields.interval")}
              variant="segmented"
              options={intervals.map((interval) => ({
                value: interval,
                label: t(`recurring.option.${interval}`),
              }))}
              value={field.value}
              onChange={(value) => {
                field.onChange(
                  intervals.find((interval) => interval === value) ?? "monthly",
                );
              }}
            />
            <FormMessage />
          </FormItem>
        )}
      />
      <div className="grid grid-cols-2 gap-2">
        <TextField
          control={form.control}
          name="booked_on"
          type="date"
          label={t("recurring.fields.startOn")}
        />
        <TextField
          control={form.control}
          name="end_on"
          type="date"
          label={t("recurring.fields.endOn")}
        />
      </div>
      <RepeatHint form={form} />
    </div>
  );
}

/** "Wird am 5. jedes Monats automatisch gebucht, bis 31.12.2027." Hidden while the start is not a full date yet. */
function RepeatHint({ form }: { readonly form: Form }): JSX.Element {
  const [start, end, interval] = form.watch([
    "booked_on",
    "end_on",
    "interval",
  ]);

  return <RepeatHintText start={start} end={end} interval={interval} />;
}

export function RepeatHintText({
  start,
  end,
  interval,
}: {
  readonly start: string;
  readonly end: string;
  readonly interval: RecurrenceInterval;
}): JSX.Element | null {
  const { t, i18n } = useTranslation();
  const lang = toSupportedLanguage(i18n.resolvedLanguage);

  if (!isIsoDate(start)) {
    return null;
  }

  const until = isIsoDate(end) ? formatNumericDate(end, lang) : undefined;
  const day = dayOfMonth(start);
  const date = formatShortDate(start, lang);
  let text: string;
  if (interval === "monthly") {
    text =
      until === undefined
        ? t("recurring.repeat.hintMonthly", { day })
        : t("recurring.repeat.hintMonthlyUntil", { day, until });
  } else {
    text =
      until === undefined
        ? t("recurring.repeat.hintYearly", { date })
        : t("recurring.repeat.hintYearlyUntil", { date, until });
  }

  return <p className="text-xs text-muted-foreground">{text}</p>;
}
