import { LoaderCircle } from "lucide-react";
import type { ComponentProps, JSX } from "react";

import { Button } from "@/components/ui/button";

interface PendingButtonProps extends ComponentProps<typeof Button> {
  readonly pending: boolean;
}

/** Button that is busy and disabled while `pending`; the label stays visible next to a spinner. */
export function PendingButton({
  pending,
  disabled,
  children,
  ...props
}: PendingButtonProps): JSX.Element {
  return (
    <Button
      {...props}
      disabled={disabled === true || pending}
      aria-busy={pending}
    >
      {pending ? (
        <LoaderCircle
          aria-hidden="true"
          className="animate-spin motion-reduce:animate-none"
          data-testid="button-spinner"
        />
      ) : null}
      {children}
    </Button>
  );
}
