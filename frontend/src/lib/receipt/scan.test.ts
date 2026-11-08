import { isPdf } from "@/lib/receipt/scan";

describe(isPdf, () => {
  it("recognizes a PDF by its type or file name", () => {
    expect(isPdf(new File(["x"], "bon", { type: "application/pdf" }))).toBe(
      true,
    );
    expect(isPdf(new File(["x"], "BON.PDF"))).toBe(true);
    expect(isPdf(new Blob(["x"], { type: "application/pdf" }))).toBe(true);
  });

  it("treats everything else as an image", () => {
    expect(isPdf(new File(["x"], "bon.jpg", { type: "image/jpeg" }))).toBe(
      false,
    );
    expect(isPdf(new Blob(["x"], { type: "image/jpeg" }))).toBe(false);
  });
});
