import type { ParseKeys } from "i18next";
import type { JSX } from "react";
import { useTranslation } from "react-i18next";

import type { ReceiptScan } from "@/lib/receipt/scan";

/** The scanned image beside the form, so the user can check the read values (OCR-04). Never uploaded. */
export function ReceiptPreview({
  scan,
}: {
  readonly scan: ReceiptScan | null;
}): JSX.Element | null {
  const { t } = useTranslation();

  if (scan === null) {
    return null;
  }

  return (
    <div className="flex items-center gap-3">
      <img
        alt={t("receipt.preview")}
        className="h-24 w-auto rounded-md object-contain"
        ref={(image) => {
          if (image === null) {
            return undefined;
          }
          const url = URL.createObjectURL(scan.image);
          image.setAttribute("src", url);

          return () => {
            URL.revokeObjectURL(url);
          };
        }}
      />
      <p className="text-xs text-muted-foreground">{t("receipt.check")}</p>
    </div>
  );
}

const hints = {
  totalCents: "receipt.notRecognized.amount",
  merchant: "receipt.notRecognized.description",
  bookedOn: "receipt.notRecognized.date",
} as const satisfies Record<string, ParseKeys>;

/** "Not recognized" under a field the scan left empty or at its default (OCR-04). */
export function ScanHint({
  scan,
  field,
}: {
  readonly scan: ReceiptScan | null;
  readonly field: keyof typeof hints;
}): JSX.Element | null {
  const { t } = useTranslation();

  if (scan?.[field] !== null) {
    return null;
  }

  return (
    <p className="-mt-2 text-xs text-muted-foreground">{t(hints[field])}</p>
  );
}

/** OCR-07: says that a field was chosen by the card digits on the receipt. The user checks it like any read value. */
export function CardHint({
  shown,
}: {
  readonly shown: boolean;
}): JSX.Element | null {
  const { t } = useTranslation();

  return shown ? (
    <p className="-mt-2 text-xs text-muted-foreground">
      {t("receipt.cardMatched")}
    </p>
  ) : null;
}
