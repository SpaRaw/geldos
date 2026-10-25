import { expect, test } from "@playwright/test";

import { signUp } from "./session.ts";

test.beforeEach(async ({ page }) => {
  await signUp(page);
});

test("the installable app shell loads from Laravel", async ({ page }) => {
  await page.goto("/");

  await expect(
    page.getByRole("heading", { level: 1, name: "Übersicht" }),
  ).toBeVisible();
  await expect(page.locator('link[rel="manifest"]')).toHaveAttribute(
    "href",
    "/spa/manifest.webmanifest",
  );
});

test("client-side deep links are served by the SPA fallback", async ({
  page,
}) => {
  await page.goto("/does-not-exist");

  await expect(
    page.getByRole("heading", { name: "Seite nicht gefunden" }),
  ).toBeVisible();
});
