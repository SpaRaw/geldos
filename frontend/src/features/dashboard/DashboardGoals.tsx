import { PiggyBankIcon } from "@phosphor-icons/react";
import type { JSX } from "react";
import { useTranslation } from "react-i18next";
import { Link } from "react-router";

import { Button } from "@/components/ui/button";
import { Skeleton } from "@/components/ui/skeleton";
import type { SavingsGoal } from "@/features/savings/api";
import { useSavingsGoals } from "@/features/savings/queries";
import { toSupportedLanguage } from "@/i18n";
import { formatCents } from "@/lib/money";

const FULL_PERCENT = 100;
const BP_PER_PERCENT = 100;

function GoalCard({ goal }: { readonly goal: SavingsGoal }): JSX.Element {
  const { t, i18n } = useTranslation();
  const lang = toSupportedLanguage(i18n.resolvedLanguage);
  const percent = Math.min(
    Math.floor(goal.progress_bp / BP_PER_PERCENT),
    FULL_PERCENT,
  );
  const barPercent = percent;
  const date = new Intl.DateTimeFormat(lang, { dateStyle: "medium" }).format(
    new Date(`${goal.ends_on}T00:00:00`),
  );

  return (
    <li className="flex w-50 shrink-0 snap-start flex-col gap-2 rounded-lg border bg-card p-3">
      <div className="flex items-center justify-between">
        <PiggyBankIcon aria-hidden className="size-5 text-brand-300" />
        <span className="text-xs font-medium tabular-nums">{percent} %</span>
      </div>
      <span className="truncate font-medium">{goal.name}</span>
      <span className="text-sm tabular-nums">
        {t("dashboard.goals.amounts", {
          current: formatCents(goal.current_cents, lang),
          target: formatCents(goal.target_cents, lang),
        })}
      </span>
      <div
        role="progressbar"
        aria-label={goal.name}
        aria-valuemin={0}
        aria-valuemax={FULL_PERCENT}
        aria-valuenow={barPercent}
        className="h-[3px] w-full overflow-hidden rounded-full bg-muted"
      >
        <div
          data-testid="goal-bar-fill"
          className="h-full bg-primary"
          style={{ width: `${String(barPercent)}%` }}
        />
      </div>
      <span className="text-xs text-muted-foreground">
        {t("dashboard.goals.plan", {
          rate: formatCents(goal.monthly_rate_cents, lang),
          date,
        })}
      </span>
    </li>
  );
}

function GoalsBody(): JSX.Element {
  const { t } = useTranslation();
  const goals = useSavingsGoals();

  if (goals.isPending) {
    return (
      <div
        role="status"
        aria-label={t("dashboard.goals.loading")}
        className="flex gap-3 overflow-hidden pb-2"
      >
        <Skeleton className="h-32 w-50 shrink-0 motion-reduce:animate-none" />
        <Skeleton className="h-32 w-50 shrink-0 motion-reduce:animate-none" />
      </div>
    );
  }
  if (goals.isError) {
    return (
      <div role="alert" className="flex flex-col items-start gap-2 text-sm">
        <p>{t("dashboard.goals.loadError")}</p>
        <Button
          variant="outline"
          className="min-h-11"
          onClick={() => void goals.refetch()}
        >
          {t("common.retry")}
        </Button>
      </div>
    );
  }
  if (goals.data.length === 0) {
    return (
      <div className="flex flex-col items-start gap-2 text-sm text-muted-foreground">
        <p>{t("dashboard.goals.empty")}</p>
        <Button
          asChild
          variant="outline"
          className="min-h-11 border-primary bg-transparent text-primary hover:bg-primary/10 active:bg-primary/20"
        >
          <Link to="/accounts">{t("dashboard.goals.create")}</Link>
        </Button>
      </div>
    );
  }
  return (
    <ul
      aria-label={t("dashboard.goals.title")}
      className="-mx-4 flex snap-x gap-3 overflow-x-auto px-4 pb-2"
    >
      {goals.data.map((goal) => (
        <GoalCard key={goal.id} goal={goal} />
      ))}
    </ul>
  );
}

/** Dashboard section with the user's savings goals and their progress (DAS-02, SPA-03). */
export function DashboardGoals(): JSX.Element {
  const { t } = useTranslation();

  return (
    <section className="flex flex-col gap-3">
      <h2 className="font-heading text-sm font-medium text-muted-foreground">
        {t("dashboard.goals.title")}
      </h2>
      <GoalsBody />
    </section>
  );
}
