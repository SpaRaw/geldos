import { z } from "zod";

import { http } from "@/lib/api/http";

const memberSchema = z.object({
  id: z.number(),
  username: z.string(),
  /** Only present on the signed-in user's own membership. */
  target_account_id: z.number().nullable().optional(),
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

export interface UpdateSharedAccountInput {
  readonly name: string;
  readonly settlement_mode: "manual" | "automatic";
}

export async function updateSharedAccount(
  id: number,
  input: UpdateSharedAccountInput,
): Promise<SharedAccount> {
  const response = await http.patch<unknown>(
    `/shared-accounts/${String(id)}`,
    input,
  );

  return oneSchema.parse(response.data).data;
}

export async function inviteSharedAccountMember(
  id: number,
  userId: number,
): Promise<SharedAccount> {
  const response = await http.post<unknown>(
    `/shared-accounts/${String(id)}/members`,
    { user_id: userId },
  );

  return oneSchema.parse(response.data).data;
}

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

export async function leaveSharedAccount(id: number): Promise<void> {
  await http.delete(`/shared-accounts/${String(id)}/membership`);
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

const openPaymentSchema = z.object({
  id: z.number(),
  from_user_id: z.number(),
  to_user_id: z.number(),
});

export type OpenSettlementPayment = z.infer<typeof openPaymentSchema>;

/** Unconfirmed settlement payments. A new settlement needs all of them confirmed, so one page holds them all. */
export async function listOpenSettlementPayments(
  id: number,
): Promise<readonly OpenSettlementPayment[]> {
  const response = await http.get<unknown>(
    `/shared-accounts/${String(id)}/settlement-payments`,
    { params: { per_page: MAX_PAGE_SIZE } },
  );

  return z.object({ data: z.array(openPaymentSchema) }).parse(response.data)
    .data;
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
