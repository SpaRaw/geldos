import { z } from "zod";

import {
  groupCardSchema,
  memberSchema,
} from "@/features/shared-accounts/membersApi";
import { http } from "@/lib/api/http";

export const sharedAccountSchema = z.object({
  id: z.number(),
  name: z.string(),
  settlement_mode: z.string(),
  has_bank_account: z.boolean(),
  /** Balance of the group's bank account in cents; 0 without one. */
  bank_balance_cents: z.number(),
  members: z.array(memberSchema),
  /** Card endings of the group's bank account (GEM-24), ordered by digits; empty without a bank account. */
  cards: z.array(groupCardSchema).default([]),
});

export type SharedAccount = z.infer<typeof sharedAccountSchema>;

const listSchema = z.object({ data: z.array(sharedAccountSchema) });
const oneSchema = z.object({ data: sharedAccountSchema });

export interface CreateSharedAccountInput {
  readonly name: string;
  readonly has_bank_account: boolean;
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
  readonly has_bank_account: boolean;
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

export interface GroupCardInput {
  readonly digits: string;
  readonly holder_id: number;
}

/** Replaces the whole set of group cards; `[]` clears it. */
export async function replaceGroupCards(
  id: number,
  cards: readonly GroupCardInput[],
): Promise<SharedAccount> {
  const response = await http.put<unknown>(
    `/shared-accounts/${String(id)}/cards`,
    { cards },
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

export async function leaveSharedAccount(id: number): Promise<void> {
  await http.delete(`/shared-accounts/${String(id)}/membership`);
}
