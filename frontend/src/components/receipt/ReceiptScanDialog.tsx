import { CameraIcon, ImageIcon } from "@phosphor-icons/react";
import { useEffect, useRef, useState, type JSX } from "react";
import { useTranslation } from "react-i18next";

import { BottomSheet } from "@/components/BottomSheet";
import { useCamera } from "@/components/receipt/useCamera";
import { Button, buttonVariants } from "@/components/ui/button";
import { Dialog } from "@/components/ui/dialog";
import { captureFrame } from "@/lib/receipt/captureFrame";
import { isPdf, type ReceiptScan } from "@/lib/receipt/scan";
import { cn } from "@/lib/utils";

type Phase = "capture" | "reading" | "failed";

/** Nocturne primary action: outlined, never filled. */
const primaryOutline =
  "min-h-11 border-primary bg-transparent text-primary hover:bg-primary/10 active:bg-primary/20 dark:bg-transparent dark:hover:bg-primary/10";

interface ReceiptScanDialogProps {
  readonly open: boolean;
  readonly onOpenChange: (open: boolean) => void;
  readonly onScanned: (scan: ReceiptScan) => void;
}

/** Live camera view with a shutter, plus the image choice as the second way in (OCR-02). */
function Capture({
  onImage,
}: {
  readonly onImage: (image: Promise<Blob>) => void;
}): JSX.Element {
  const { t } = useTranslation();
  const { videoRef, status } = useCamera();

  return (
    <div className="flex flex-col gap-3">
      <p className="text-sm text-muted-foreground">{t("receipt.private")}</p>
      {status === "unavailable" ? (
        <p className="text-sm">{t("receipt.cameraUnavailable")}</p>
      ) : (
        <video
          ref={videoRef}
          aria-label={t("receipt.cameraPreview")}
          muted
          playsInline
          className="aspect-[3/4] max-h-[50svh] w-full rounded-md bg-ink-900 object-cover"
        />
      )}
      {status === "starting" ? (
        <p className="text-xs text-muted-foreground">
          {t("receipt.cameraStarting")}
        </p>
      ) : null}
      <Button
        type="button"
        variant="outline"
        className={primaryOutline}
        disabled={status !== "ready"}
        onClick={() => {
          const video = videoRef.current;
          if (video !== null) {
            onImage(captureFrame(video));
          }
        }}
      >
        <CameraIcon aria-hidden="true" />
        {t("receipt.takePhoto")}
      </Button>
      <label
        className={cn(
          buttonVariants({ variant: "outline" }),
          "min-h-11 cursor-pointer has-[:focus-visible]:ring-2 has-[:focus-visible]:ring-ring",
        )}
      >
        <ImageIcon aria-hidden="true" />
        {t("receipt.chooseImage")}
        <input
          type="file"
          accept="image/*,application/pdf,.pdf"
          className="sr-only"
          onChange={(event) => {
            const file = event.target.files?.[0];
            if (file !== undefined) {
              onImage(Promise.resolve(file));
            }
          }}
        />
      </label>
    </div>
  );
}

/** Reads a photo or a PDF on the device. The OCR and PDF code (Tesseract, pdf.js) loads only on the first scan. */
async function scanFile(file: Blob): Promise<ReceiptScan> {
  if (isPdf(file)) {
    const { scanPdf } = await import("@/lib/receipt/pdf");

    return scanPdf(file);
  }
  const { scanReceipt } = await import("@/lib/receipt/ocr");

  return { ...(await scanReceipt(file)), image: file };
}

/** Runs the scan with progress and retry. A scan that finishes after the dialog closed is dropped. */
function ScanBody({
  onScanned,
}: {
  readonly onScanned: (scan: ReceiptScan) => void;
}): JSX.Element {
  const { t } = useTranslation();
  const [phase, setPhase] = useState<Phase>("capture");
  const closedRef = useRef(false);

  useEffect(() => {
    closedRef.current = false;

    return () => {
      closedRef.current = true;
    };
  }, []);

  const read = async (source: Promise<Blob>): Promise<void> => {
    setPhase("reading");
    try {
      const scan = await scanFile(await source);
      if (!closedRef.current) {
        onScanned(scan);
      }
    } catch {
      setPhase("failed");
    }
  };

  if (phase === "reading") {
    return (
      <p role="status" className="py-8 text-center text-sm">
        {t("receipt.reading")}
      </p>
    );
  }

  if (phase === "failed") {
    return (
      <div className="flex flex-col gap-3">
        <p role="alert" className="text-sm">
          {t("receipt.failed")}
        </p>
        <Button
          type="button"
          variant="outline"
          className="min-h-11"
          onClick={() => {
            setPhase("capture");
          }}
        >
          {t("common.retry")}
        </Button>
      </div>
    );
  }

  return <Capture onImage={(image) => void read(image)} />;
}

/** Scan a receipt (OCR-01..OCR-04): take a photo or choose an image, then hand the read values to the form. */
export function ReceiptScanDialog({
  open,
  onOpenChange,
  onScanned,
}: ReceiptScanDialogProps): JSX.Element {
  const { t } = useTranslation();

  return (
    <Dialog open={open} onOpenChange={onOpenChange}>
      <BottomSheet title={t("receipt.title")}>
        <ScanBody onScanned={onScanned} />
      </BottomSheet>
    </Dialog>
  );
}
