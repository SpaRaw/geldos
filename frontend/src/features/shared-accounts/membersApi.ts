import { z } from "zod";

import { http } from "@/lib/api/http";

export const memberSchema = z.object({
  id: z.number(),
  username: z.string(),
  /** Only present on the signed-in user's own membership. */
  target_account_id: z.number().nullable().optional(),
});

export const groupCardSchema = z.object({
  id: z.number(),
  digits: z.string(),
  holder: z.object({ id: z.number(), name: z.string() }),
});

export type GroupCard = z.infer<typeof groupCardSchema>;
export type Member = z.infer<typeof memberSchema>;

const MAX_PAGE_SIZE = 100;

/** `null` resets the target to the main account. */
export async function setTargetAccount(
  id: number,
  targetAccountId: number | null,
): Promise<Member> {
  const response = await http.patch<unknown>(
    `/shared-accounts/${String(id)}/membership`,
    { target_account_id: targetAccountId },
  );

  return z.object({ data: memberSchema }).parse(response.data).data;
}

/** The user's friends: the only people who can be invited to a shared account. */
export async function listInvitableFriends(): Promise<readonly Member[]> {
  const response = await http.get<unknown>("/friends", {
    params: { per_page: MAX_PAGE_SIZE },
  });

  return z.object({ data: z.array(memberSchema) }).parse(response.data).data;
}
