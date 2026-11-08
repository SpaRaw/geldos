import { fileURLToPath } from "node:url";

import { expect, type Page } from "@playwright/test";

import { test } from "./fixtures.ts";
import { apiOrigin } from "./origins.ts";

const digitalPdf = fileURLToPath(
  new URL("fixtures/receipt-digital.pdf", import.meta.url),
);
const scannedPdf = fileURLToPath(
  new URL("fixtures/receipt-scanned.pdf", import.meta.url),
);
/** OCR only takes dates of the last year and the fixtures have fixed dates, so the browser clock is pinned. */
const SCAN_DAY = new Date("2026-11-05T12:00:00");
/** A scanned PDF runs real Tesseract in the browser: a few seconds. */
const READ_TIMEOUT = 60_000;

/** Quick add after choosing the file from the dashboard scan button. */
async function scan(
  page: Page,
  file: string,
): Promise<ReturnType<Page["getByRole"]>> {
  await page.getByRole("button", { name: "Kassenzettel scannen" }).click();
  await page
    .getByRole("dialog", { name: "Kassenzettel scannen" })
    .getByLabel("Bild oder PDF auswählen")
    .setInputFiles(file);

  return page.getByRole("dialog", { name: "Neue Transaktion" });
}

test.describe("receipt scan (PDF)", () => {
  test.setTimeout(120_000);

  test("reads a digital PDF from its text on the device, without OCR", async ({
    page,
    loginAs,
    baseURL,
  }) => {
    const requests: string[] = [];
    page.on("request", (request) => {
      requests.push(`${request.method()} ${request.url()}`);
    });
    await page.clock.setFixedTime(SCAN_DAY);
    await loginAs();
    await page.goto("/");

    const sheet = await scan(page, digitalPdf);

    await expect(sheet.getByLabel("Betrag")).toHaveValue("18,21", {
      timeout: READ_TIMEOUT,
    });
    await expect(sheet.getByLabel("Beschreibung")).toHaveValue(
      "Bäckerei Sonnenschein",
    );
    await expect(sheet.getByLabel("Datum")).toHaveValue("2026-10-28");
    await expect(
      sheet.getByRole("img", { name: "Gescannter Kassenzettel" }),
    ).toBeVisible();

    // OCR-01: own origin and API only, no upload.
    const origin = baseURL ?? "";
    expect(
      requests.filter(
        (request) =>
          !request.includes(` ${origin}/`) &&
          !request.includes(` blob:${origin}/`) &&
          !request.includes(` ${apiOrigin}/`),
      ),
    ).toStrictEqual([]);
    expect(requests).toContainEqual(
      expect.stringMatching(/^GET .*\/ocr\/pdf\.worker\.min\.js$/u),
    );
    // Exact text from the PDF: the OCR engine is not even loaded.
    expect(
      requests.filter((request) => request.includes("traineddata")),
    ).toStrictEqual([]);
  });

  test("reads a scanned PDF with OCR on the device", async ({
    page,
    loginAs,
  }) => {
    await page.clock.setFixedTime(SCAN_DAY);
    await loginAs();
    await page.goto("/");

    const sheet = await scan(page, scannedPdf);

    await expect(sheet.getByLabel("Betrag")).toHaveValue("10,67", {
      timeout: READ_TIMEOUT,
    });
    await expect(sheet.getByLabel("Beschreibung")).toHaveValue("EDEKA Center");
    await expect(sheet.getByLabel("Datum")).toHaveValue("2026-11-02");
  });

  test("says when a file cannot be read and offers a retry", async ({
    page,
    loginAs,
  }) => {
    await loginAs();
    await page.goto("/");

    await page.getByRole("button", { name: "Kassenzettel scannen" }).click();
    const scanner = page.getByRole("dialog", { name: "Kassenzettel scannen" });
    await scanner.getByLabel("Bild oder PDF auswählen").setInputFiles({
      name: "kaputt.pdf",
      mimeType: "application/pdf",
      buffer: Buffer.from("no pdf"),
    });

    await expect(scanner.getByRole("alert")).toContainText(
      "konnte nicht gelesen werden",
      { timeout: READ_TIMEOUT },
    );
    await scanner.getByRole("button", { name: "Erneut versuchen" }).click();
    await expect(scanner.getByLabel("Bild oder PDF auswählen")).toBeAttached();
  });
});
