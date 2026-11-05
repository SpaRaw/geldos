/**
 * Layout classes shared by the ring card and its skeleton. Neither wraps depending on the amount, so both are
 * equally tall at every width and the savings goals below do not jump when the card loads.
 */
export const freeLayout = {
  /** Ring above the text on phones, side by side from `sm`. */
  top: "flex flex-col items-start gap-3 sm:flex-row sm:items-center sm:gap-x-4.5",
  /** Text beside the ring: the full width below `sm`, so a long amount never wraps. */
  text: "w-full sm:w-auto sm:min-w-0 sm:grow",
  /** Income / expenses / savings rates: one row each below 400 px (a 93 px column cannot hold a seven-figure amount), else three columns. */
  breakdown:
    "flex flex-col gap-1 min-[400px]:grid min-[400px]:grid-cols-3 min-[400px]:gap-2",
  breakdownItem:
    "flex items-baseline justify-between gap-2 min-[400px]:flex-col min-[400px]:items-stretch min-[400px]:justify-start min-[400px]:gap-0.5",
} as const;
