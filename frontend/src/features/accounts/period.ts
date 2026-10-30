const PAD = 2;

function ymd(year: number, month: number, day: number): string {
  return [
    String(year),
    String(month).padStart(PAD, "0"),
    String(day).padStart(PAD, "0"),
  ].join("-");
}

/** Local calendar day of `date` as `Y-m-d`. */
export function dayKey(date: Date): string {
  return ymd(date.getFullYear(), date.getMonth() + 1, date.getDate());
}

/** `Y-m-d` moved by `days` (calendar arithmetic in UTC, so no DST drift). */
export function shiftDay(day: string, days: number): string {
  const moved = new Date(`${day}T00:00:00Z`);
  moved.setUTCDate(moved.getUTCDate() + days);

  return ymd(
    moved.getUTCFullYear(),
    moved.getUTCMonth() + 1,
    moved.getUTCDate(),
  );
}

/** First and last day of the month containing `today`, as `Y-m-d`. */
export function currentMonth(today: Date): { from: string; to: string } {
  const year = today.getFullYear();
  const month = today.getMonth() + 1;
  const lastDay = new Date(year, month, 0).getDate();

  return { from: ymd(year, month, 1), to: ymd(year, month, lastDay) };
}

/** True when the period is exactly one calendar month. */
export function isWholeMonth(from: string, to: string): boolean {
  const first = new Date(`${from}T00:00:00Z`);
  const last = new Date(first);
  last.setUTCMonth(last.getUTCMonth() + 1, 0);

  return (
    from.endsWith("-01") &&
    to === ymd(last.getUTCFullYear(), last.getUTCMonth() + 1, last.getUTCDate())
  );
}
