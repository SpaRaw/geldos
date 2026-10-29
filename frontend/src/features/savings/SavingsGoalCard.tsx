import { PencilSimpleIcon, TrashIcon } from "@phosphor-icons/react";
import type { JSX } from "react";
import { useTranslation } from "react-i18next";

import { Button } from "@/components/ui/button";
import { Card, CardContent } from "@/components/ui/card";
import type { SavingsGoal } from "@/features/savings/api";
import { toSupportedLanguage } from "@/i18n";
import { formatCents } from "@/lib/money";

interface SavingsGoalCardProps {
  readonly goal: SavingsGoal;
  readonly accountName: string | undefined;
  readonly onEdit: (goal: SavingsGoal) => void;
  readonly onDelete: (goal: SavingsGoal) => void;
}

const FULL_BP = 10_000;
const BP_PER_PERCENT = 100;

function GoalDetails({
  goal,
  accountName,
}: {
  readonly goal: SavingsGoal;
  readonly accountName: string | undefined;
}): JSX.Element {
  const { t, i18n } = useTranslation();
  const lang = toSupportedLanguage(i18n.resolvedLanguage);

  return (
    <dl className="grid grid-cols-[auto_1fr] gap-x-3 text-sm text-muted-foreground">
      <dt>{t("savings.fields.account")}</dt>
      <dd>{accountName ?? "–"}</dd>
      <dt>{t("savings.fields.monthlyRate")}</dt>
      <dd className="tabular-nums">
        {formatCents(goal.monthly_rate_cents, lang)}
      </dd>
      <dt>{t("savings.fields.endsOn")}</dt>
      <dd>
        <time dateTime={goal.ends_on}>
          {new Intl.DateTimeFormat(lang, { dateStyle: "medium" }).format(
            new Date(`${goal.ends_on}T00:00:00`),
          )}
        </time>
      </dd>
    </dl>
  );
}

/** One savings goal: progress bar (amount = linked account balance), plan data and actions. */
export function SavingsGoalCard({
  goal,
  accountName,
  onEdit,
  onDelete,
}: SavingsGoalCardProps): JSX.Element {
  const { t, i18n } = useTranslation();
  const lang = toSupportedLanguage(i18n.resolvedLanguage);
  const percent = Math.floor(
    Math.min(goal.progress_bp, FULL_BP) / BP_PER_PERCENT,
  );
  const valueText = t("savings.progress", {
    current: formatCents(goal.current_cents, lang),
    target: formatCents(goal.target_cents, lang),
    percent,
  });
  const name = { name: goal.name };

  return (
    <li>
      <Card>
        <CardContent className="flex items-start gap-3">
          <div className="flex min-w-0 flex-1 flex-col gap-2">
            <span className="truncate font-medium">{goal.name}</span>
            <div
              role="progressbar"
              aria-label={goal.name}
              aria-valuemin={0}
              aria-valuemax={100}
              aria-valuenow={percent}
              aria-valuetext={valueText}
              className="h-3 w-full overflow-hidden rounded-full bg-muted"
            >
              <div
                className="h-full rounded-full bg-primary"
                style={{ width: `${String(percent)}%` }}
              />
            </div>
            <span className="text-sm tabular-nums">{valueText}</span>
            <GoalDetails goal={goal} accountName={accountName} />
          </div>
          <Button
            variant="ghost"
            size="icon"
            className="size-11"
            aria-label={t("savings.edit.action", name)}
            onClick={() => {
              onEdit(goal);
            }}
          >
            <PencilSimpleIcon aria-hidden />
          </Button>
          <Button
            variant="ghost"
            size="icon"
            className="size-11"
            aria-label={t("savings.delete.action", name)}
            onClick={() => {
              onDelete(goal);
            }}
          >
            <TrashIcon aria-hidden />
          </Button>
        </CardContent>
      </Card>
    </li>
  );
}
