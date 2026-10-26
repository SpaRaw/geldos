import { expect, test } from "@playwright/test";

import { signUp } from "./session.ts";

test.describe("settings loading placeholder", () => {
  test.use({ viewport: { width: 320, height: 800 } });

  test("placeholder is as high as the PayPal.me form (no layout shift)", async ({
    page,
  }) => {
    await signUp(page);
    let release: () => void = () => undefined;
    const gate = new Promise<void>((resolve) => {
      release = resolve;
    });
    await page.route("**/api/v1/settings", async (route) => {
      await gate;
      await route.continue();
    });

    await page.goto("/settings");
    const placeholder = page.getByRole("main").getByRole("status");
    await expect(placeholder).toBeVisible();
    const before = await placeholder.boundingBox();

    release();
    const formLocator = page.getByRole("main").locator("form");
    await expect(formLocator).toBeVisible();
    const form = await formLocator.boundingBox();

    expect(before).not.toBeNull();
    expect(form).not.toBeNull();
    expect(Math.abs((before?.height ?? 0) - (form?.height ?? 0))).toBeLessThan(
      8,
    );
  });
});
