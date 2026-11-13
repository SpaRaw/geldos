import { expect, test } from "@playwright/test";

import { openProfile, signUp } from "./session.ts";

test.describe("settings in the profile sheet", () => {
  test("stores language and PayPal.me name across a reload", async ({
    page,
  }) => {
    await signUp(page);
    const sheet = await openProfile(page);

    await sheet.getByLabel("PayPal.me-Name").fill("anna99");
    await expect(sheet.getByText("Link: paypal.me/anna99")).toBeVisible();
    await sheet.getByRole("button", { name: "Speichern" }).click();
    await expect(page.getByText("Einstellungen gespeichert.")).toBeVisible();

    // The UI switches language before the server answers. Reloading earlier
    // would abort the in-flight PATCH, so wait for the stored locale.
    const localeSaved = page.waitForResponse(
      (response) =>
        response.request().method() === "PATCH" &&
        response.url().endsWith("/settings") &&
        response.request().postData()?.includes('"locale":"en"') === true &&
        response.ok(),
    );
    await sheet.getByRole("button", { name: "English" }).click();
    await localeSaved;
    await expect(page.locator("html")).toHaveAttribute("lang", "en");

    // The server locale wins over whatever the browser remembered.
    await page.evaluate("localStorage.clear()");
    await page.reload();

    await expect(page.locator("html")).toHaveAttribute("lang", "en");
    const reopened = await openProfile(page);
    await expect(reopened.getByLabel("PayPal.me name")).toHaveValue("anna99");
  });

  test("returns focus to the avatar when the sheet closes with Escape", async ({
    page,
  }) => {
    await signUp(page);
    await openProfile(page);

    await page.keyboard.press("Escape");

    await expect(page.getByRole("dialog")).toBeHidden();
    await expect(
      page.getByRole("banner").getByRole("button", { name: "Profil öffnen" }),
    ).toBeFocused();
  });

  test("has no settings route or nav item", async ({ page }) => {
    await signUp(page);

    await expect(page.getByRole("link", { name: "Einstellungen" })).toHaveCount(
      0,
    );

    await page.goto("/settings");

    await expect(
      page.getByRole("heading", { level: 1, name: "Seite nicht gefunden" }),
    ).toBeVisible();
  });
});
