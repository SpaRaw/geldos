import { z } from "zod";

import { http } from "@/lib/api/http";

/** Mirrors `DashboardSummaryResource` (DAS-01). Every amount is integer cents in the own-share view. */
export const dashboardSummarySchema = z.object({
  income_cents: z.int(),
  expense_cents: z.int(),
  savings_rates_cents: z.int(),
  free_cents: z.int(),
});

export type DashboardSummary = z.infer<typeof dashboardSummarySchema>;

const itemSchema = z.object({ data: dashboardSummarySchema });

/** `month` is `YYYY-MM`. */
export async function fetchDashboardSummary(
  month: string,
): Promise<DashboardSummary> {
  const response = await http.get<unknown>("/dashboard", {
    params: { month },
  });

  return itemSchema.parse(response.data).data;
}
