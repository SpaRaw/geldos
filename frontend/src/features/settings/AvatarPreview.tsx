import { useEffect, useState, type JSX } from "react";
import { useTranslation } from "react-i18next";

import { cn } from "@/lib/utils";

interface AvatarPreviewProps {
  readonly file: File;
  readonly className?: string;
}

/** Round preview of a picked file, read as data URL so there is no object URL to release. */
export function AvatarPreview({
  file,
  className,
}: AvatarPreviewProps): JSX.Element {
  const { t } = useTranslation();
  const [preview, setPreview] = useState<{
    file: File;
    url: string;
  } | null>(null);

  useEffect(() => {
    const reader = new FileReader();
    reader.onload = () => {
      if (typeof reader.result === "string") {
        setPreview({ file, url: reader.result });
      }
    };
    reader.readAsDataURL(file);

    return () => {
      reader.abort();
    };
  }, [file]);

  return (
    <span
      className={cn(
        "flex shrink-0 overflow-hidden rounded-full border border-brand-700 bg-brand-900",
        className,
      )}
    >
      {preview?.file === file ? (
        <img
          data-testid="avatar-preview"
          src={preview.url}
          alt={t("avatar.previewAlt")}
          className="size-full object-cover"
        />
      ) : null}
    </span>
  );
}
