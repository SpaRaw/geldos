import { randomUUID } from "node:crypto";

import { expect } from "@playwright/test";

import { mainAccountId } from "./accounts.ts";
import { test } from "./fixtures.ts";

test.describe("quick-add transaction", () => {
  test("books an expense from the dashboard in three steps and updates the balance", async ({
    page,
    loginAs,
    baseURL,
  }) => {
    // Categories are global: a unique name keeps parallel projects from finding each other's category.
    const category = `E2E ${randomUUID().slice(0, 8)}`;
    await loginAs();
    await page.goto("/");
    await expect(page.getByTestId("dashboard-balance")).toContainText("0,00");

    // Step 1: tap +.
    await page.getByRole("button", { name: "Buchung erfassen" }).click();
    const sheet = page.getByRole("dialog", { name: "Neue Transaktion" });
    await expect(sheet.getByLabel("Betrag")).toBeFocused();
    await expect(
      sheet
        .getByRole("radiogroup", { name: "Konto" })
        .getByRole("radio", { checked: true }),
    ).toHaveCount(1);

    // Step 2: fill the sheet.
    await sheet.getByLabel("Betrag").fill("12,50");
    await sheet.getByRole("combobox", { name: /^Kategorie/u }).click();
    await page.getByPlaceholder("Kategorie suchen oder anlegen").fill(category);
    await page.getByRole("option", { name: /anlegen/u }).click();

    await expect(
      sheet.getByRole("combobox", { name: `Kategorie: ${category}` }),
    ).toBeVisible();
    await expect(page.getByRole("listbox")).toBeHidden();

    // Step 3: save.
    await sheet.getByRole("button", { name: "Speichern" }).click();

    await expect(page.getByText("Transaktion gespeichert.")).toBeVisible();
    await expect(sheet).toBeHidden();
    await expect(page.getByTestId("dashboard-balance")).toContainText("-12,50");

    // The booking is on the main account's detail page and moved its balance.
    const mainId = await mainAccountId(page.request, baseURL ?? "");
    await page.goto(`/accounts/${String(mainId)}`);
    await expect(
      page.getByRole("heading", { level: 2, name: "Hauptkonto" }),
    ).toBeVisible();
    const row = page.getByRole("listitem").filter({ hasText: category });
    await expect(row).toContainText("Ausgabe");
    await expect(row).toContainText("-12,50");
    // No role or label exposes the header balance, and the row repeats the same amount text.
    await expect(page.getByTestId("account-balance")).toContainText("-12,50");
  });
});
