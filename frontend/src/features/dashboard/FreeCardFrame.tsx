import type { JSX, ReactNode } from "react";

import { Card, CardContent } from "@/components/ui/card";

/**
 * Box of the ring card (design 2a: `surface-lit`, `rounded-md`, `shadow-sm`, 18px above and below).
 * The skeleton uses it too, so both are equally tall.
 */
export function FreeCardFrame({
  children,
}: {
  readonly children: ReactNode;
}): JSX.Element {
  return (
    <Card className="rounded-md py-4.5 shadow-sm ring-0 surface-lit">
      <CardContent className="flex flex-col gap-4">{children}</CardContent>
    </Card>
  );
}
