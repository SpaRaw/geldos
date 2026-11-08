import { RepeatIcon } from "@phosphor-icons/react";
import type { JSX } from "react";
import {
  useWatch,
  type Control,
  type FieldPath,
  type FieldValues,
} from "react-hook-form";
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
import type { RecurrenceInterval } from "@/features/accounts/recurringApi";
import { OptionGroup } from "@/features/ledger/OptionGroup";
import { RepeatHintText } from "@/features/ledger/RepeatFields";
import { cn } from "@/lib/utils";

const intervals: readonly RecurrenceInterval[] = ["monthly", "yearly"];

interface RepeatScheduleProps<T extends FieldValues> {
  readonly control: Control<T>;
  readonly names: {
    readonly repeat: FieldPath<T>;
    readonly interval: FieldPath<T>;
    /** The booking date; with the toggle on it is the start of the rule. */
    readonly start: FieldPath<T>;
    readonly end: FieldPath<T>;
  };
  readonly onToggle?: ((checked: boolean) => void) | undefined;
}

function text(value: unknown): string {
  return typeof value === "string" ? value : "";
}

function intervalOf(value: unknown): RecurrenceInterval {
  return intervals.find((option) => option === value) ?? "monthly";
}

function RepeatToggle<T extends FieldValues>({
  control,
  names,
  repeat,
  onToggle,
}: RepeatScheduleProps<T> & { readonly repeat: boolean }): JSX.Element {
  const { t } = useTranslation();

  return (
    <FormField
      control={control}
      name={names.repeat}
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
              checked={repeat}
              onCheckedChange={(checked) => {
                field.onChange(checked);
                onToggle?.(checked);
              }}
              onBlur={field.onBlur}
            />
          </FormControl>
        </FormItem>
      )}
    />
  );
}

/** Interval, start (the booking date field), optional end and the hint of a rule. */
function ScheduleFields<T extends FieldValues>({
  control,
  names,
}: RepeatScheduleProps<T>): JSX.Element {
  const { t } = useTranslation();
  const start = text(useWatch({ control, name: names.start }));
  const end = text(useWatch({ control, name: names.end }));
  const interval = intervalOf(useWatch({ control, name: names.interval }));

  return (
    <div className="flex flex-col gap-3 pb-3">
      <FormField
        control={control}
        name={names.interval}
        render={({ field }) => (
          <FormItem>
            <OptionGroup
              label={t("recurring.fields.interval")}
              variant="segmented"
              options={intervals.map((option) => ({
                value: option,
                label: t(`recurring.option.${option}`),
              }))}
              value={interval}
              onChange={(value) => {
                field.onChange(intervalOf(value));
              }}
            />
            <FormMessage />
          </FormItem>
        )}
      />
      <div className="grid grid-cols-2 gap-2">
        <TextField
          control={control}
          name={names.start}
          type="date"
          label={t("recurring.fields.startOn")}
        />
        <TextField
          control={control}
          name={names.end}
          type="date"
          label={t("recurring.fields.endOn")}
        />
      </div>
      <RepeatHintText start={start} end={end} interval={interval} />
    </div>
  );
}

/** TRA-05: the date field and the repeat toggle of a shared booking. With the toggle on, the date becomes the start of a rule. */
export function RepeatSchedule<T extends FieldValues>({
  control,
  names,
  onToggle,
}: RepeatScheduleProps<T>): JSX.Element {
  const { t } = useTranslation();
  const repeat = useWatch({ control, name: names.repeat }) === true;

  return (
    <>
      {repeat ? null : (
        <TextField
          control={control}
          name={names.start}
          type="date"
          label={t("ledger.fields.date")}
        />
      )}
      <div
        className={cn(
          "flex flex-col gap-3 rounded-md border px-3",
          repeat ? "border-brand-700" : "border-border",
        )}
      >
        <RepeatToggle
          control={control}
          names={names}
          repeat={repeat}
          onToggle={onToggle}
        />
        {repeat ? <ScheduleFields control={control} names={names} /> : null}
      </div>
    </>
  );
}
