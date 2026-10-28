import type { JSX } from "react";
import { useState } from "react";
import { useTranslation } from "react-i18next";
import { toast } from "sonner";

import { Button } from "@/components/ui/button";
import { Skeleton } from "@/components/ui/skeleton";
import type { FriendRequest, FriendUser } from "@/features/friendship/api";
import { RemoveFriendDialog } from "@/features/friendship/RemoveFriendDialog";
import {
  useAcceptFriendRequest,
  useDeclineFriendRequest,
  useFriendRequests,
  useFriends,
} from "@/features/friendship/queries";
import { useDocumentTitle } from "@/lib/hooks/useDocumentTitle";

const rowClass =
  "flex min-h-14 flex-wrap items-center justify-between gap-2 rounded-lg border p-3";

function LoadError({ onRetry }: { readonly onRetry: () => void }): JSX.Element {
  const { t } = useTranslation();

  return (
    <div role="alert" className="flex flex-col items-start gap-2 text-sm">
      <p>{t("friendship.loadError")}</p>
      <Button variant="outline" className="min-h-11" onClick={onRetry}>
        {t("common.retry")}
      </Button>
    </div>
  );
}

function Section({
  title,
  children,
}: {
  readonly title: string;
  readonly children: JSX.Element;
}): JSX.Element {
  return (
    <section className="flex flex-col gap-2">
      <h2 className="font-heading text-lg font-semibold">{title}</h2>
      {children}
    </section>
  );
}

function IncomingRow({
  request,
}: {
  readonly request: FriendRequest;
}): JSX.Element {
  const { t } = useTranslation();
  const accept = useAcceptFriendRequest();
  const decline = useDeclineFriendRequest();
  const busy = accept.isPending || decline.isPending;
  const name = request.user.username;
  const failure = (): void => {
    toast.error(t("errors.generic"));
  };

  return (
    <li className={rowClass}>
      <span className="flex flex-col">
        <span className="font-medium">{name}</span>
        <span className="text-sm text-muted-foreground">
          {t("friendship.requests.viaLink")}
        </span>
      </span>
      <span className="flex gap-2">
        <Button
          className="min-h-11"
          disabled={busy}
          aria-label={t("friendship.requests.acceptLabel", { name })}
          onClick={() => {
            accept.mutate(request.id, {
              onSuccess: () => {
                toast.success(t("friendship.requests.accepted", { name }));
              },
              onError: failure,
            });
          }}
        >
          {t("friendship.requests.accept")}
        </Button>
        <Button
          variant="outline"
          className="min-h-11"
          disabled={busy}
          aria-label={t("friendship.requests.declineLabel", { name })}
          onClick={() => {
            decline.mutate(request.id, {
              onSuccess: () => {
                toast.success(t("friendship.requests.declined"));
              },
              onError: failure,
            });
          }}
        >
          {t("friendship.requests.decline")}
        </Button>
      </span>
    </li>
  );
}

function Requests(): JSX.Element | null {
  const { t } = useTranslation();
  const requests = useFriendRequests();

  if (requests.isError) {
    return (
      <LoadError
        onRetry={() => {
          void requests.refetch();
        }}
      />
    );
  }

  if (requests.isPending) {
    return <Skeleton className="h-14 w-full motion-reduce:animate-none" />;
  }

  const { incoming, outgoing } = requests.data;

  return (
    <>
      {incoming.length === 0 ? null : (
        <Section title={t("friendship.requests.title")}>
          <ul
            aria-label={t("friendship.requests.title")}
            className="flex flex-col gap-2"
          >
            {incoming.map((request) => (
              <IncomingRow key={request.id} request={request} />
            ))}
          </ul>
        </Section>
      )}
      {outgoing.length === 0 ? null : (
        <Section title={t("friendship.outgoing.title")}>
          <ul
            aria-label={t("friendship.outgoing.title")}
            className="flex flex-col gap-2"
          >
            {outgoing.map((request) => (
              <li key={request.id} className={rowClass}>
                <span className="font-medium">{request.user.username}</span>
                <span className="text-sm text-muted-foreground">
                  {t("friendship.outgoing.pending")}
                </span>
              </li>
            ))}
          </ul>
        </Section>
      )}
    </>
  );
}

function FriendList({
  onRemove,
}: {
  readonly onRemove: (friend: FriendUser) => void;
}): JSX.Element {
  const { t } = useTranslation();
  const friends = useFriends();

  if (friends.isError) {
    return (
      <LoadError
        onRetry={() => {
          void friends.refetch();
        }}
      />
    );
  }

  if (friends.isPending) {
    return (
      <div
        role="status"
        aria-label={t("common.loading")}
        className="flex flex-col gap-2"
      >
        <Skeleton className="h-14 w-full motion-reduce:animate-none" />
        <Skeleton className="h-14 w-full motion-reduce:animate-none" />
      </div>
    );
  }

  if (friends.data.length === 0) {
    return (
      <p className="text-sm text-muted-foreground">
        {t("friendship.list.empty")}
      </p>
    );
  }

  return (
    <ul aria-label={t("friendship.list.title")} className="flex flex-col gap-2">
      {friends.data.map((friend) => (
        <li key={friend.id} className={rowClass}>
          <span className="font-medium">{friend.username}</span>
          <Button
            variant="outline"
            className="min-h-11"
            aria-label={t("friendship.list.removeLabel", {
              name: friend.username,
            })}
            onClick={() => {
              onRemove(friend);
            }}
          >
            {t("friendship.list.remove")}
          </Button>
        </li>
      ))}
    </ul>
  );
}

/** `/friends`: incoming and outgoing requests, and the friends with remove-after-confirm. */
export function FriendsPage(): JSX.Element {
  const { t } = useTranslation();
  useDocumentTitle(t("friendship.title"), t("app.name"));
  const [removing, setRemoving] = useState<FriendUser | null>(null);

  return (
    <div className="flex max-w-2xl flex-col gap-6">
      <h1 className="font-heading text-2xl font-semibold">
        {t("friendship.title")}
      </h1>
      <Requests />
      <Section title={t("friendship.list.title")}>
        <FriendList onRemove={setRemoving} />
      </Section>
      <RemoveFriendDialog
        friend={removing}
        onClose={() => {
          setRemoving(null);
        }}
      />
    </div>
  );
}
