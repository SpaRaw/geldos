import { expect, test } from "@playwright/test";

import { signUp } from "./session.ts";

test.describe("settings loading placeholder", () => {
  for (const width of [320, 768, 1280]) {
    for (const language of ["Deutsch", "English"]) {
      test(`placeholder is as high as the PayPal.me form in ${language} at ${String(width)}px (no layout shift)`, async ({
        page,
      }) => {
        await page.setViewportSize({ width, height: 800 });
        await signUp(page);

        // Store the language on the server first, so the reload below starts in it.
        await page.goto("/settings");
        await page.getByRole("combobox").click();
        await page.getByRole("option", { name: language }).click();
        await expect(page.getByRole("combobox")).toContainText(language);

        let release: () => void = () => undefined;
        const gate = new Promise<void>((resolve) => {
          release = resolve;
        });
        await page.route("**/api/v1/settings", async (route) => {
          await gate;
          await route.continue();
        });

        await page.reload();
        const placeholder = page.getByRole("main").getByRole("status");
        await expect(placeholder).toBeVisible();
        const before = await placeholder.boundingBox();

        release();
        const formLocator = page.getByRole("main").locator("form");
        await expect(formLocator).toBeVisible();
        const form = await formLocator.boundingBox();

        expect(before).not.toBeNull();
        expect(form).not.toBeNull();
        expect(
          Math.abs((before?.height ?? 0) - (form?.height ?? 0)),
        ).toBeLessThanOrEqual(4);
      });
    }
  }
});
