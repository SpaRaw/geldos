import { useQuery, type UseQueryResult } from "@tanstack/react-query";

import {
  fetchDashboardSummary,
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
