import { expect } from "@playwright/test";

import { test } from "./fixtures.ts";
import { csrfHeaders } from "./session.ts";

test.describe("transfer between accounts", () => {
  test("moves money from the main account to another account and updates both balances", async ({
    page,
    loginAs,
    baseURL,
  }) => {
    const origin = baseURL ?? "";
    await loginAs();
    const created = await page.request.post("/api/v1/accounts", {
      headers: await csrfHeaders(page.request, origin),
      data: { name: "Sparbuch", opening_balance_cents: 10000 },
    });
    expect(created.status()).toBe(201);

    await page.goto("/accounts");
    const list = page.getByRole("list", { name: "Konten" });
    await expect(
      list.getByRole("listitem").filter({ hasText: "Sparbuch" }),
    ).toContainText("100,00");

    await page.getByRole("button", { name: "Umbuchen" }).click();
    const sheet = page.getByRole("dialog", { name: "Umbuchen" });
    await expect(sheet.getByLabel("Betrag")).toBeFocused();
    await expect(
      sheet
        .getByRole("radiogroup", { name: "Von" })
        .getByRole("radio", { checked: true }),
    ).toHaveCount(1);

    await sheet.getByLabel("Betrag").fill("25,50");
    await sheet
      .getByRole("radiogroup", { name: "Nach" })
      .getByRole("radio", { name: "Sparbuch" })
      .click();
    await sheet.getByRole("button", { name: "Speichern" }).click();

    await expect(page.getByText("Umbuchung gespeichert.")).toBeVisible();
    await expect(sheet).toBeHidden();
    await expect(
      list.getByRole("listitem").filter({ hasText: "Sparbuch" }),
    ).toContainText("125,50");
    await expect(
      list.getByRole("listitem").filter({ hasText: "Hauptkonto" }),
    ).toContainText("-25,50");
    await expect(page.getByTestId("accounts-total")).toContainText("100,00");
  });
});
