import { z } from "zod";

import { ensureCsrfCookie, http } from "@/lib/api/http";

export type TransactionType = "expense" | "income";

/** Mirrors `TransactionResource` (the fields the quick-add flow needs). */
export const transactionSchema = z.object({
  id: z.number(),
});

export type Transaction = z.infer<typeof transactionSchema>;

const itemSchema = z.object({ data: transactionSchema });

/** `description` is left out when empty. Mirrors `TransactionRules::forCreate`. */
export interface CreateTransactionInput {
  readonly account_id: number;
  readonly type: TransactionType;
  readonly amount_cents: number;
  readonly booked_on: string;
  readonly description?: string | undefined;
  readonly category_id: number;
}

export async function createTransaction(
  input: CreateTransactionInput,
): Promise<Transaction> {
  const { account_id: accountId, ...body } = input;
  await ensureCsrfCookie();
  const response = await http.post<unknown>(
    `/accounts/${String(accountId)}/transactions`,
    body,
  );

  return itemSchema.parse(response.data).data;
}
