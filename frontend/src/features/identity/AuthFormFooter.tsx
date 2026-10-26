import { LoaderCircle } from "lucide-react";
import type { JSX } from "react";
import { Link } from "react-router";

import { Button } from "@/components/ui/button";
import { CardFooter } from "@/components/ui/card";

interface AuthFormFooterProps {
  readonly submitLabel: string;
  readonly submitting: boolean;
  readonly alternateTo: string;
  readonly alternateLabel: string;
}

/** Primary submit button plus the link to the sibling page, both thumb-sized. */
export function AuthFormFooter({
  submitLabel,
  submitting,
  alternateTo,
  alternateLabel,
}: AuthFormFooterProps): JSX.Element {
  return (
    <CardFooter className="mt-4 flex flex-col items-stretch gap-3">
      <Button
        type="submit"
        className="min-h-11"
        disabled={submitting}
        aria-busy={submitting}
      >
        {submitting ? (
          <LoaderCircle
            aria-hidden="true"
            className="animate-spin motion-reduce:animate-none"
            data-testid="button-spinner"
          />
        ) : null}
        {submitLabel}
      </Button>
      <Button asChild variant="link" className="min-h-11">
        <Link to={alternateTo}>{alternateLabel}</Link>
      </Button>
    </CardFooter>
  );
}
