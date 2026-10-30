import { BellIcon } from "@phosphor-icons/react";
import { useState, type JSX } from "react";
import { useTranslation } from "react-i18next";

import { BottomSheet } from "@/components/BottomSheet";
import { buttonVariants } from "@/components/ui/button";
import { Dialog, DialogTrigger } from "@/components/ui/dialog";
import { NotificationList } from "@/features/notifications/NotificationList";
import { useUnreadCount } from "@/features/notifications/queries";
import { cn } from "@/lib/utils";

const MAX_SHOWN = 99;

/** Header bell with the unread count as a badge. It opens the notification list as a bottom sheet. */
export function NotificationBell(): JSX.Element {
  const { t } = useTranslation();
  const { data } = useUnreadCount();
  const [open, setOpen] = useState(false);
  const count = data ?? 0;
  const label =
    count > 0
      ? t("notifications.bellUnread", { count })
      : t("notifications.title");

  return (
    <Dialog open={open} onOpenChange={setOpen}>
      <DialogTrigger asChild>
        <button
          type="button"
          aria-label={label}
          className={cn(
            buttonVariants({ variant: "ghost" }),
            "relative min-h-11 min-w-11",
          )}
        >
          <BellIcon aria-hidden="true" />
          {count > 0 ? (
            <span
              aria-hidden="true"
              className="absolute top-1 right-0.5 flex min-h-5 min-w-5 items-center justify-center rounded-full bg-destructive px-1 text-sm leading-none font-medium text-background"
            >
              {count > MAX_SHOWN ? `${String(MAX_SHOWN)}+` : count}
            </span>
          ) : null}
        </button>
      </DialogTrigger>
      <BottomSheet title={t("notifications.title")}>
        <NotificationList
          onNavigate={() => {
            setOpen(false);
          }}
        />
      </BottomSheet>
    </Dialog>
  );
}
