import { randomUUID } from "node:crypto";
import { fileURLToPath } from "node:url";

import { expect, type Page } from "@playwright/test";

import { mainAccountId } from "./accounts.ts";
import { test } from "./fixtures.ts";
import { apiOrigin } from "./origins.ts";

/**
 * A phone-like photo of a receipt: skewed, shadowed, blurred and noisy on a dark table (#256). Its date is fixed, and
 * OCR only takes dates of the last year, so the browser clock is pinned to a few days after it.
 */
const receipt = fileURLToPath(
  new URL("fixtures/receipt-photo.jpg", import.meta.url),
);
const SCAN_DAY = new Date("2026-11-05T12:00:00");

/** Real Tesseract in the browser: loading the engine and reading the image takes a few seconds. */
const OCR_TIMEOUT = 60_000;

/** Every request the page makes; OCR-01 allows only the app's own origin and its API, and no image upload. */
function recordRequests(page: Page): string[] {
  const urls: string[] = [];
  page.on("request", (request) => {
    urls.push(`${request.method()} ${request.url()}`);
  });

  return urls;
}

test.describe("receipt scan (OCR)", () => {
  test.setTimeout(120_000);

  test("reads a receipt image on the device and books it from the dashboard", async ({
    page,
    loginAs,
    baseURL,
  }) => {
    const category = `E2E ${randomUUID().slice(0, 8)}`;
    const requests = recordRequests(page);
    await page.clock.setFixedTime(SCAN_DAY);
    await loginAs();
    await page.goto("/");
    await expect(page.getByTestId("dashboard-free")).toContainText("0,00");

    // Step 1: scan. Step 2: choose the image.
    await page.getByRole("button", { name: "Kassenzettel scannen" }).click();
    const scanner = page.getByRole("dialog", { name: "Kassenzettel scannen" });
    await scanner.getByLabel("Bild oder PDF auswählen").setInputFiles(receipt);

    const sheet = page.getByRole("dialog", { name: "Neue Transaktion" });
    await expect(sheet.getByLabel("Betrag")).toHaveValue("10,67", {
      timeout: OCR_TIMEOUT,
    });
    await expect(sheet.getByLabel("Beschreibung")).toHaveValue("EDEKA Center");
    await expect(sheet.getByLabel("Datum")).toHaveValue("2026-11-02");
    await expect(
      sheet.getByRole("img", { name: "Gescannter Kassenzettel" }),
    ).toBeVisible();

    // Step 3: check, pick the category and save.
    await sheet.getByRole("combobox", { name: /^Kategorie/u }).click();
    await page.getByPlaceholder("Kategorie suchen oder anlegen").fill(category);
    await page.getByRole("option", { name: /anlegen/u }).click();
    // Creating the category is a request: save only once the form shows it (as quick-add.spec does).
    await expect(
      sheet.getByRole("combobox", { name: `Kategorie: ${category}` }),
    ).toBeVisible();
    await sheet.getByRole("button", { name: "Speichern" }).click();

    await expect(page.getByText("Transaktion gespeichert.")).toBeVisible();

    // The receipt date is fixed, so the month's free money on the dashboard only moves in that month: check the account.
    const origin = baseURL ?? "";
    await page.goto(
      `/accounts/${String(await mainAccountId(page.request, origin))}`,
    );
    await expect(
      page.getByRole("listitem").filter({ hasText: category }),
    ).toContainText("-10,67");
    await expect(page.getByTestId("account-balance")).toContainText("-10,67");

    expect(
      requests.filter(
        (request) =>
          !request.includes(` ${origin}/`) &&
          !request.includes(` blob:${origin}/`) &&
          !request.includes(` ${apiOrigin}/`),
      ),
    ).toStrictEqual([]);
    expect(requests).toContainEqual(
      expect.stringMatching(/^GET .*\/ocr\/deu\.traineddata\.gz$/u),
    );
    expect(
      requests.filter((request) =>
        /^POST .*(?:upload|image|ocr)/u.test(request),
      ),
    ).toStrictEqual([]);
  });
});
