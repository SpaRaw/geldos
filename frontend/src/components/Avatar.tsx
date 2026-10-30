import { useState, type JSX } from "react";

import { cn } from "@/lib/utils";

interface AvatarProps {
  /** Name the initial is taken from when there is no picture. */
  readonly name: string;
  /** Picture URL; `null`/`undefined` shows the initial. */
  readonly src?: string | null | undefined;
  /** Size and text size, e.g. `size-8.5 text-sm`. */
  readonly className?: string;
}

/** Round user picture with the first letter of the name as fallback. Purely decorative: the name is shown elsewhere. */
export function Avatar({ name, src, className }: AvatarProps): JSX.Element {
  const [failedSrc, setFailedSrc] = useState<string | null>(null);
  const showImage = src !== null && src !== undefined && src !== failedSrc;

  return (
    <span
      aria-hidden="true"
      className={cn(
        "flex shrink-0 items-center justify-center overflow-hidden rounded-full border border-brand-700 bg-brand-900 font-medium text-brand-200 select-none",
        className,
      )}
    >
      {showImage ? (
        <img
          data-testid="avatar-image"
          src={src}
          alt=""
          className="size-full object-cover"
          onError={() => {
            setFailedSrc(src);
          }}
        />
      ) : (
        name.slice(0, 1).toUpperCase()
      )}
    </span>
  );
}
