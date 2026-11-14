import { z } from "zod";

import { ensureCsrfCookie, http } from "@/lib/api/http";

export type TransactionType = "expense" | "income";

/** TRA-06: mirrors `App\Domain\Ledger\PaymentMethod`. */
export type PaymentMethod = "cash" | "transfer" | "card";

/** `card_digits` goes with the method `card` only. */
export interface PaymentFields {
  readonly payment_method: PaymentMethod;
  readonly card_digits?: string | undefined;
}

/** Mirrors `TransactionResource` (the fields the quick-add flow needs). */
export const transactionSchema = z.object({
  id: z.number(),
});

export type Transaction = z.infer<typeof transactionSchema>;

const itemSchema = z.object({ data: transactionSchema });

/** `description` is left out when empty. Mirrors `TransactionRules::forCreate`. */
export interface CreateTransactionInput extends PaymentFields {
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

/** The fields every change sends. `description: null` clears it. */
interface UpdateFields {
  readonly amount_cents: number;
  readonly booked_on: string;
  readonly description: string | null;
}

/** Sent only when the user changed the payment: a card that left the account would be rejected. */
export interface UpdatePayment {
  readonly payment_method?: PaymentMethod | undefined;
  readonly card_digits?: string | undefined;
}

/** Mirrors `TransactionRules::forUpdate` for an income or expense. */
export interface UpdateTransactionFields extends UpdateFields, UpdatePayment {
  readonly type: TransactionType;
  readonly category_id: number;
}

/** A transfer keeps its type and has no category: `forUpdate` rejects both fields. */
export type UpdateTransferFields = UpdateFields;

export interface TransactionChange {
  readonly id: number;
  readonly fields: UpdateTransactionFields | UpdateTransferFields;
}

export async function updateTransaction(
  change: TransactionChange,
): Promise<Transaction> {
  await ensureCsrfCookie();
  const response = await http.patch<unknown>(
    `/transactions/${String(change.id)}`,
    change.fields,
  );

  return itemSchema.parse(response.data).data;
}

export async function deleteTransaction(id: number): Promise<void> {
  await ensureCsrfCookie();
  await http.delete(`/transactions/${String(id)}`);
}
