import { expect } from "@playwright/test";

import { test } from "./fixtures.ts";

test.describe("quick-add transaction", () => {
  test("books an expense from the dashboard in three steps and updates the balance", async ({
    page,
    loginAs,
  }) => {
    await loginAs();
    await page.goto("/");
    await expect(page.getByTestId("dashboard-balance")).toContainText("0,00");

    // Step 1: tap +.
    await page.getByRole("button", { name: "Transaktion hinzufügen" }).click();
    const sheet = page.getByRole("dialog", { name: "Neue Transaktion" });
    await expect(sheet.getByLabel("Betrag")).toBeFocused();
    await expect(sheet.getByLabel("Konto")).not.toHaveValue("");

    // Step 2: fill the sheet.
    await sheet.getByLabel("Betrag").fill("12,50");
    await sheet.getByRole("combobox", { name: /^Kategorie/u }).click();
    await page
      .getByPlaceholder("Kategorie suchen oder anlegen")
      .fill("E2E Food");
    await page.getByRole("option", { name: /anlegen/u }).click();

    // Step 3: save.
    await sheet.getByRole("button", { name: "Speichern" }).click();

    await expect(page.getByText("Transaktion gespeichert.")).toBeVisible();
    await expect(sheet).toBeHidden();
    await expect(page.getByTestId("dashboard-balance")).toContainText("-12,50");
  });
});
