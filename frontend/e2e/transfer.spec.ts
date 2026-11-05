import { expect } from "@playwright/test";
import { z } from "zod";

import { test } from "./fixtures.ts";
import { csrfHeaders } from "./session.ts";
import { api } from "./origins.ts";

const createdSchema = z.object({ data: z.object({ id: z.number() }) });

test.describe("transfer between accounts", () => {
  test("moves money from the main account to another account and updates both balances", async ({
    page,
    loginAs,
    baseURL,
  }) => {
    const origin = baseURL ?? "";
    await loginAs();
    const created = await page.request.post(api("/api/v1/accounts"), {
      headers: await csrfHeaders(page.request, origin),
      data: { name: "Sparbuch", opening_balance_cents: 10000 },
    });
    expect(created.status()).toBe(201);

    await page.goto("/accounts");
    const list = page.getByRole("list", { name: "Konten" });
    await expect(
      list.getByRole("listitem").filter({ hasText: "Sparbuch" }),
    ).toContainText("100,00");

    await page.getByRole("button", { name: "Umbuchung" }).click();
    const sheet = page.getByRole("dialog", { name: "Neue Transaktion" });
    await expect(sheet.getByRole("radio", { name: "Umbuchung" })).toBeChecked();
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

    await expect(page.getByText("Transaktion gespeichert.")).toBeVisible();
    await expect(sheet).toBeHidden();
    await expect(
      list.getByRole("listitem").filter({ hasText: "Sparbuch" }),
    ).toContainText("125,50");
    await expect(
      list.getByRole("listitem").filter({ hasText: "Hauptkonto" }),
    ).toContainText("-25,50");
    await expect(page.getByTestId("accounts-total")).toContainText("100,00");
  });

  test("the FAB on a savings-goal account opens Umbuchung into that account", async ({
    page,
    loginAs,
    baseURL,
  }) => {
    const origin = baseURL ?? "";
    await loginAs();
    const created = await page.request.post(api("/api/v1/accounts"), {
      headers: await csrfHeaders(page.request, origin),
      data: { name: "Urlaubskasse" },
    });
    const { id } = createdSchema.parse(await created.json()).data;
    const goal = await page.request.post(api("/api/v1/savings-goals"), {
      headers: await csrfHeaders(page.request, origin),
      data: {
        account_id: id,
        name: "Urlaub",
        target_cents: 100000,
        monthly_rate_cents: 0,
        ends_on: "2099-12-31",
      },
    });
    expect(goal.status()).toBe(201);

    // The shell reads the goals when the account page opens; the FAB needs them.
    const goalsLoaded = page.waitForResponse("**/api/v1/savings-goals?*");
    await page.goto(`/accounts/${String(id)}`);
    await goalsLoaded;
    await page.getByRole("button", { name: "Buchung erfassen" }).click();
    const sheet = page.getByRole("dialog", { name: "Neue Transaktion" });

    await expect(sheet.getByRole("radio", { name: "Umbuchung" })).toBeChecked();
    await expect(
      sheet
        .getByRole("radiogroup", { name: "Nach" })
        .getByRole("radio", { name: "Urlaubskasse" }),
    ).toBeChecked();
  });
});
