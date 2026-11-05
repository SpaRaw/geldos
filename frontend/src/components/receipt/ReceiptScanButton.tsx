import { ReceiptIcon } from "@phosphor-icons/react";
import { useState, type JSX } from "react";
import { useTranslation } from "react-i18next";

import { ReceiptScanDialog } from "@/components/receipt/ReceiptScanDialog";
import { Button } from "@/components/ui/button";
import type { ReceiptScan } from "@/lib/receipt/scan";
import { cn } from "@/lib/utils";

interface ReceiptScanButtonProps {
  readonly onScanned: (scan: ReceiptScan) => void;
  readonly className?: string | undefined;
}

/** "Scan receipt" (OCR-05): opens the scan dialog and passes the read values on. */
export function ReceiptScanButton({
  onScanned,
  className,
}: ReceiptScanButtonProps): JSX.Element {
  const { t } = useTranslation();
  const [open, setOpen] = useState(false);

  return (
    <>
      <Button
        type="button"
        variant="outline"
        className={cn("min-h-11", className)}
        onClick={() => {
          setOpen(true);
        }}
      >
        <ReceiptIcon aria-hidden="true" />
        {t("receipt.scan")}
      </Button>
      <ReceiptScanDialog
        open={open}
        onOpenChange={setOpen}
        onScanned={(scan) => {
          setOpen(false);
          onScanned(scan);
        }}
      />
    </>
  );
}
