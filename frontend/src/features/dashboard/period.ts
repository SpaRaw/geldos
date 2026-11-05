import { currentMonthKey, shiftMonth } from "@/features/dashboard/month";

export type Period = "month" | "lastMonth" | "year";

export interface DateRange {
  readonly from: string;
  readonly to: string;
}

const berlinDate = new Intl.DateTimeFormat("en-CA", {
  timeZone: "Europe/Berlin",
  year: "numeric",
  month: "2-digit",
  day: "2-digit",
});

function lastDayOf(monthKey: string): string {
  const [year, month] = monthKey.split("-").map(Number);
  // Day 0 of the next month is the last day of this one.
  const day = new Date(Date.UTC(year ?? 0, month ?? 0, 0)).getUTCDate();

  return `${monthKey}-${String(day).padStart(2, "0")}`;
}

/** Inclusive `Y-m-d` range of `period` as the stats API expects it (Europe/Berlin calendar, at most 366 days). */
export function periodRange(period: Period, now: Date): DateRange {
  const today = berlinDate.format(now);

  if (period === "year") {
    return { from: `${today.slice(0, 4)}-01-01`, to: today };
  }
  const key =
    period === "month"
      ? currentMonthKey(now)
      : shiftMonth(currentMonthKey(now), -1);

  return { from: `${key}-01`, to: lastDayOf(key) };
}
