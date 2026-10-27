import { expect, test, type Locator, type Page } from "@playwright/test";

import { signUp } from "./session.ts";

test.beforeEach(async ({ page }) => {
  await signUp(page);
});

function switcher(page: Page): Locator {
  return page
    .getByRole("banner")
    .getByRole("group", { name: /^(Sprache|Language)$/u });
}

test.describe("language switch", () => {
  test("starts in German, switches to English and keeps it after reload", async ({
    page,
  }) => {
    await page.goto("/");

    await expect(page.locator("html")).toHaveAttribute("lang", "de");
    await expect(switcher(page)).toHaveAccessibleName("Sprache");
    await expect(
      switcher(page).getByRole("button", { name: "Deutsch" }),
    ).toHaveAttribute("aria-pressed", "true");

    await switcher(page).getByRole("button", { name: "English" }).click();

    await expect(page.locator("html")).toHaveAttribute("lang", "en");
    await expect(switcher(page)).toHaveAccessibleName("Language");
    await expect(
      switcher(page).getByRole("button", { name: "English" }),
    ).toHaveAttribute("aria-pressed", "true");
    await expect(
      switcher(page).getByRole("button", { name: "Deutsch" }),
    ).toHaveAttribute("aria-pressed", "false");

    await page.reload();

    await expect(page.locator("html")).toHaveAttribute("lang", "en");
    await expect(switcher(page)).toHaveAccessibleName("Language");
    await expect(
      switcher(page).getByRole("button", { name: "English" }),
    ).toHaveAttribute("aria-pressed", "true");
  });

  test("sets the page title per route and follows the language", async ({
    page,
  }) => {
    await page.goto("/");
    await expect(page).toHaveTitle("Übersicht · Geldos");

    await page.goto("/settings");
    await expect(page).toHaveTitle("Einstellungen · Geldos");

    await switcher(page).getByRole("button", { name: "English" }).click();
    await expect(page).toHaveTitle("Settings · Geldos");
  });
});
