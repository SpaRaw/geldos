import { textOfPdfItems, type PdfTextItem } from "@/lib/receipt/pdfText";

function item(text: string, x: number, y: number): PdfTextItem {
  return { text, x, y, width: text.length * 5, height: 10 };
}

describe(textOfPdfItems, () => {
  it("rebuilds the rows top to bottom and left to right", () => {
    const items = [
      item("Brot", 10, 80),
      item("REWE", 10, 100),
      item("Markt", 35, 100),
    ];

    expect(textOfPdfItems(items)).toBe("REWE Markt\nBrot");
  });

  it("keeps items on a slightly different baseline in one row", () => {
    const items = [item("SUMME", 10, 100), item("EUR", 45, 98)];

    expect(textOfPdfItems(items)).toBe("SUMME EUR");
  });

  it("marks a wide gap as a column gap, so a label and its value stay apart", () => {
    const items = [item("26.09.2026", 10, 100), item("08:13", 200, 100)];

    expect(textOfPdfItems(items)).toBe("26.09.2026    08:13");
  });

  it("joins text that is positioned letter by letter", () => {
    const items = ["S", "U", "M"].map((letter, index) =>
      item(letter, 10 + index * 5, 100),
    );

    expect(textOfPdfItems(items)).toBe("SUM");
  });

  it("leaves out empty items and returns nothing without text", () => {
    expect(textOfPdfItems([item("  ", 10, 100)])).toBe("");
    expect(textOfPdfItems([])).toBe("");
  });
});
