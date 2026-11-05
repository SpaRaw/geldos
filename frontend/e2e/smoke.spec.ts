import { expect, test } from "@playwright/test";

import { apiOrigin } from "./origins.ts";
import { signUp } from "./session.ts";

test.beforeEach(async ({ page }) => {
  await signUp(page);
});

test("the installable app shell loads from the app host", async ({ page }) => {
  await page.goto("/");

  await expect(
    page.getByRole("heading", { level: 1, name: "Übersicht" }),
  ).toBeVisible();
  await expect(page.locator('link[rel="manifest"]')).toHaveAttribute(
    "href",
    "/manifest.webmanifest",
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

test("the app host lets the SPA reach only its API, like app.sparaw.de", async ({
  page,
}) => {
  const document = await page.goto("/");
  const csp = document?.headers()["content-security-policy"] ?? "";

  expect(csp).toContain(`connect-src 'self' ${apiOrigin};`);
  expect(csp).toContain("frame-ancestors 'none'");
  // signUp in beforeEach already ran register + login cross-origin (CORS, cookies, XSRF). The user shows up:
  await expect(
    page.getByRole("heading", { level: 1, name: "Übersicht" }),
  ).toBeVisible();
});
