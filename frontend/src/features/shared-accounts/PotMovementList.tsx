import { PencilSimpleIcon, PiggyBankIcon } from "@phosphor-icons/react";
import { useState, type JSX } from "react";
import { useTranslation } from "react-i18next";

import { Button } from "@/components/ui/button";
import { Skeleton } from "@/components/ui/skeleton";
import type { Member } from "@/features/shared-accounts/membersApi";
import type { PotMovement } from "@/features/shared-accounts/potApi";
import { PotMovementEditSheet } from "@/features/shared-accounts/PotMovementEditSheet";
import { usePotMovements } from "@/features/shared-accounts/potQueries";
import { useMemberName } from "@/features/shared-accounts/useMemberName";
import { toSupportedLanguage } from "@/i18n";
import { formatCents } from "@/lib/money";
import { cn } from "@/lib/utils";

function MovementRow({
  movement,
  who,
  onEdit,
}: {
  readonly movement: PotMovement;
  readonly who: string;
  readonly onEdit: (movement: PotMovement) => void;
}): JSX.Element {
  const { t, i18n } = useTranslation();
  const lang = toSupportedLanguage(i18n.resolvedLanguage);
  const contribution = movement.kind === "contribution";
  const kind = t(`sharedAccounts.pot.movement.${movement.kind}`);
  const date = new Intl.DateTimeFormat(i18n.language, {
    dateStyle: "medium",
  }).format(new Date(`${movement.booked_on}T00:00:00`));
  const amount = formatCents(movement.amount_cents, lang);

  return (
    <li className="flex min-h-14 items-center gap-3 py-2 rule-fade">
      <span
        aria-hidden="true"
        className="grid size-9 flex-none place-items-center rounded-md bg-card"
      >
        <PiggyBankIcon className="size-5" />
      </span>
      <div className="flex min-w-0 flex-1 flex-col">
        <span className="truncate text-sm font-medium">
          {movement.description ?? kind}
        </span>
        <span className="flex flex-wrap gap-x-3 text-xs text-muted-foreground">
          <span>{who}</span>
          <span>{kind}</span>
          <span>{date}</span>
        </span>
      </div>
      <span
        className={cn(
          "flex-none text-sm font-medium tabular-nums",
          contribution ? "text-brand-300" : "text-foreground",
        )}
      >
        {contribution ? `+${amount}` : `-${amount}`}
      </span>
      {movement.can_edit ? (
        <Button
          variant="ghost"
          className="min-h-11 min-w-11 flex-none"
          aria-label={t("sharedAccounts.pot.movement.editAction", {
            name: movement.description ?? kind,
          })}
          onClick={() => {
            onEdit(movement);
          }}
        >
          <PencilSimpleIcon aria-hidden="true" className="size-5" />
        </Button>
      ) : null}
    </li>
  );
}

/** GEM-16, GEM-18: every member sees all contributions and payouts, and changes only the own ones. */
export function PotMovementList({
  sharedAccountId,
  members,
  meId,
}: {
  readonly sharedAccountId: number;
  readonly members: readonly Member[];
  readonly meId: number;
}): JSX.Element {
  const { t } = useTranslation();
  const movements = usePotMovements(sharedAccountId);
  const nameOf = useMemberName(members, meId);
  const [editing, setEditing] = useState<PotMovement | null>(null);

  if (movements.isPending) {
    return (
      <Skeleton
        role="status"
        aria-label={t("sharedAccounts.pot.movement.loading")}
        className="h-16 w-full motion-reduce:animate-none"
      />
    );
  }

  if (movements.isError) {
    return (
      <div className="flex flex-col items-start gap-2">
        <p>{t("sharedAccounts.pot.movement.loadError")}</p>
        <Button
          variant="outline"
          className="h-11"
          onClick={() => {
            void movements.refetch();
          }}
        >
          {t("common.retry")}
        </Button>
      </div>
    );
  }

  if (movements.data.length === 0) {
    return (
      <p className="text-sm text-muted-foreground">
        {t("sharedAccounts.pot.movement.empty")}
      </p>
    );
  }

  return (
    <>
      <ul
        aria-label={t("sharedAccounts.pot.movement.list")}
        className="flex flex-col"
      >
        {movements.data.map((movement) => (
          <MovementRow
            key={movement.id}
            movement={movement}
            who={nameOf(movement.user_id)}
            onEdit={setEditing}
          />
        ))}
      </ul>
      {editing === null ? null : (
        <PotMovementEditSheet
          sharedAccountId={sharedAccountId}
          movement={editing}
          onClose={() => {
            setEditing(null);
          }}
        />
      )}
    </>
  );
}
