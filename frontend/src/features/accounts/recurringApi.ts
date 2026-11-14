import { z } from "zod";

import type { PaymentFields } from "@/features/ledger/api";
import { ensureCsrfCookie, http } from "@/lib/api/http";

/**
 * Mirrors `RecurringTransactionResource`. `next_on` is null once the rule has ended. A shared rule has no `account_id`;
 * a rule that books pot contributions or payouts has no `category`.
 */
export const recurringSchema = z.object({
  id: z.number(),
  account_id: z.number().nullable(),
  type: z.enum(["expense", "income"]),
  amount_cents: z.number(),
  description: z.string().nullable(),
  category: z.object({ id: z.number(), name: z.string() }).nullable(),
  pot_movement_kind: z.enum(["contribution", "payout"]).nullable(),
  interval: z.enum(["monthly", "yearly"]),
  start_on: z.string(),
  end_on: z.string().nullable(),
  next_on: z.string().nullable(),
  created_at: z.string(),
});

export type Recurring = z.infer<typeof recurringSchema>;
export type RecurrenceInterval = Recurring["interval"];

const listSchema = z.object({ data: z.array(recurringSchema) });
const itemSchema = z.object({ data: recurringSchema });

/** The fields the edit sheet changes (`UpdateRecurringTransactionRequest`). */
export interface RecurringChange {
  readonly amount_cents: number;
  readonly interval: RecurrenceInterval;
  readonly end_on: string | null;
}

/** What quick add sends for a new rule (`CreateRecurringTransactionRequest`). Empty `description` and `end_on` are left out. */
export interface CreateRecurringInput extends PaymentFields {
  readonly account_id: number;
  readonly type: Recurring["type"];
  readonly amount_cents: number;
  readonly description?: string | undefined;
  readonly category_id: number;
  readonly interval: RecurrenceInterval;
  readonly start_on: string;
  readonly end_on?: string | undefined;
}

const MAX_PER_PAGE = 100;

export async function fetchRecurring(): Promise<Recurring[]> {
  const response = await http.get<unknown>("/recurring-transactions", {
    params: { per_page: MAX_PER_PAGE },
  });

  return listSchema.parse(response.data).data;
}

export async function createRecurring(
  input: CreateRecurringInput,
): Promise<Recurring> {
  await ensureCsrfCookie();
  const response = await http.post<unknown>("/recurring-transactions", input);

  return itemSchema.parse(response.data).data;
}

export async function updateRecurring(
  id: number,
  change: RecurringChange,
): Promise<Recurring> {
  await ensureCsrfCookie();
  const response = await http.patch<unknown>(
    `/recurring-transactions/${String(id)}`,
    change,
  );

  return itemSchema.parse(response.data).data;
}

/** Ends the rule. Bookings it already generated stay. */
export async function endRecurring(id: number): Promise<void> {
  await ensureCsrfCookie();
  await http.delete(`/recurring-transactions/${String(id)}`);
}
