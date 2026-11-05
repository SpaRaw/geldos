import { randomUUID } from "node:crypto";

import { expect } from "@playwright/test";

import { mainAccountId } from "./accounts.ts";
import { artisan } from "./artisan.ts";
import { test } from "./fixtures.ts";

// The scheduler books up to "today" in Europe/Berlin; the form's default start is the browser's today.
test.use({ timezoneId: "Europe/Berlin" });

test.describe("recurring transaction", () => {
  test("a monthly rule starting today is booked by the scheduler and appears in the account list", async ({
    page,
    loginAs,
    baseURL,
  }) => {
    // Seeding, the sheet flow and a docker exec of artisan together outlast the 30 s default under parallel workers.
    test.slow();
    // Categories are global: a unique name keeps parallel projects from finding each other's category.
    const category = `E2E ${randomUUID().slice(0, 8)}`;
    const description = `Miete ${randomUUID().slice(0, 8)}`;
    await loginAs();
    await page.goto("/");

    await page.getByRole("button", { name: "Buchung erfassen" }).click();
    const sheet = page.getByRole("dialog", { name: "Neue Transaktion" });
    await sheet.getByLabel("Betrag").fill("42,00");
    await sheet.getByRole("combobox", { name: /^Kategorie/u }).click();
    await page.getByPlaceholder("Kategorie suchen oder anlegen").fill(category);
    await page.getByRole("option", { name: /anlegen/u }).click();
    await expect(page.getByRole("listbox")).toBeHidden();
    await sheet.getByLabel("Beschreibung").fill(description);
    await sheet
      .getByRole("switch", { name: "Automatisch wiederholen" })
      .click();
    await sheet.getByRole("button", { name: "Speichern" }).click();
    await expect(
      page.getByText("Wiederkehrende Buchung angelegt."),
    ).toBeVisible();
    await expect(sheet).toBeHidden();

    const mainId = await mainAccountId(page.request, baseURL ?? "");
    const detail = `/accounts/${String(mainId)}`;
    await page.goto(detail);
    await expect(
      page.getByRole("heading", { level: 2, name: "Hauptkonto" }),
    ).toBeVisible();
    // No "nothing booked yet" check: the command books every user's rules, so a parallel test's run may book this one first.
    const output = await artisan("ledger:generate-recurring");
    expect(output).toMatch(/Booked \d+ recurring transaction/u);

    await page.goto(detail);
    const row = page.getByRole("listitem").filter({ hasText: description });
    await expect(row).toContainText("-42,00");
  });
});
