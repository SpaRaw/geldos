import { z } from "zod";

import { ensureCsrfCookie, http } from "@/lib/api/http";

/** Mirrors `RecurringTransactionResource`. `next_on` is null once the rule has ended. */
export const recurringSchema = z.object({
  id: z.number(),
  account_id: z.number(),
  type: z.enum(["expense", "income"]),
  amount_cents: z.number(),
  description: z.string().nullable(),
  category: z.object({ id: z.number(), name: z.string() }),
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

const MAX_PER_PAGE = 100;

export async function fetchRecurring(): Promise<Recurring[]> {
  const response = await http.get<unknown>("/recurring-transactions", {
    params: { per_page: MAX_PER_PAGE },
  });

  return listSchema.parse(response.data).data;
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
