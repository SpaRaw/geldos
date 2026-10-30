import { z } from "zod";

const paramsSchema = z.object({ shared_account_id: z.number().int() });

/**
 * Screen a notification leads to, or `null` when it has none (the tap then only marks it read).
 * `data` is the stored params object. Types that carry a shared account id lead to that group.
 */
export function targetFor(type: string | null, data: unknown): string | null {
  if (type === "friend_request") {
    return "/friends";
  }

  const parsed = paramsSchema.safeParse(data);

  return parsed.success
    ? `/shared/${String(parsed.data.shared_account_id)}`
    : null;
}
