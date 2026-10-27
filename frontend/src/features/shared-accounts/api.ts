import { z } from "zod";

import { http } from "@/lib/api/http";

const memberSchema = z.object({
  id: z.number(),
  username: z.string(),
});

export const sharedAccountSchema = z.object({
  id: z.number(),
  name: z.string(),
  settlement_mode: z.string(),
  members: z.array(memberSchema),
});

export type SharedAccount = z.infer<typeof sharedAccountSchema>;
export type Member = z.infer<typeof memberSchema>;

const listSchema = z.object({ data: z.array(sharedAccountSchema) });
const oneSchema = z.object({ data: sharedAccountSchema });
const friendsSchema = z.object({ data: z.array(memberSchema) });

export interface CreateSharedAccountInput {
  readonly name: string;
  readonly member_ids: readonly number[];
}

const MAX_PAGE_SIZE = 100;

export async function listSharedAccounts(): Promise<readonly SharedAccount[]> {
  const response = await http.get<unknown>("/shared-accounts", {
    params: { per_page: MAX_PAGE_SIZE },
  });

  return listSchema.parse(response.data).data;
}

export async function fetchSharedAccount(id: number): Promise<SharedAccount> {
  const response = await http.get<unknown>(`/shared-accounts/${String(id)}`);

  return oneSchema.parse(response.data).data;
}

export async function createSharedAccount(
  input: CreateSharedAccountInput,
): Promise<SharedAccount> {
  const response = await http.post<unknown>("/shared-accounts", input);

  return oneSchema.parse(response.data).data;
}

/** The user's friends: the only people who can be invited to a shared account. */
export async function listInvitableFriends(): Promise<readonly Member[]> {
  const response = await http.get<unknown>("/friends", {
    params: { per_page: MAX_PAGE_SIZE },
  });

  return friendsSchema.parse(response.data).data;
}
