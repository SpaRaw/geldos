import { expect, test, type Page } from "@playwright/test";

/** Holds the session check open, so the guard placeholder stays on screen. */
async function holdSessionCheck(page: Page): Promise<() => void> {
  let release: () => void = () => undefined;
  const gate = new Promise<void>((resolve) => {
    release = resolve;
  });

  await page.route("**/api/v1/user", async (route) => {
    await gate;
    await route.continue();
  });

  return release;
}

test.describe("auth page loading placeholder", () => {
  test.use({ viewport: { width: 320, height: 800 } });

  for (const path of [
    "/login",
    "/register",
    "/forgot-password",
    "/reset-password?token=abc&email=a%40b.de",
  ]) {
    test(`${path} placeholder is as high as the card (no layout shift)`, async ({
      page,
    }) => {
      const release = await holdSessionCheck(page);

      await page.goto(path);
      const placeholder = page.getByRole("status");
      await expect(placeholder).toBeVisible();
      const before = await placeholder.boundingBox();

      release();
      const cardLocator = page.locator('[data-slot="card"]');
      await expect(cardLocator).toBeVisible();
      const card = await cardLocator.boundingBox();
      expect(before).not.toBeNull();
      expect(card).not.toBeNull();
      expect(
        Math.abs((before?.height ?? 0) - (card?.height ?? 0)),
      ).toBeLessThan(8);
    });
  }
});
