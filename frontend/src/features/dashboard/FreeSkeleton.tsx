import type { JSX } from "react";

import { Skeleton } from "@/components/ui/skeleton";
import { FreeCardFrame } from "@/features/dashboard/FreeCardFrame";

const PULSE = "motion-reduce:animate-none";

/**
 * Mirrors `FreeMoneyCard` block by block (ring, kicker, amount, "frei von", per-day line, divider, breakdown),
 * so loading does not shift the savings goals below. The fixed-width amount block (w-38 = a four-digit amount)
 * gives the column the same intrinsic width as the real amount, so the column wraps under the ring alike.
 */
export function FreeSkeleton(): JSX.Element {
  return (
    <FreeCardFrame>
      <div className="flex flex-wrap items-center gap-x-4 gap-y-3">
        <Skeleton className={`size-31 shrink-0 rounded-full ${PULSE}`} />
        <div className="grow basis-[min-content]">
          <Skeleton className={`h-4 w-2/3 ${PULSE}`} />
          <Skeleton className={`my-1 h-9 w-38 max-w-full ${PULSE}`} />
          <Skeleton className={`h-4 w-1/2 ${PULSE}`} />
          <Skeleton className={`mt-1.5 h-4 w-3/4 ${PULSE}`} />
        </div>
      </div>
      <Skeleton className={`h-px w-full ${PULSE}`} />
      <div className="grid grid-cols-3 gap-2">
        {[0, 1, 2].map((column) => (
          <div key={column} className="flex flex-col gap-0.5">
            <Skeleton className={`h-4 w-3/4 ${PULSE}`} />
            <Skeleton className={`h-5 w-full ${PULSE}`} />
          </div>
        ))}
      </div>
    </FreeCardFrame>
  );
}
