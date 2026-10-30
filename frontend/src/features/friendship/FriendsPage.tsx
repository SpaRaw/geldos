import { Ellipsis } from "lucide-react";
import type { JSX } from "react";
import { useState } from "react";
import { useTranslation } from "react-i18next";
import { Link } from "react-router";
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

const rowClass = "rule-fade flex min-h-14 items-center gap-3 py-2.5";
const primaryOutline =
  "min-h-11 border-primary bg-transparent text-primary hover:bg-primary/10 active:bg-primary/20";

function Avatar({ name }: { readonly name: string }): JSX.Element {
  return (
    <span
      aria-hidden="true"
      className="grid size-[38px] flex-none place-items-center rounded-full bg-muted font-medium uppercase"
    >
      {name.slice(0, 1)}
    </span>
  );
}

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
      <h2 className="font-heading text-sm font-medium text-muted-foreground">
        {title}
      </h2>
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
    <li className={`${rowClass} flex-wrap sm:flex-nowrap`}>
      <Avatar name={name} />
      <span className="flex min-w-32 flex-1 flex-col">
        <span className="font-medium">{name}</span>
        <span className="text-sm text-muted-foreground">
          {t("friendship.requests.viaLink")}
        </span>
      </span>
      <span className="flex w-full justify-end gap-2 sm:w-auto">
        <Button
          variant="ghost"
          className="min-h-11 text-muted-foreground"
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
        <Button
          variant="outline"
          className={primaryOutline}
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
    return (
      <div role="status" aria-label={t("common.loading")}>
        <Skeleton className="h-14 w-full motion-reduce:animate-none" />
      </div>
    );
  }

  const { incoming, outgoing } = requests.data;

  return (
    <>
      {incoming.length === 0 ? null : (
        <Section title={t("friendship.requests.title")}>
          <ul
            aria-label={t("friendship.requests.title")}
            className="flex flex-col"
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
            className="flex flex-col"
          >
            {outgoing.map((request) => (
              <li key={request.id} className={rowClass}>
                <Avatar name={request.user.username} />
                <span className="flex min-w-0 flex-1 flex-col">
                  <span className="font-medium">{request.user.username}</span>
                  <span className="text-sm text-muted-foreground">
                    {t("friendship.outgoing.pending")}
                  </span>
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
    <ul aria-label={t("friendship.list.title")} className="flex flex-col">
      {friends.data.map((friend) => (
        <li key={friend.id} className={rowClass}>
          <Avatar name={friend.username} />
          <span className="min-w-0 flex-1 font-medium">{friend.username}</span>
          <Button
            variant="ghost"
            size="icon"
            className="size-11 text-muted-foreground"
            aria-label={t("friendship.list.removeLabel", {
              name: friend.username,
            })}
            onClick={() => {
              onRemove(friend);
            }}
          >
            <Ellipsis aria-hidden="true" />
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
      <Button
        asChild
        variant="outline"
        className="min-h-11 self-start border-primary bg-transparent text-primary hover:bg-primary/10 active:bg-primary/20"
      >
        <Link to="/friends/add">{t("friendship.add.open")}</Link>
      </Button>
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
