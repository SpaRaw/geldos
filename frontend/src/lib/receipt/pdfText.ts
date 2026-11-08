/** A piece of text of a PDF page and where it stands. `y` grows upwards, as in PDF coordinates. */
export interface PdfTextItem {
  readonly text: string;
  readonly x: number;
  readonly y: number;
  readonly width: number;
  readonly height: number;
}

/** Items closer than this share a baseline, relative to the text height. */
const SAME_ROW = 0.5;
/** A gap below this is inside a word (text positioned letter by letter), relative to the text height. */
const WORD_GAP = 0.15;
/** A gap above this separates columns, relative to the text height. */
const COLUMN_GAP = 2;
/** The parser reads three or more spaces as a column gap, as in OCR text with preserved spaces. */
const COLUMN_SEPARATOR = "    ";

function rowsOf(items: readonly PdfTextItem[]): PdfTextItem[][] {
  const rows: PdfTextItem[][] = [];
  const topDown = items.toSorted((a, b) => b.y - a.y);
  for (const item of topDown) {
    const row = rows.at(-1);
    const anchor = row?.[0];
    if (
      row !== undefined &&
      anchor !== undefined &&
      Math.abs(anchor.y - item.y) <= item.height * SAME_ROW
    ) {
      row.push(item);
    } else {
      rows.push([item]);
    }
  }

  return rows;
}

function separator(previous: PdfTextItem, next: PdfTextItem): string {
  const gap = next.x - (previous.x + previous.width);
  if (gap > next.height * COLUMN_GAP) {
    return COLUMN_SEPARATOR;
  }

  return gap > next.height * WORD_GAP ? " " : "";
}

function lineOf(row: readonly PdfTextItem[]): string {
  const leftToRight = row.toSorted((a, b) => a.x - b.x);

  return leftToRight
    .map((item, index) => {
      const previous = leftToRight[index - 1];

      return (
        (previous === undefined ? "" : separator(previous, item)) + item.text
      );
    })
    .join("");
}

/** The text of a PDF page as lines in reading order. PDFs store text in any order, only positions tell the rows. */
export function textOfPdfItems(items: readonly PdfTextItem[]): string {
  return rowsOf(items.filter((item) => item.text.trim() !== ""))
    .map((row) => lineOf(row))
    .join("\n");
}
