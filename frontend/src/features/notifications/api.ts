import { z } from "zod";

import { http } from "@/lib/api/http";

const notificationSchema = z.object({
  id: z.string(),
  type: z.string().nullable(),
  data: z.unknown(),
  read_at: z.string().nullable(),
  created_at: z.string().nullable(),
});

const pageSchema = z.object({
  data: z.array(notificationSchema),
  meta: z.object({ next_cursor: z.string().nullable() }),
});

const countSchema = z.object({ count: z.number() });

export type AppNotification = z.infer<typeof notificationSchema>;
export type NotificationPage = z.infer<typeof pageSchema>;

export async function fetchNotifications(
  cursor: string | null,
): Promise<NotificationPage> {
  const response = await http.get<unknown>("/notifications", {
    params: cursor === null ? {} : { cursor },
  });

  return pageSchema.parse(response.data);
}

export async function fetchUnreadCount(): Promise<number> {
  const response = await http.get<unknown>("/notifications/unread-count");

  return countSchema.parse(response.data).count;
}

export async function markNotificationRead(id: string): Promise<void> {
  await http.post(`/notifications/${id}/read`);
}

export async function markAllNotificationsRead(): Promise<void> {
  await http.post("/notifications/read-all");
}
