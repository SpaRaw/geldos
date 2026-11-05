import { isAxiosError } from "axios";
import { useMemo, useState, type JSX } from "react";
import { useTranslation } from "react-i18next";
import { z } from "zod";

import { Button } from "@/components/ui/button";
import { Skeleton } from "@/components/ui/skeleton";
import type { CategoryRow } from "@/features/dashboard/api";
import {
  periodRange,
  type DateRange,
  type Period,
} from "@/features/dashboard/period";
import { useCategoryStats } from "@/features/dashboard/queries";
import { OptionGroup } from "@/features/ledger/OptionGroup";
import { toSupportedLanguage, type SupportedLanguage } from "@/i18n";
import { formatCents } from "@/lib/money";

type Kind = "expense" | "income";

const FULL_PERCENT = 100;
const UNPROCESSABLE = 422;
const SKELETON_ROWS = 4;
const PERIODS: readonly Period[] = ["month", "lastMonth", "year"];
const KINDS: readonly Kind[] = ["expense", "income"];

const messageSchema = z.object({ message: z.string().min(1) });

/** The server text of a rejected period (422), else `null`: other failures get the generic copy. */
function rejectionMessage(error: unknown): string | null {
  if (!isAxiosError(error) || error.response?.status !== UNPROCESSABLE) {
    return null;
  }
  const body = messageSchema.safeParse(error.response.data);

  return body.success ? body.data.message : null;
}

/** Sign instead of color alone: income `+`, expense `−`. */
function signed(kind: Kind, cents: number, lang: SupportedLanguage): string {
  return `${kind === "income" ? "+" : "−"}${formatCents(cents, lang)}`;
}

function widthOf(cents: number, largest: number): string {
  const percent =
    largest > 0 ? Math.round((cents * FULL_PERCENT) / largest) : 0;

  return `${String(percent)}%`;
}

function Bars({
  kind,
  rows,
}: {
  readonly kind: Kind;
  readonly rows: readonly CategoryRow[];
}): JSX.Element {
  const { t, i18n } = useTranslation();
  const lang = toSupportedLanguage(i18n.resolvedLanguage);
  const largest = Math.max(...rows.map((row) => row.cents));

  return (
    <ul
      aria-label={t(`dashboard.categories.${kind}`)}
      className="flex flex-col gap-3"
    >
      {rows.map((row) => (
        <li key={row.category.id} className="flex flex-col gap-1.5">
          <div className="flex items-baseline justify-between gap-3">
            <span className="min-w-0 truncate text-sm font-medium">
              {row.category.name}
            </span>
            <span
              className={`shrink-0 text-sm tabular-nums ${kind === "income" ? "text-brand-300" : "text-foreground"}`}
            >
              {signed(kind, row.cents, lang)}
            </span>
          </div>
          <div
            aria-hidden
            className="h-1.5 w-full overflow-hidden rounded-full bg-ink-800"
          >
            <div
              data-testid="bar-fill"
              className={`h-full rounded-full ${kind === "income" ? "bg-brand-500" : "bg-ink-400"}`}
              style={{ width: widthOf(row.cents, largest) }}
            />
          </div>
        </li>
      ))}
    </ul>
  );
}

/** Same numbers as the bars for screen readers (DAS-03). */
function DataTable({
  kind,
  rows,
}: {
  readonly kind: Kind;
  readonly rows: readonly CategoryRow[];
}): JSX.Element {
  const { t, i18n } = useTranslation();
  const lang = toSupportedLanguage(i18n.resolvedLanguage);

  return (
    <table className="sr-only">
      <caption>
        {t(
          kind === "income"
            ? "dashboard.categories.tableIncome"
            : "dashboard.categories.tableExpense",
        )}
      </caption>
      <thead>
        <tr>
          <th scope="col">{t("dashboard.categories.category")}</th>
          <th scope="col">{t("dashboard.categories.amount")}</th>
        </tr>
      </thead>
      <tbody>
        {rows.map((row) => (
          <tr key={row.category.id}>
            <td>{row.category.name}</td>
            <td>{signed(kind, row.cents, lang)}</td>
          </tr>
        ))}
      </tbody>
    </table>
  );
}

function ChartSkeleton(): JSX.Element {
  const { t } = useTranslation();

  return (
    <div
      role="status"
      aria-label={t("dashboard.categories.loading")}
      className="flex flex-col gap-3"
    >
      <span className="sr-only">{t("dashboard.categories.loading")}</span>
      {Array.from({ length: SKELETON_ROWS }, (_, index) => (
        <div key={index} className="flex flex-col gap-1.5">
          <Skeleton className="h-5 w-full motion-reduce:animate-none" />
          <Skeleton className="h-1.5 w-full motion-reduce:animate-none" />
        </div>
      ))}
    </div>
  );
}

function ChartBody({
  kind,
  range,
}: {
  readonly kind: Kind;
  readonly range: DateRange;
}): JSX.Element {
  const { t } = useTranslation();
  const stats = useCategoryStats(range.from, range.to);

  if (stats.isPending) {
    return <ChartSkeleton />;
  }
  if (stats.isError) {
    return (
      <div role="alert" className="flex flex-col items-start gap-2 text-sm">
        <p>
          {rejectionMessage(stats.error) ?? t("dashboard.categories.loadError")}
        </p>
        <Button
          variant="outline"
          className="min-h-11"
          onClick={() => void stats.refetch()}
        >
          {t("common.retry")}
        </Button>
      </div>
    );
  }
  const rows = stats.data[kind];
  if (rows.length === 0) {
    return (
      <p className="text-sm text-muted-foreground">
        {t(
          kind === "income"
            ? "dashboard.categories.emptyIncome"
            : "dashboard.categories.emptyExpense",
        )}
      </p>
    );
  }

  return (
    <>
      <Bars kind={kind} rows={rows} />
      <DataTable kind={kind} rows={rows} />
    </>
  );
}

/** Dashboard section with income or expenses per category for a selectable period (DAS-03). */
export function DashboardCategories(): JSX.Element {
  const { t } = useTranslation();
  const [kind, setKind] = useState<Kind>("expense");
  const [period, setPeriod] = useState<Period>("month");
  // Resolved once per selection so the query key stays stable between renders.
  const range = useMemo(() => periodRange(period, new Date()), [period]);

  return (
    <section className="flex flex-col gap-3">
      <h2 className="font-heading text-sm font-medium text-muted-foreground">
        {t("dashboard.categories.title")}
      </h2>
      <OptionGroup
        label={t("dashboard.categories.kind")}
        variant="segmented"
        options={KINDS.map((value) => ({
          value,
          label: t(`dashboard.categories.${value}`),
        }))}
        value={kind}
        onChange={(value) => {
          setKind(value === "income" ? "income" : "expense");
        }}
      />
      <OptionGroup
        label={t("dashboard.categories.period")}
        variant="segmented"
        options={PERIODS.map((value) => ({
          value,
          label: t(`dashboard.categories.periods.${value}`),
        }))}
        value={period}
        onChange={(value) => {
          setPeriod(PERIODS.find((p) => p === value) ?? "month");
        }}
      />
      <ChartBody kind={kind} range={range} />
    </section>
  );
}
