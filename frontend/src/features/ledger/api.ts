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

/** Mirrors `TransactionRules::forTransfer`. */
export interface CreateTransferInput {
  readonly from_account_id: number;
  readonly to_account_id: number;
  readonly amount_cents: number;
  readonly booked_on: string;
  readonly description?: string | undefined;
}

/** What the quick-add form produces: a booking on one account or a transfer between two. */
export type BookingInput =
  | { readonly kind: "transaction"; readonly input: CreateTransactionInput }
  | { readonly kind: "transfer"; readonly input: CreateTransferInput };

async function createTransaction(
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

async function createTransfer(
  input: CreateTransferInput,
): Promise<Transaction> {
  await ensureCsrfCookie();
  const response = await http.post<unknown>("/transfers", input);

  return itemSchema.parse(response.data).data;
}

export async function book(booking: BookingInput): Promise<Transaction> {
  return booking.kind === "transfer"
    ? createTransfer(booking.input)
    : createTransaction(booking.input);
}
