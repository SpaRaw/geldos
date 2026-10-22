// Local deviations from the shadcn template (re-apply after `shadcn add --overwrite`):
// - no `next-themes` and no `style` cast: sonner's own stylesheet is unlayered and sets a fixed
//   13 px size, grey scale and a `#000` dark background, which beat every normal Tailwind class and
//   the `--normal-*` variables. The important modifiers (`!`) put toasts back on tokens and the type scale.
import { cn } from "cn";
import {
  CircleCheckIcon,
  InfoIcon,
  Loader2Icon,
  OctagonXIcon,
  TriangleAlertIcon,
} from "lucide-react";
import { Toaster as Sonner, type ToasterProps } from "sonner";

const toastClassNames = {
  toast:
    "rounded-lg! border-border! bg-popover! font-sans! text-sm! text-popover-foreground!",
  description: "text-sm! text-muted-foreground!",
  actionButton: "bg-primary! text-sm! text-primary-foreground!",
  cancelButton: "bg-secondary! text-sm! text-secondary-foreground!",
  closeButton: "border-border! bg-popover! text-popover-foreground!",
};

function Toaster({ className, ...props }: ToasterProps) {
  return (
    <Sonner
      theme="system"
      className={cn("toaster group", className)}
      icons={{
        success: <CircleCheckIcon className="size-4" />,
        info: <InfoIcon className="size-4" />,
        warning: <TriangleAlertIcon className="size-4" />,
        error: <OctagonXIcon className="size-4" />,
        loading: <Loader2Icon className="size-4 animate-spin" />,
      }}
      toastOptions={{ classNames: toastClassNames }}
      {...props}
    />
  );
}

export { Toaster };
