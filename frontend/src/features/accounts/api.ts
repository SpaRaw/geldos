import { z } from "zod";

import { ensureCsrfCookie, http } from "@/lib/api/http";

/** Mirrors `AccountResource`. */
export const accountSchema = z.object({
  id: z.number(),
  name: z.string(),
  type: z.string(),
  is_main: z.boolean(),
  opening_balance_cents: z.number(),
  balance_cents: z.number(),
  archived_at: z.string().nullable(),
  card_digits: z.array(z.string()),
});

export type Account = z.infer<typeof accountSchema>;

const listSchema = z.object({ data: z.array(accountSchema) });
const itemSchema = z.object({ data: accountSchema });

/** `opening_balance_cents` is left out when it is 0. */
export interface CreateAccountInput {
  readonly name: string;
  readonly opening_balance_cents?: number;
}

/** Active accounts, plus archived ones with `includeArchived`. */
export async function fetchAccounts(
  includeArchived: boolean,
): Promise<Account[]> {
  const response = await http.get<unknown>("/accounts", {
    params: includeArchived ? { archived: 1 } : {},
  });

  return listSchema.parse(response.data).data;
}

export async function createAccount(
  input: CreateAccountInput,
): Promise<Account> {
  await ensureCsrfCookie();
  const response = await http.post<unknown>("/accounts", input);

  return itemSchema.parse(response.data).data;
}

export async function renameAccount(
  id: number,
  name: string,
): Promise<Account> {
  await ensureCsrfCookie();
  const response = await http.patch<unknown>(`/accounts/${String(id)}`, {
    name,
  });

  return itemSchema.parse(response.data).data;
}

/** Replaces the whole list of card endings of an account. */
export async function replaceCardDigits(
  id: number,
  cardDigits: readonly string[],
): Promise<Account> {
  await ensureCsrfCookie();
  const response = await http.put<unknown>(
    `/accounts/${String(id)}/card-digits`,
    { card_digits: cardDigits },
  );

  return itemSchema.parse(response.data).data;
}

export async function archiveAccount(id: number): Promise<Account> {
  await ensureCsrfCookie();
  const response = await http.post<unknown>(`/accounts/${String(id)}/archive`);

  return itemSchema.parse(response.data).data;
}

export async function unarchiveAccount(id: number): Promise<Account> {
  await ensureCsrfCookie();
  const response = await http.post<unknown>(
    `/accounts/${String(id)}/unarchive`,
  );

  return itemSchema.parse(response.data).data;
}
