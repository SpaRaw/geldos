import type { JSX } from "react";

import { Skeleton } from "@/components/ui/skeleton";
import { FreeCardFrame } from "@/features/dashboard/FreeCardFrame";
import { freeLayout } from "@/features/dashboard/freeLayout";

const PULSE = "motion-reduce:animate-none";

interface FreeSkeletonProps {
  /** The card shows a "days left" line (current month). The card keeps that line's height even when it has no text. */
  readonly daysLine: boolean;
}

/**
 * Mirrors `FreeMoneyCard` block by block (ring, kicker, amount, "frei von", per-day line, divider, breakdown) with
 * the same layout classes. The loaded card does not wrap depending on its amount, so both have the same height.
 */
export function FreeSkeleton({ daysLine }: FreeSkeletonProps): JSX.Element {
  return (
    <FreeCardFrame>
      <div className={freeLayout.top}>
        <Skeleton className={`size-31 shrink-0 rounded-full ${PULSE}`} />
        <div className={freeLayout.text}>
          <Skeleton className={`h-4 w-2/3 ${PULSE}`} />
          <Skeleton className={`my-1 h-9 w-3/4 ${PULSE}`} />
          <Skeleton className={`h-4 w-1/2 ${PULSE}`} />
          {daysLine ? (
            <Skeleton className={`mt-1.5 h-4 w-3/4 ${PULSE}`} />
          ) : null}
        </div>
      </div>
      <Skeleton className={`h-px w-full ${PULSE}`} />
      <div className={freeLayout.breakdown}>
        {[0, 1, 2].map((column) => (
          <div key={column} className={freeLayout.breakdownItem}>
            <Skeleton className={`h-4 w-1/3 min-[360px]:w-3/4 ${PULSE}`} />
            <Skeleton className={`h-5 w-1/3 min-[360px]:w-full ${PULSE}`} />
          </div>
        ))}
      </div>
    </FreeCardFrame>
  );
}
