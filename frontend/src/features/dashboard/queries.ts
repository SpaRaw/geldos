import { useQuery, type UseQueryResult } from "@tanstack/react-query";

import {
  fetchCategoryStats,
  fetchDashboardSummary,
  type CategoryStats,
  type DashboardSummary,
} from "@/features/dashboard/api";
import { dashboardKey } from "@/features/ledger/queries";

/** Income, expenses and savings rates of `month` (`YYYY-MM`). Bookings invalidate `dashboardKey`, its prefix. */
export function useDashboardSummary(
  month: string,
): UseQueryResult<DashboardSummary> {
  return useQuery({
    queryKey: [...dashboardKey, month],
    queryFn: async () => fetchDashboardSummary(month),
  });
}

/** Income and expense totals per category for the inclusive day range. Bookings invalidate `dashboardKey`, its prefix. */
export function useCategoryStats(
  from: string,
  to: string,
): UseQueryResult<CategoryStats> {
  return useQuery({
    queryKey: [...dashboardKey, "categories", from, to],
    queryFn: async () => fetchCategoryStats(from, to),
  });
}
