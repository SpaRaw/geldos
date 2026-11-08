import { getDocument } from "pdfjs-dist/legacy/build/pdf.mjs";

import { openPdf } from "@/lib/receipt/pdfEngine";

vi.mock(import("pdfjs-dist/legacy/build/pdf.mjs"), async (importOriginal) => ({
  ...(await importOriginal()),
  getDocument: vi.fn(),
}));

// Reading a real PDF needs a browser; the E2E journey runs it.
describe(openPdf, () => {
  it("stops the worker when the file is no readable PDF", async () => {
    const destroy = vi.fn(async () => Promise.resolve());
    vi.mocked(getDocument, { partial: true }).mockReturnValue({
      promise: Promise.reject(new Error("Invalid PDF structure")),
      destroy,
    });

    await expect(openPdf(new Blob(["no pdf"]))).rejects.toThrow("Invalid PDF");
    expect(destroy).toHaveBeenCalledExactlyOnceWith();
  });
});
