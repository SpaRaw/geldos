import { randomUUID } from "node:crypto";

import { expect } from "@playwright/test";

import { mainAccountId } from "./accounts.ts";
import { test } from "./fixtures.ts";
import { api } from "./origins.ts";
import { csrfHeaders } from "./session.ts";

test.describe("payment method (TRA-06)", () => {
  test("books an old paper receipt with its card ending and shows card and date", async ({
    page,
    loginAs,
    baseURL,
  }) => {
    const category = `E2E ${randomUUID().slice(0, 8)}`;
    const origin = baseURL ?? "";
    await loginAs();
    const mainId = await mainAccountId(page.request, origin);
    const digits = await page.request.put(
      api(`/api/v1/accounts/${String(mainId)}/card-digits`),
      {
        headers: await csrfHeaders(page.request, origin),
        data: { card_digits: ["4711"] },
      },
    );
    expect(digits.ok()).toBe(true);

    await page.goto("/");
    await page.getByRole("button", { name: "Buchung erfassen" }).click();
    const sheet = page.getByRole("dialog", { name: "Neue Transaktion" });
    await expect(sheet.getByRole("radio", { name: "Bar" })).toBeChecked();

    // An old receipt: more than six months back, paid with the card.
    await sheet.getByLabel("Betrag").fill("23,40");
    await sheet.getByLabel("Datum").fill("2025-03-14");
    await sheet.getByRole("combobox", { name: /^Kategorie/u }).click();
    await page.getByPlaceholder("Kategorie suchen oder anlegen").fill(category);
    await page.getByRole("option", { name: /anlegen/u }).click();
    await expect(
      sheet.getByRole("combobox", { name: `Kategorie: ${category}` }),
    ).toBeVisible();
    await sheet.getByRole("radio", { name: "Karte 4711" }).click();
    await sheet.getByRole("button", { name: "Speichern" }).click();
    await expect(page.getByText("Transaktion gespeichert.")).toBeVisible();

    await page.goto(`/accounts/${String(mainId)}`);
    await page.getByLabel("Von").fill("2025-03-01");
    const group = page.getByRole("group", { name: /14\. M/u });
    await expect(group).toBeVisible();
    const row = group.getByRole("listitem").filter({ hasText: category });
    await expect(row).toContainText("Karte 4711");
    await expect(row).toContainText("-23,40");
  });
});
