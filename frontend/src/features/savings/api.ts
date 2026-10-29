import { z } from "zod";

import { ensureCsrfCookie, http } from "@/lib/api/http";

/** Mirrors `SavingsGoalResource`. `progress_bp` is basis points (10000 = reached). */
export const savingsGoalSchema = z.object({
  id: z.number(),
  account_id: z.number(),
  name: z.string(),
  target_cents: z.number(),
  monthly_rate_cents: z.number(),
  ends_on: z.string(),
  current_cents: z.number(),
  progress_bp: z.number(),
});

export type SavingsGoal = z.infer<typeof savingsGoalSchema>;

const listSchema = z.object({ data: z.array(savingsGoalSchema) });
const itemSchema = z.object({ data: savingsGoalSchema });

/** Mirrors `CreateSavingsGoalRequest`. */
export interface SavingsGoalInput {
  readonly account_id: number;
  readonly name: string;
  readonly target_cents: number;
  readonly monthly_rate_cents: number;
  readonly ends_on: string;
}

const MAX_PER_PAGE = 100;

export async function fetchSavingsGoals(): Promise<SavingsGoal[]> {
  const response = await http.get<unknown>("/savings-goals", {
    params: { per_page: MAX_PER_PAGE },
  });

  return listSchema.parse(response.data).data;
}

export async function createSavingsGoal(
  input: SavingsGoalInput,
): Promise<SavingsGoal> {
  await ensureCsrfCookie();
  const response = await http.post<unknown>("/savings-goals", input);

  return itemSchema.parse(response.data).data;
}

export async function updateSavingsGoal(
  id: number,
  input: SavingsGoalInput,
): Promise<SavingsGoal> {
  await ensureCsrfCookie();
  const response = await http.patch<unknown>(
    `/savings-goals/${String(id)}`,
    input,
  );

  return itemSchema.parse(response.data).data;
}

export async function deleteSavingsGoal(id: number): Promise<void> {
  await ensureCsrfCookie();
  await http.delete(`/savings-goals/${String(id)}`);
}
