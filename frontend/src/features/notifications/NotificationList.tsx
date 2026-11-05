import {
  BellIcon,
  CalculatorIcon,
  CoinsIcon,
  ReceiptIcon,
  UserPlusIcon,
  UsersThreeIcon,
  type Icon,
} from "@phosphor-icons/react";
import type { JSX } from "react";
import { useTranslation } from "react-i18next";
import { useNavigate } from "react-router";
import { toast } from "sonner";

import { Button } from "@/components/ui/button";
import type { AppNotification } from "@/features/notifications/api";
import { messageKeyFor } from "@/features/notifications/message";
import {
  useMarkAllRead,
  useMarkRead,
  useNotifications,
} from "@/features/notifications/queries";
import { targetFor } from "@/features/notifications/target";
import { cn } from "@/lib/utils";

const SKELETON_ROWS = 3;

/** Icon per stored notification type; unknown types get the bell. */
const typeIcons: Readonly<Record<string, Icon>> = {
  friend_request: UserPlusIcon,
  shared_account_invite: UsersThreeIcon,
  transaction_added: ReceiptIcon,
  transaction_open: ReceiptIcon,
  transaction_claimed: ReceiptIcon,
  claim_released: ReceiptIcon,
  settlement_calculated: CalculatorIcon,
  payment_marked_paid: CoinsIcon,
  payment_confirmed: CoinsIcon,
};

function TypeIcon({ type }: { readonly type: string | null }): JSX.Element {
  const TypeIconComponent =
    type !== null && Object.hasOwn(typeIcons, type)
      ? (typeIcons[type] ?? BellIcon)
      : BellIcon;

  return <TypeIconComponent aria-hidden="true" />;
}

interface ItemProps {
  readonly item: AppNotification;
  readonly onOpen: (item: AppNotification) => void;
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
          onOpen(item);
        }}
        className="flex min-h-14 w-full items-center gap-3 py-2.5 text-left text-sm rule-fade hover:bg-foreground/5 focus-visible:outline-2 focus-visible:outline-primary"
      >
        <span
          aria-hidden="true"
          className={cn(
            "flex size-9 shrink-0 items-center justify-center rounded-full border bg-card text-lg text-brand-300",
            read ? "border-ink-800" : "border-brand-700",
          )}
        >
          <TypeIcon type={item.type} />
        </span>
        <span className="flex min-w-0 flex-1 flex-col gap-0.5">
          <span>{t(messageKeyFor(item.type))}</span>
          {date === null ? null : (
            <span className="text-xs font-normal text-muted-foreground">
              {date}
            </span>
          )}
        </span>
        {read ? null : (
          <>
            <span
              aria-hidden="true"
              className="size-2 shrink-0 rounded-full bg-primary"
            />
            <span className="sr-only">{t("notifications.unread")}</span>
          </>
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

interface ListProps {
  /** Called when a tap leads to another screen, so the host can close the sheet. */
  readonly onNavigate: () => void;
}

/** Notifications newest first. A tap marks the row read, closes the sheet and opens its target. */
export function NotificationList({ onNavigate }: ListProps): JSX.Element {
  const { t } = useTranslation();
  const navigate = useNavigate();
  const list = useNotifications();
  const markRead = useMarkRead();
  const markAll = useMarkAllRead();
  const items = list.data?.pages.flatMap((page) => page.data) ?? [];
  const failure = (): void => {
    toast.error(t("errors.generic"));
  };
  const open = (item: AppNotification): void => {
    if (item.read_at === null) {
      markRead.mutate(item.id, { onError: failure });
    }
    const target = targetFor(item.type, item.data);
    if (target !== null) {
      onNavigate();
      void navigate(target);
    }
  };

  return (
    <div className="flex flex-col gap-4">
      <div className="flex flex-wrap items-center justify-end gap-2">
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
            <NotificationItem key={item.id} item={item} onOpen={open} />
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
    </div>
  );
}
