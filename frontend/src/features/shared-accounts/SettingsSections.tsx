import { useState, type JSX } from "react";
import { useTranslation } from "react-i18next";
import { toast } from "sonner";

import { PendingButton } from "@/components/form/PendingButton";
import { Button } from "@/components/ui/button";
import { Skeleton } from "@/components/ui/skeleton";
import { useAccounts } from "@/features/accounts/queries";
import { useCurrentUser } from "@/features/identity/queries";
import type { SharedAccount } from "@/features/shared-accounts/api";
import { FriendPicker } from "@/features/shared-accounts/FriendPicker";
import {
  useInviteSharedAccountMember,
  useSetTargetAccount,
} from "@/features/shared-accounts/queries";
import { RadioOption } from "@/features/shared-accounts/RadioOption";

export function MembersSection({
  account,
}: {
  readonly account: SharedAccount;
}): JSX.Element {
  const { t } = useTranslation();
  const me = useCurrentUser();
  const invite = useInviteSharedAccountMember(account.id);
  const [selected, setSelected] = useState<number[]>([]);

  const add = async (): Promise<void> => {
    try {
      for (const id of selected) {
        await invite.mutateAsync(id);
      }
      toast.success(t("sharedAccounts.settings.invited"));
    } catch {
      toast.error(t("sharedAccounts.settings.inviteError"));
    } finally {
      setSelected([]);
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
      {selected.length > 0 ? (
        <PendingButton
          type="button"
          variant="outline"
          className="h-11"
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

export function TargetAccountSection({
  account,
  onDone,
}: {
  readonly account: SharedAccount;
  readonly onDone: () => void;
}): JSX.Element {
  const { t } = useTranslation();
  const me = useCurrentUser();
  const accounts = useAccounts(false);
  const setTarget = useSetTargetAccount(account.id);

  const mine = account.members.find((member) => member.id === me.data?.id);
  const main = accounts.data?.find((candidate) => candidate.is_main);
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
      {accounts.isPending ? <Skeleton className="h-11 w-full" /> : null}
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
      {accounts.isSuccess ? (
        <div
          role="radiogroup"
          aria-labelledby="target-account-label"
          className="flex flex-wrap gap-2"
        >
          {accounts.data.map((candidate) => (
            <RadioOption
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
