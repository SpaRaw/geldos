import type { JSX } from "react";
import type { Control } from "react-hook-form";
import { useTranslation } from "react-i18next";

import { Button } from "@/components/ui/button";
import { Checkbox } from "@/components/ui/checkbox";
import { FormField, FormItem, FormMessage } from "@/components/ui/form";
import { Skeleton } from "@/components/ui/skeleton";
import { useInvitableFriends } from "@/features/shared-accounts/queries";
import type { CreateSharedAccountInputValues } from "@/features/shared-accounts/schemas";

const NO_IDS: readonly number[] = [];

interface FriendPickerProps {
  readonly value: readonly number[];
  readonly onChange: (ids: number[]) => void;
  /** Friends that are already members and must not be offered. */
  readonly excludeIds?: readonly number[];
  /** Shown when no friend is left to pick. */
  readonly emptyMessage?: string;
}

/** Multi-select of the user's friends (only friends can be invited). */
export function FriendPicker({
  value,
  onChange,
  excludeIds = NO_IDS,
  emptyMessage,
}: FriendPickerProps): JSX.Element {
  const { t } = useTranslation();
  const friends = useInvitableFriends();

  if (friends.isPending) {
    return <Skeleton className="h-11 w-full" />;
  }

  if (friends.isError) {
    return (
      <div className="flex flex-col items-start gap-2">
        <p role="alert" className="text-sm text-destructive">
          {t("sharedAccounts.create.friendsError")}
        </p>
        <Button
          type="button"
          variant="outline"
          className="h-11"
          onClick={() => {
            void friends.refetch();
          }}
        >
          {t("common.retry")}
        </Button>
      </div>
    );
  }

  const candidates = friends.data.filter(
    (friend) => !excludeIds.includes(friend.id),
  );

  if (candidates.length === 0) {
    return (
      <p className="text-sm text-muted-foreground">
        {emptyMessage ?? t("sharedAccounts.create.noFriends")}
      </p>
    );
  }

  const toggle = (id: number, checked: boolean): void => {
    onChange(
      checked ? [...value, id] : value.filter((selected) => selected !== id),
    );
  };

  return (
    <ul className="flex max-h-60 flex-col overflow-y-auto">
      {candidates.map((friend) => {
        const inputId = `shared-account-friend-${String(friend.id)}`;

        return (
          <li key={friend.id}>
            <label
              htmlFor={inputId}
              className="flex min-h-11 cursor-pointer items-center gap-3 rounded-md px-1"
            >
              <Checkbox
                id={inputId}
                checked={value.includes(friend.id)}
                onCheckedChange={(checked) => {
                  toggle(friend.id, checked === true);
                }}
              />
              {friend.username}
            </label>
          </li>
        );
      })}
    </ul>
  );
}

/** Form field wrapping the friend picker, with its label and error message. */
export function FriendsField({
  control,
}: {
  readonly control: Control<CreateSharedAccountInputValues>;
}): JSX.Element {
  const { t } = useTranslation();

  return (
    <FormField
      control={control}
      name="member_ids"
      render={({ field }) => (
        <FormItem>
          <p id="shared-account-friends-label" className="text-sm font-medium">
            {t("sharedAccounts.create.friends")}
          </p>
          <div role="group" aria-labelledby="shared-account-friends-label">
            <FriendPicker value={field.value} onChange={field.onChange} />
          </div>
          <FormMessage />
        </FormItem>
      )}
    />
  );
}
