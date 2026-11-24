import { useState, type JSX } from "react";
import { useTranslation } from "react-i18next";
import { toast } from "sonner";

import { PendingButton } from "@/components/form/PendingButton";
import { Button } from "@/components/ui/button";
import { Skeleton } from "@/components/ui/skeleton";
import type { Account } from "@/features/accounts/api";
import { useAccounts } from "@/features/accounts/queries";
import { useSavingsGoals } from "@/features/savings/queries";
import { useCurrentUser } from "@/features/identity/queries";
import type { SharedAccount } from "@/features/shared-accounts/groupApi";
import { FriendPicker } from "@/features/shared-accounts/FriendPicker";
import {
  useInviteSharedAccountMember,
  useSetTargetAccount,
} from "@/features/shared-accounts/queries";
import { RadioOption } from "@/features/shared-accounts/RadioOption";

export function MembersSection({
  account,
  onDone,
}: {
  readonly account: SharedAccount;
  readonly onDone: () => void;
}): JSX.Element {
  const { t } = useTranslation();
  const me = useCurrentUser();
  const invite = useInviteSharedAccountMember(account.id);
  const [selected, setSelected] = useState<number[]>([]);

  const add = async (): Promise<void> => {
    // Ids that were invited drop out; a failed one and the rest stay selected for a retry.
    let remaining = selected;
    try {
      for (const id of selected) {
        await invite.mutateAsync(id);
        remaining = remaining.filter((other) => other !== id);
      }
      toast.success(t("sharedAccounts.settings.invited"));
      onDone();
    } catch {
      toast.error(t("sharedAccounts.settings.inviteError"));
    } finally {
      setSelected(remaining);
    }
  };

  return (
    <section className="flex flex-col gap-2">
      <h3 className="text-sm font-medium">
        {t("sharedAccounts.detail.members")}
      </h3>
      <ul
        aria-label={t("sharedAccounts.detail.members")}
        className="flex flex-wrap gap-2"
      >
        {account.members.map((member) => (
          <li
            key={member.id}
            className="flex min-h-9 items-center gap-2 rounded-full border px-3 text-sm"
          >
            {member.username}
            {member.id === me.data?.id ? (
              <span className="text-xs text-muted-foreground">
                {t("sharedAccounts.settings.you")}
              </span>
            ) : null}
          </li>
        ))}
      </ul>
      <p className="mt-2 text-sm font-medium">
        {t("sharedAccounts.create.friends")}
      </p>
      <FriendPicker
        value={selected}
        onChange={setSelected}
        excludeIds={account.members.map((member) => member.id)}
        emptyMessage={t("sharedAccounts.settings.noInvitable")}
      />
      <p className="text-xs text-muted-foreground">
        {t("sharedAccounts.settings.inviteHint")}
      </p>
      {selected.length > 0 ? (
        <PendingButton
          type="button"
          variant="outline"
          className="h-11 border-primary bg-transparent text-primary hover:bg-primary/10 active:bg-primary/20"
          pending={invite.isPending}
          onClick={() => {
            void add();
          }}
        >
          {t("sharedAccounts.settings.invite")}
        </PendingButton>
      ) : null}
    </section>
  );
}

/** Own active accounts minus savings-goal accounts (not valid targets). If goals fail to load, all accounts are offered. */
function useTargetOptions(): {
  readonly accounts: ReturnType<typeof useAccounts>;
  readonly waiting: boolean;
  readonly options: readonly Account[];
} {
  const accounts = useAccounts(false);
  const goals = useSavingsGoals();
  const goalIds = new Set(goals.data?.map((goal) => goal.account_id));

  return {
    accounts,
    waiting: accounts.isPending || goals.isPending,
    options: (accounts.data ?? []).filter(
      (candidate) => !goalIds.has(candidate.id),
    ),
  };
}

export function TargetAccountSection({
  account,
  onDone,
}: {
  readonly account: SharedAccount;
  readonly onDone: () => void;
}): JSX.Element {
  const { t } = useTranslation();
  const me = useCurrentUser();
  const { accounts, waiting, options } = useTargetOptions();
  const setTarget = useSetTargetAccount(account.id);

  const mine = account.members.find((member) => member.id === me.data?.id);
  const main = options.find((candidate) => candidate.is_main);
  const current = mine?.target_account_id ?? main?.id;

  const choose = async (id: number, isMain: boolean): Promise<void> => {
    try {
      // The main account is the default: store it as "no explicit target".
      await setTarget.mutateAsync(isMain ? null : id);
      toast.success(t("sharedAccounts.settings.targetSaved"));
      onDone();
    } catch {
      toast.error(t("sharedAccounts.settings.targetError"));
    }
  };

  return (
    <section className="flex flex-col gap-2">
      <p id="target-account-label" className="text-sm font-medium">
        {t("sharedAccounts.settings.target")}
      </p>
      <p className="text-xs text-muted-foreground">
        {t("sharedAccounts.settings.targetHint")}
      </p>
      {waiting ? <Skeleton className="h-11 w-full" /> : null}
      {accounts.isError ? (
        <div className="flex flex-col items-start gap-2">
          <p role="alert" className="text-sm text-destructive">
            {t("accounts.loadError")}
          </p>
          <Button
            type="button"
            variant="outline"
            className="h-11"
            onClick={() => {
              void accounts.refetch();
            }}
          >
            {t("common.retry")}
          </Button>
        </div>
      ) : null}
      {accounts.isSuccess && !waiting ? (
        <div
          role="radiogroup"
          aria-labelledby="target-account-label"
          className="flex flex-wrap gap-2"
        >
          {options.map((candidate) => (
            <RadioOption
              variant="chip"
              key={candidate.id}
              name="target_account"
              label={candidate.name}
              checked={candidate.id === current}
              disabled={setTarget.isPending}
              onSelect={() => {
                void choose(candidate.id, candidate.is_main);
              }}
            />
          ))}
        </div>
      ) : null}
    </section>
  );
}
