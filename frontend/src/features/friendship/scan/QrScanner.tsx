import type { JSX } from "react";
import { useTranslation } from "react-i18next";

import { useQrScan } from "@/features/friendship/scan/useQrScan";

const CORNERS = [
  "left-0 top-0 border-l-4 border-t-4 rounded-tl-lg",
  "right-0 top-0 border-r-4 border-t-4 rounded-tr-lg",
  "bottom-0 left-0 border-b-4 border-l-4 rounded-bl-lg",
  "bottom-0 right-0 border-b-4 border-r-4 rounded-br-lg",
];

interface Props {
  /** Called once with the in-app `/f/<token>` path of a valid scanned code. */
  readonly onFriendPath: (path: string) => void;
}

/** Camera viewfinder that reads friend QR codes. The stream stops on unmount. */
export function QrScanner({ onFriendPath }: Props): JSX.Element {
  const { t } = useTranslation();
  const { videoRef, error, ready } = useQrScan(onFriendPath);

  return (
    <div className="flex w-full flex-col items-center gap-3 sm:items-start">
      {error === null ? null : (
        <p role="alert" className="max-w-sm text-sm">
          {t(`friendship.add.scan.${error}`)}
        </p>
      )}
      <div
        data-testid="scan-viewfinder"
        role="img"
        aria-label={t("friendship.add.scan.viewfinder")}
        hidden={error !== null}
        className="relative aspect-square w-full max-w-75 overflow-hidden rounded-lg bg-ink-900"
      >
        <video
          ref={videoRef}
          muted
          playsInline
          className="size-full object-cover"
        />
        {CORNERS.map((corner) => (
          <span
            key={corner}
            aria-hidden="true"
            className={`absolute size-10 border-primary ${corner}`}
          />
        ))}
        {ready ? (
          <span
            aria-hidden="true"
            className="absolute inset-x-4 h-0.5 animate-scan-line bg-primary glow-primary"
          />
        ) : null}
      </div>
      {error === null ? (
        <p className="text-sm text-muted-foreground">
          {ready
            ? t("friendship.add.scan.hint")
            : t("friendship.add.scan.starting")}
        </p>
      ) : null}
    </div>
  );
}
