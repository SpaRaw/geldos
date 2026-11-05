import { recognizeText } from "@/lib/receipt/engine";
import { parseReceipt, type ReceiptFields } from "@/lib/receipt/parseReceipt";
import { prepareImage } from "@/lib/receipt/preprocess";

/**
 * Reads a receipt photo on the device (OCR-01): prepare the image, recognize the text, pick merchant, total
 * and date (OCR-03). The image never leaves the browser.
 */
export async function scanReceipt(
  image: Blob,
  today: Date = new Date(),
): Promise<ReceiptFields> {
  return parseReceipt(await recognizeText(await prepareImage(image)), today);
}
