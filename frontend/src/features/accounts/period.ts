const PAD = 2;

function ymd(year: number, month: number, day: number): string {
  return [
    String(year),
    String(month).padStart(PAD, "0"),
    String(day).padStart(PAD, "0"),
  ].join("-");
}

/** First and last day of the month containing `today`, as `Y-m-d`. */
export function currentMonth(today: Date): { from: string; to: string } {
  const year = today.getFullYear();
  const month = today.getMonth() + 1;
  const lastDay = new Date(year, month, 0).getDate();

  return { from: ymd(year, month, 1), to: ymd(year, month, lastDay) };
}
