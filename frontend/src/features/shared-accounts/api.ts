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

const balancesSchema = z.object({
  members: z.array(z.object({ user_id: z.number(), net_cents: z.number() })),
  debts: z.array(
    z.object({
      from_user_id: z.number(),
      to_user_id: z.number(),
      cents: z.number(),
    }),
  ),
});

export type Balances = z.infer<typeof balancesSchema>;

export async function fetchBalances(id: number): Promise<Balances> {
  const response = await http.get<unknown>(
    `/shared-accounts/${String(id)}/balances`,
  );

  return balancesSchema.parse(response.data);
}

const sharedTransactionSchema = z.object({
  id: z.number(),
  amount_cents: z.number(),
  booked_on: z.string(),
  description: z.string().nullable(),
  paid_by: z.number(),
  split: z.object({
    shares: z.array(z.object({ user_id: z.number(), share_cents: z.number() })),
  }),
});

const transactionPageSchema = z.object({
  data: z.array(sharedTransactionSchema),
  meta: z.object({ current_page: z.number(), last_page: z.number() }),
});

export type SharedTransaction = z.infer<typeof sharedTransactionSchema>;
export type SharedTransactionPage = z.infer<typeof transactionPageSchema>;

export async function fetchSharedTransactions(
  id: number,
  page: number,
): Promise<SharedTransactionPage> {
  const response = await http.get<unknown>(
    `/shared-accounts/${String(id)}/transactions`,
    { params: { page } },
  );

  return transactionPageSchema.parse(response.data);
}
