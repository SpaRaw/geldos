import type { UseQueryResult } from "@tanstack/react-query";
import { PlusIcon } from "@phosphor-icons/react";
import { useState, type JSX } from "react";
import { useTranslation } from "react-i18next";

import { Button } from "@/components/ui/button";
import { Skeleton } from "@/components/ui/skeleton";
import { useAccounts } from "@/features/accounts/queries";
import type { SavingsGoal } from "@/features/savings/api";
import { DeleteSavingsGoalDialog } from "@/features/savings/DeleteSavingsGoalDialog";
import { SavingsGoalCard } from "@/features/savings/SavingsGoalCard";
import {
  SavingsGoalDialog,
  type GoalDialogTarget,
} from "@/features/savings/SavingsGoalDialog";
import { useSavingsGoals } from "@/features/savings/queries";

interface GoalsContentProps {
  readonly goals: UseQueryResult<SavingsGoal[]>;
  readonly names: ReadonlyMap<number, string>;
  readonly onEdit: (goal: SavingsGoal) => void;
  readonly onDelete: (goal: SavingsGoal) => void;
}

function GoalsContent({
  goals,
  names,
  onEdit,
  onDelete,
}: GoalsContentProps): JSX.Element {
  const { t } = useTranslation();
  let content: JSX.Element;
  if (goals.isPending) {
    content = (
      <div
        role="status"
        aria-label={t("savings.loading")}
        className="flex flex-col gap-3"
      >
        <Skeleton className="h-32 w-full motion-reduce:animate-none" />
        <Skeleton className="h-32 w-full motion-reduce:animate-none" />
      </div>
    );
  } else if (goals.isError) {
    content = (
      <div role="alert" className="flex flex-col items-start gap-2 text-sm">
        <p>{t("savings.loadError")}</p>
        <Button
          variant="outline"
          className="min-h-11"
          onClick={() => void goals.refetch()}
        >
          {t("common.retry")}
        </Button>
      </div>
    );
  } else if (goals.data.length === 0) {
    content = (
      <p className="text-sm text-muted-foreground">{t("savings.empty")}</p>
    );
  } else {
    content = (
      <ul aria-label={t("savings.list")} className="flex flex-col gap-3">
        {goals.data.map((goal) => (
          <SavingsGoalCard
            key={goal.id}
            goal={goal}
            accountName={names.get(goal.account_id)}
            onEdit={onEdit}
            onDelete={onDelete}
          />
        ))}
      </ul>
    );
  }
  return content;
}

/** Savings goals of the user (SPA-01/02). Saving happens by transferring money to the linked account. */
export function SavingsTab(): JSX.Element {
  const { t } = useTranslation();
  const goals = useSavingsGoals();
  const accounts = useAccounts(false);
  const [target, setTarget] = useState<GoalDialogTarget>(null);
  const [deleting, setDeleting] = useState<SavingsGoal | null>(null);

  const linked = new Set((goals.data ?? []).map((goal) => goal.account_id));
  const ownAccountId =
    target !== null && target !== "new" ? target.account_id : null;
  const freeAccounts = (accounts.data ?? []).filter(
    (account) => !linked.has(account.id) || account.id === ownAccountId,
  );
  const names = new Map(
    (accounts.data ?? []).map((account) => [account.id, account.name]),
  );

  return (
    <div className="flex flex-col gap-4">
      <div className="flex flex-wrap items-center justify-between gap-3">
        <p className="min-w-0 flex-1 text-sm text-muted-foreground">
          {t("savings.hint")}
        </p>
        <Button
          className="min-h-11 border-primary bg-transparent text-brand-300 hover:bg-primary/10 active:bg-primary/20"
          onClick={() => {
            setTarget("new");
          }}
        >
          <PlusIcon aria-hidden />
          {t("savings.create.open")}
        </Button>
      </div>
      <GoalsContent
        goals={goals}
        names={names}
        onEdit={setTarget}
        onDelete={setDeleting}
      />
      <SavingsGoalDialog
        target={target}
        freeAccounts={freeAccounts}
        onClose={() => {
          setTarget(null);
        }}
      />
      <DeleteSavingsGoalDialog
        goal={deleting}
        onClose={() => {
          setDeleting(null);
        }}
      />
    </div>
  );
}
