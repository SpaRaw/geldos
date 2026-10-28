import { expect, test, type Locator, type Page } from "@playwright/test";

import { openProfile, signUp } from "./session.ts";

test.beforeEach(async ({ page }) => {
  await signUp(page);
});

/** The language switcher lives in the profile sheet. */
async function switcher(page: Page): Promise<Locator> {
  const sheet = page.getByRole("dialog");
  if (!(await sheet.isVisible())) {
    await openProfile(page);
  }

  return sheet.getByRole("group", { name: /^(Sprache|Language)$/u });
}

test.describe("language switch", () => {
  test("starts in German, switches to English and keeps it after reload", async ({
    page,
  }) => {
    await page.goto("/");

    await expect(page.locator("html")).toHaveAttribute("lang", "de");
    await expect(await switcher(page)).toHaveAccessibleName("Sprache");
    await expect(
      (await switcher(page)).getByRole("button", { name: "Deutsch" }),
    ).toHaveAttribute("aria-pressed", "true");

    await (
      await switcher(page)
    )
      .getByRole("button", { name: "English" })
      .click();

    await expect(page.locator("html")).toHaveAttribute("lang", "en");
    await expect(await switcher(page)).toHaveAccessibleName("Language");
    await expect(
      (await switcher(page)).getByRole("button", { name: "English" }),
    ).toHaveAttribute("aria-pressed", "true");
    await expect(
      (await switcher(page)).getByRole("button", { name: "Deutsch" }),
    ).toHaveAttribute("aria-pressed", "false");

    await page.reload();

    await expect(page.locator("html")).toHaveAttribute("lang", "en");
    await expect(await switcher(page)).toHaveAccessibleName("Language");
    await expect(
      (await switcher(page)).getByRole("button", { name: "English" }),
    ).toHaveAttribute("aria-pressed", "true");
  });

  test("sets the page title per route and follows the language", async ({
    page,
  }) => {
    await page.goto("/");
    await expect(page).toHaveTitle("Übersicht · Geldos");

    await page.goto("/accounts");
    await expect(page).toHaveTitle("Konten · Geldos");

    await (
      await switcher(page)
    )
      .getByRole("button", { name: "English" })
      .click();
    await expect(page).toHaveTitle("Accounts · Geldos");
  });
});
