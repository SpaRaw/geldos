import type { JSX } from "react";
import { useTranslation } from "react-i18next";

const CENTER = 62;
const RADIUS = 52;
const STROKE = 8;
const FULL = 100;

interface FreeRingProps {
  /** Whole percent of the income that is still free, 0..100. */
  readonly percent: number;
}

/** 124px progress ring with the free percentage inside (DAS-01). The arc is left out at 0 %: a round cap would draw a dot. */
export function FreeRing({ percent }: FreeRingProps): JSX.Element {
  const { t } = useTranslation();

  return (
    <div className="relative size-31 shrink-0">
      <svg viewBox="0 0 124 124" aria-hidden className="size-full -rotate-90">
        <circle
          cx={CENTER}
          cy={CENTER}
          r={RADIUS}
          fill="none"
          strokeWidth={STROKE}
          className="stroke-ink-800"
        />
        {percent > 0 ? (
          <circle
            data-testid="free-ring-arc"
            cx={CENTER}
            cy={CENTER}
            r={RADIUS}
            fill="none"
            strokeWidth={STROKE}
            strokeLinecap="round"
            pathLength={FULL}
            strokeDasharray={`${String(percent)} ${String(FULL)}`}
            className="stroke-primary"
            style={{ filter: "drop-shadow(0 0 6px var(--primary))" }}
          />
        ) : null}
      </svg>
      <div className="absolute inset-0 grid place-items-center text-center">
        <div>
          <div className="text-2xl font-medium tracking-tight tabular-nums">
            {percent} %
          </div>
          <div className="text-xs text-muted-foreground">
            {t("dashboard.free.ring")}
          </div>
        </div>
      </div>
    </div>
  );
}
