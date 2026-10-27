import type { JSX } from "react";
import { useTranslation } from "react-i18next";
import { toast } from "sonner";

import { Button } from "@/components/ui/button";
import type { AppNotification } from "@/features/notifications/api";
import { messageKeyFor } from "@/features/notifications/message";
import {
  useMarkAllRead,
  useMarkRead,
  useNotifications,
} from "@/features/notifications/queries";
import { cn } from "@/lib/utils";

const SKELETON_ROWS = 3;

interface ItemProps {
  readonly item: AppNotification;
  readonly onOpen: (id: string) => void;
}

function NotificationItem({ item, onOpen }: ItemProps): JSX.Element {
  const { t, i18n } = useTranslation();
  const read = item.read_at !== null;
  const date =
    item.created_at === null
      ? null
      : new Intl.DateTimeFormat(i18n.language, {
          dateStyle: "medium",
          timeStyle: "short",
        }).format(new Date(item.created_at));

  return (
    <li>
      <button
        type="button"
        data-read={read}
        onClick={() => {
          if (!read) {
            onOpen(item.id);
          }
        }}
        className={cn(
          "flex min-h-11 w-full flex-col items-start gap-0.5 rounded-lg border p-3 text-left text-sm focus-visible:outline-2 focus-visible:outline-foreground",
          read ? "bg-background text-muted-foreground" : "bg-muted font-medium",
        )}
      >
        <span className="flex items-center gap-2">
          {read ? null : (
            <span
              aria-hidden="true"
              className="size-2 shrink-0 rounded-full bg-destructive"
            />
          )}
          <span>{t(messageKeyFor(item.type))}</span>
          {read ? null : (
            <span className="sr-only">{t("notifications.unread")}</span>
          )}
        </span>
        {date === null ? null : (
          <span className="text-sm font-normal text-muted-foreground">
            {date}
          </span>
        )}
      </button>
    </li>
  );
}

function LoadError({ onRetry }: { readonly onRetry: () => void }): JSX.Element {
  const { t } = useTranslation();

  return (
    <div role="alert" className="flex flex-col items-start gap-2 text-sm">
      <p>{t("errors.generic")}</p>
      <Button variant="outline" className="min-h-11" onClick={onRetry}>
        {t("common.retry")}
      </Button>
    </div>
  );
}

function ListSkeleton(): JSX.Element {
  return (
    <ul aria-hidden="true" className="flex flex-col gap-2">
      {Array.from({ length: SKELETON_ROWS }, (_row, index) => (
        <li
          key={index}
          className="h-14 animate-pulse rounded-lg bg-muted motion-reduce:animate-none"
        />
      ))}
    </ul>
  );
}

/** `/notifications`: newest first, opening an item marks it read. */
export function NotificationsPage(): JSX.Element {
  const { t } = useTranslation();
  const list = useNotifications();
  const markRead = useMarkRead();
  const markAll = useMarkAllRead();
  const items = list.data?.pages.flatMap((page) => page.data) ?? [];
  const failure = (): void => {
    toast.error(t("errors.generic"));
  };

  return (
    <section className="flex flex-col gap-4">
      <div className="flex flex-wrap items-center justify-between gap-2">
        <h1 className="font-heading text-2xl font-semibold">
          {t("notifications.title")}
        </h1>
        <Button
          variant="outline"
          className="min-h-11"
          disabled={
            markAll.isPending || items.every((item) => item.read_at !== null)
          }
          onClick={() => {
            markAll.mutate(undefined, { onError: failure });
          }}
        >
          {t("notifications.markAllRead")}
        </Button>
      </div>
      {list.isError ? (
        <LoadError
          onRetry={() => {
            void list.refetch();
          }}
        />
      ) : null}
      {list.isPending ? <ListSkeleton /> : null}
      {list.isSuccess && items.length === 0 ? (
        <p className="text-sm text-muted-foreground">
          {t("notifications.empty")}
        </p>
      ) : null}
      {items.length > 0 ? (
        <ul className="flex flex-col gap-2">
          {items.map((item) => (
            <NotificationItem
              key={item.id}
              item={item}
              onOpen={(id) => {
                markRead.mutate(id, { onError: failure });
              }}
            />
          ))}
        </ul>
      ) : null}
      {list.hasNextPage ? (
        <Button
          variant="outline"
          className="min-h-11 self-center"
          disabled={list.isFetchingNextPage}
          onClick={() => {
            void list.fetchNextPage();
          }}
        >
          {t("notifications.loadMore")}
        </Button>
      ) : null}
    </section>
  );
}
