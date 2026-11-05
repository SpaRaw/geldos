import { CameraIcon } from "@phosphor-icons/react";
import type { JSX } from "react";
import { useTranslation } from "react-i18next";

import { useQrScan } from "@/features/friendship/scan/useQrScan";

const CORNER = "absolute size-6 border-primary";
const CORNERS = [
  "left-[50px] top-[70px] rounded-tl-md border-l-2 border-t-2",
  "right-[50px] top-[70px] rounded-tr-md border-r-2 border-t-2",
  "bottom-[70px] left-[50px] rounded-bl-md border-b-2 border-l-2",
  "bottom-[70px] right-[50px] rounded-br-md border-b-2 border-r-2",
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
        <span className="absolute top-3 left-3 z-10 flex items-center gap-1.5 text-xs text-ink-100">
          <CameraIcon aria-hidden="true" />
          {t("friendship.add.scan.label")}
        </span>
        {CORNERS.map((corner) => (
          <span
            key={corner}
            aria-hidden="true"
            className={`${CORNER} ${corner}`}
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
