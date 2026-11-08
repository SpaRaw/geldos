import { RepeatIcon } from "@phosphor-icons/react";
import type { JSX } from "react";
import { useWatch, type UseFormReturn } from "react-hook-form";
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
import type { ExpenseInputValues } from "@/features/shared-accounts/expenseSchema";
import { cn } from "@/lib/utils";

type Form = UseFormReturn<ExpenseInputValues>;

const intervals: readonly RecurrenceInterval[] = ["monthly", "yearly"];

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

function Schedule({ form }: { readonly form: Form }): JSX.Element {
  const { t } = useTranslation();
  const [start, end, interval] = useWatch({
    control: form.control,
    name: ["booked_on", "end_on", "interval"],
  });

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
              options={intervals.map((option) => ({
                value: option,
                label: t(`recurring.option.${option}`),
              }))}
              value={field.value}
              onChange={(value) => {
                field.onChange(
                  intervals.find((option) => option === value) ?? "monthly",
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
      <RepeatHintText start={start} end={end} interval={interval} />
    </div>
  );
}

/**
 * TRA-05: the booking date and the repeat toggle of a new shared entry, as in quick add. With the toggle on, the date
 * becomes the start of the rule. A rule needs a payer, so turning it on replaces an open payer with me (GEM-10).
 */
export function SharedRepeatFields({
  form,
  meId,
}: {
  readonly form: Form;
  readonly meId: number;
}): JSX.Element {
  const { t } = useTranslation();
  const repeat = useWatch({ control: form.control, name: "repeat" });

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
                  onCheckedChange={(checked) => {
                    field.onChange(checked);
                    if (
                      checked &&
                      form.getValues("paid_by") === null &&
                      !form.getValues("paid_from_pot")
                    ) {
                      form.setValue("paid_by", meId);
                    }
                  }}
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
