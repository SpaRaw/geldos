import { expect } from "@playwright/test";

import { test } from "./fixtures.ts";

// Chromium's fake camera: a test pattern instead of a real device, allowed without a prompt (OCR-02).
test.use({
  permissions: ["camera"],
  launchOptions: {
    args: [
      "--use-fake-ui-for-media-stream",
      "--use-fake-device-for-media-stream",
    ],
  },
});

test.describe("receipt scan with the camera", () => {
  test.setTimeout(120_000);

  test("takes a photo with the live camera and opens the checked form", async ({
    page,
    loginAs,
  }) => {
    await loginAs();
    await page.goto("/");

    await page.getByRole("button", { name: "Kassenzettel scannen" }).click();
    const scanner = page.getByRole("dialog", { name: "Kassenzettel scannen" });
    const shutter = scanner.getByRole("button", { name: "Foto aufnehmen" });
    await expect(shutter).toBeEnabled();
    await shutter.click();

    // The fake camera shows a test pattern, not a receipt: the form opens with the photo and asks to check it.
    const sheet = page.getByRole("dialog", { name: "Neue Transaktion" });
    await expect(
      sheet.getByRole("img", { name: "Gescannter Kassenzettel" }),
    ).toBeVisible({ timeout: 60_000 });
    await expect(
      sheet.getByText("Prüfe die erkannten Werte vor dem Speichern."),
    ).toBeVisible();
  });
});
