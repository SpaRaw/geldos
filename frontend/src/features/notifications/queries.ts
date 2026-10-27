import {
  useInfiniteQuery,
  useMutation,
  useQuery,
  useQueryClient,
  type InfiniteData,
  type QueryClient,
  type UseInfiniteQueryResult,
  type UseMutationResult,
  type UseQueryResult,
} from "@tanstack/react-query";

import {
  fetchNotifications,
  fetchUnreadCount,
  markAllNotificationsRead,
  markNotificationRead,
  type NotificationPage,
} from "@/features/notifications/api";

export const unreadCountKey = ["notifications", "unread-count"] as const;
export const notificationsKey = ["notifications", "list"] as const;

const POLL_MS = 60_000;

type Cache = InfiniteData<NotificationPage, string | null>;

export function useUnreadCount(): UseQueryResult<number> {
  return useQuery({
    queryKey: unreadCountKey,
    queryFn: fetchUnreadCount,
    refetchInterval: POLL_MS,
    refetchOnWindowFocus: true,
  });
}

export function useNotifications(): UseInfiniteQueryResult<Cache> {
  return useInfiniteQuery<
    NotificationPage,
    Error,
    Cache,
    typeof notificationsKey,
    string | null
  >({
    queryKey: notificationsKey,
    queryFn: async ({ pageParam }) => fetchNotifications(pageParam),
    initialPageParam: null,
    getNextPageParam: (last) => last.meta.next_cursor,
  });
}

function patchRead(
  queryClient: QueryClient,
  shouldMark: (id: string) => boolean,
): void {
  const readAt = new Date().toISOString();
  queryClient.setQueryData<Cache>(notificationsKey, (cache) =>
    cache === undefined
      ? cache
      : {
          ...cache,
          pages: cache.pages.map((page) => ({
            ...page,
            data: page.data.map((item) =>
              item.read_at === null && shouldMark(item.id)
                ? { ...item, read_at: readAt }
                : item,
            ),
          })),
        },
  );
}

export function useMarkRead(): UseMutationResult<void, Error, string> {
  const queryClient = useQueryClient();

  return useMutation({
    mutationFn: markNotificationRead,
    onSuccess: async (_none, id) => {
      patchRead(queryClient, (candidate) => candidate === id);
      await queryClient.invalidateQueries({ queryKey: unreadCountKey });
    },
  });
}

export function useMarkAllRead(): UseMutationResult<void, Error, void> {
  const queryClient = useQueryClient();

  return useMutation({
    mutationFn: markAllNotificationsRead,
    onSuccess: async () => {
      patchRead(queryClient, () => true);
      await queryClient.invalidateQueries({ queryKey: unreadCountKey });
    },
  });
}
