import { expect, test } from "@playwright/test";

import { signUp } from "./session.ts";

test.describe("settings page", () => {
  test("stores language and PayPal.me name across a reload", async ({
    page,
  }) => {
    await signUp(page);
    await page.goto("/settings");

    await page.getByLabel("PayPal.me-Name").fill("anna99");
    await expect(page.getByText("Link: paypal.me/anna99")).toBeVisible();
    await page.getByRole("button", { name: "Speichern" }).click();
    await expect(page.getByText("Einstellungen gespeichert.")).toBeVisible();

    await page.getByRole("combobox", { name: "Sprache" }).click();
    await page.getByRole("option", { name: "English" }).click();
    await expect(page.locator("html")).toHaveAttribute("lang", "en");

    // The server locale wins over whatever the browser remembered.
    await page.evaluate("localStorage.clear()");
    await page.reload();

    await expect(page.locator("html")).toHaveAttribute("lang", "en");
    await expect(page.getByLabel("PayPal.me name")).toHaveValue("anna99");
  });
});
