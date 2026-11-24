import { CheckIcon, PlusIcon } from "@phosphor-icons/react";
import type { JSX } from "react";
import { useWatch, type UseFormReturn } from "react-hook-form";
import { useTranslation } from "react-i18next";

import { OptionGroup } from "@/features/ledger/OptionGroup";
import type { Member } from "@/features/shared-accounts/membersApi";
import { TypedSplit } from "@/features/shared-accounts/ExpenseTypedSplit";
import {
  rowOf,
  useMemberName,
  type SectionProps,
} from "@/features/shared-accounts/expenseSplitShared";
import type { ExpenseInputValues } from "@/features/shared-accounts/expenseSchema";
import {
  SPLIT_MODES,
  type SplitEvaluation,
  type SplitRow,
} from "@/features/shared-accounts/splitMath";
import { toSupportedLanguage } from "@/i18n";
import { formatCents } from "@/lib/money";
import { cn } from "@/lib/utils";

function useEqualSummary(split: SplitEvaluation): string {
  const { t, i18n } = useTranslation();
  const lang = toSupportedLanguage(i18n.resolvedLanguage);
  const count = split.participants.length;

  if (count === 0) {
    return t("sharedAccounts.expense.noParticipants");
  }

  return split.shares === null
    ? t("sharedAccounts.expense.equalCount", { count })
    : t("sharedAccounts.expense.equalSummary", {
        count,
        amount: formatCents(Math.min(...split.shares.values()), lang),
      });
}

/** The people who share an equal split. At least one has to stay on. */
function EqualSplit({
  members,
  meId,
  split,
  rows,
  onRow,
}: SectionProps): JSX.Element {
  const { t } = useTranslation();
  const nameOf = useMemberName(meId);
  const summary = useEqualSummary(split);

  return (
    <div className="flex flex-col gap-2">
      <p className="text-xs text-muted-foreground tabular-nums">{summary}</p>
      <div
        role="group"
        aria-label={t("sharedAccounts.expense.participants")}
        className="flex flex-wrap gap-2"
      >
        {members.map((member) => {
          const row = rowOf(rows, member);
          const Icon = row.included ? CheckIcon : PlusIcon;

          return (
            <button
              key={member.id}
              type="button"
              aria-pressed={row.included}
              onClick={() => {
                onRow({ ...row, included: !row.included });
              }}
              className={cn(
                "flex min-h-11 items-center gap-2 rounded-md border px-2.5 py-1.5 text-sm outline-none focus-visible:ring-2 focus-visible:ring-ring",
                row.included
                  ? "border-primary bg-primary/10 text-brand-300"
                  : "border-border hover:bg-primary/10",
              )}
            >
              <Icon aria-hidden="true" className="size-4" />
              {nameOf(member)}
            </button>
          );
        })}
      </div>
      <p className="text-xs text-muted-foreground">
        {t("sharedAccounts.expense.equalHint")}
      </p>
    </div>
  );
}

interface ExpenseSplitSectionProps {
  readonly form: UseFormReturn<ExpenseInputValues>;
  readonly members: readonly Member[];
  readonly meId: number;
  readonly split: SplitEvaluation;
}

/** Split tabs (equal, absolute, percent) with the live remainder. Changing the mode clears the typed values. */
export function ExpenseSplitSection({
  form,
  members,
  meId,
  split,
}: ExpenseSplitSectionProps): JSX.Element {
  const { t } = useTranslation();
  const mode = useWatch({ control: form.control, name: "mode" });
  const rows = useWatch({ control: form.control, name: "shares" });

  const changeMode = (value: string): void => {
    form.setValue(
      "mode",
      SPLIT_MODES.find((known) => known === value) ?? "equal",
      { shouldDirty: true },
    );
    form.setValue(
      "shares",
      rows.map((row) => ({ ...row, text: "" })),
      { shouldDirty: true },
    );
  };
  const changeRow = (changed: SplitRow): void => {
    form.setValue(
      "shares",
      rows.map((row) => (row.userId === changed.userId ? changed : row)),
      { shouldDirty: true },
    );
  };
  const props = { members, meId, split, rows, onRow: changeRow };

  return (
    <div className="flex flex-col gap-3">
      <OptionGroup
        label={t("sharedAccounts.expense.split")}
        variant="segmented"
        options={SPLIT_MODES.map((value) => ({
          value,
          label: t(`sharedAccounts.expense.modes.${value}`),
        }))}
        value={mode}
        onChange={changeMode}
      />
      {mode === "equal" ? (
        <EqualSplit {...props} />
      ) : (
        <TypedSplit {...props} mode={mode} />
      )}
    </div>
  );
}
