import { useId, type JSX } from "react";
import { useTranslation } from "react-i18next";

import { Avatar } from "@/components/Avatar";
import { Input } from "@/components/ui/input";
import type { Member } from "@/features/shared-accounts/api";
import {
  rowOf,
  useMemberName,
  type SectionProps,
} from "@/features/shared-accounts/expenseSplitShared";
import {
  formatBasisPoints,
  type SplitEvaluation,
  type SplitMode,
  type SplitRow,
} from "@/features/shared-accounts/splitMath";
import { toSupportedLanguage } from "@/i18n";
import { formatCents } from "@/lib/money";
import { cn } from "@/lib/utils";

/** What is still open, live: `noch 3,00 € offen`, `noch 5 % offen`, `1,00 € zu viel` or a check mark. */
function SplitStatus({
  mode,
  split,
}: {
  readonly mode: SplitMode;
  readonly split: SplitEvaluation;
}): JSX.Element {
  const { t, i18n } = useTranslation();
  const lang = toSupportedLanguage(i18n.resolvedLanguage);
  const { sum, target, remaining } = split;

  if (sum === null || target === null || remaining === null) {
    return (
      <p role="status" className="text-xs text-muted-foreground">
        {t("sharedAccounts.expense.needTotal")}
      </p>
    );
  }

  const show = (value: number): string =>
    mode === "percent"
      ? t("sharedAccounts.expense.percentValue", {
          value: formatBasisPoints(Math.abs(value), lang),
        })
      : formatCents(Math.abs(value), lang);
  let rest = "";
  if (remaining > 0) {
    rest = t("sharedAccounts.expense.open", { amount: show(remaining) });
  } else if (remaining < 0) {
    rest = t("sharedAccounts.expense.over", { amount: show(remaining) });
  } else if (split.complete) {
    rest = "✓";
  }

  return (
    <p
      role="status"
      className="flex justify-between gap-2 text-xs text-muted-foreground tabular-nums"
    >
      <span>
        {t("sharedAccounts.expense.sum", {
          sum: show(sum),
          target: show(target),
        })}
      </span>
      <span className={cn(split.complete && "text-brand-300")}>
        {rest}
        {split.complete ? (
          <span className="sr-only">{t("sharedAccounts.expense.matches")}</span>
        ) : null}
      </span>
    </p>
  );
}

interface RowProps {
  readonly member: Member;
  readonly name: string;
  readonly row: SplitRow;
  readonly mode: SplitMode;
  readonly invalid: boolean;
  /** Cents this member gets, when known. */
  readonly shareCents: number | undefined;
  readonly onRow: (row: SplitRow) => void;
}

function MemberValueRow({
  member,
  name,
  row,
  mode,
  invalid,
  shareCents,
  onRow,
}: RowProps): JSX.Element {
  const { t, i18n } = useTranslation();
  const lang = toSupportedLanguage(i18n.resolvedLanguage);
  const nameId = useId();
  const errorId = useId();

  return (
    <li className="flex flex-col gap-1">
      <div className="flex items-center gap-3">
        <Avatar name={member.username} className="size-7 text-xs" />
        <span id={nameId} className="min-w-0 flex-1 truncate text-sm">
          {name}
        </span>
        <div className="flex w-28 flex-none flex-col items-end gap-0.5">
          <div className="relative w-full">
            <Input
              value={row.text}
              onChange={(event) => {
                onRow({ ...row, text: event.target.value });
              }}
              inputMode="decimal"
              autoComplete="off"
              placeholder="0"
              aria-labelledby={nameId}
              aria-invalid={invalid}
              {...(invalid ? { "aria-describedby": errorId } : {})}
              className="h-11 pr-7 text-right tabular-nums"
            />
            <span
              aria-hidden="true"
              className="pointer-events-none absolute top-1/2 right-3 -translate-y-1/2 text-sm text-muted-foreground"
            >
              {mode === "percent" ? "%" : "€"}
            </span>
          </div>
          {mode === "percent" && shareCents !== undefined ? (
            <span className="text-xs text-muted-foreground tabular-nums">
              {formatCents(shareCents, lang)}
            </span>
          ) : null}
        </div>
      </div>
      {invalid ? (
        <p
          id={errorId}
          role="alert"
          className="text-right text-xs text-destructive"
        >
          {t(
            mode === "percent"
              ? "sharedAccounts.expense.invalidPercent"
              : "validation.amount.invalid",
          )}
        </p>
      ) : null}
    </li>
  );
}

/** One input per member: blank or zero means "not involved". */
export function TypedSplit({
  members,
  meId,
  split,
  rows,
  onRow,
  mode,
}: SectionProps & { readonly mode: SplitMode }): JSX.Element {
  const { t } = useTranslation();
  const nameOf = useMemberName(meId);

  return (
    <div className="flex flex-col gap-2">
      <ul
        aria-label={t(
          mode === "percent"
            ? "sharedAccounts.expense.percentList"
            : "sharedAccounts.expense.amountList",
        )}
        className="flex flex-col gap-2"
      >
        {members.map((member) => (
          <MemberValueRow
            key={member.id}
            member={member}
            name={nameOf(member)}
            row={rowOf(rows, member)}
            mode={mode}
            invalid={split.invalidUserIds.includes(member.id)}
            shareCents={split.shares?.get(member.id)}
            onRow={onRow}
          />
        ))}
      </ul>
      <SplitStatus mode={mode} split={split} />
    </div>
  );
}
