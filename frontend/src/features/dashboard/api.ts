import { z } from "zod";

import { http } from "@/lib/api/http";

/** Mirrors `DashboardSummaryResource` (DAS-01). Every amount is integer cents in the own-share view. */
export const dashboardSummarySchema = z.object({
  income_cents: z.int(),
  expense_cents: z.int(),
  savings_rates_cents: z.int(),
  net_contributions_cents: z.int(),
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

const categoryRowSchema = z.object({
  category: z.object({ id: z.int(), name: z.string() }),
  cents: z.int(),
});

/** Mirrors `CategoryStatsResource` (DAS-03): rows are already sorted by amount, descending. */
export const categoryStatsSchema = z.object({
  income: z.array(categoryRowSchema),
  expense: z.array(categoryRowSchema),
});

export type CategoryStats = z.infer<typeof categoryStatsSchema>;
export type CategoryRow = z.infer<typeof categoryRowSchema>;

const statsItemSchema = z.object({ data: categoryStatsSchema });

/** `from` and `to` are inclusive `Y-m-d` days, at most 366 days apart. */
export async function fetchCategoryStats(
  from: string,
  to: string,
): Promise<CategoryStats> {
  const response = await http.get<unknown>("/stats/categories", {
    params: { from, to },
  });

  return statsItemSchema.parse(response.data).data;
}
