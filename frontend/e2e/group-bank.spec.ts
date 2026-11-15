import { randomUUID } from "node:crypto";

import { expect, test } from "./fixtures.ts";
import { openGroupSettings } from "./groupSettings.ts";

test.describe("group bank account", () => {
  test("creates a group with a bank account, pays in and sees the balance in the settings", async ({
    page,
    loginAs,
    openSession,
    makeFriends,
  }) => {
    const name = `Kasse ${randomUUID().slice(0, 6)}`;
    const owner = await loginAs();
    const { user: friend } = await openSession();
    await makeFriends(owner, friend);

    await page.goto("/shared");
    await page
      .getByRole("button", { name: "Gemeinschaftskonto erstellen" })
      .click();
    const dialog = page.getByRole("dialog");
    await dialog.getByLabel("Name").fill(name);
    await dialog.getByLabel(friend.username).check();
    await dialog.getByText("Ja", { exact: true }).click();
    await dialog.getByRole("button", { name: "Erstellen" }).click();

    await page.getByRole("link", { name: new RegExp(name, "u") }).click();
    const settings = await openGroupSettings(page);
    await settings.getByRole("button", { name: "Einzahlen" }).click();

    const sheet = page.getByRole("dialog", { name: "In die Kasse einzahlen" });
    await sheet.getByLabel("Betrag").fill("50");
    await sheet.getByRole("button", { name: "Speichern" }).click();

    await expect(page.getByText("Einzahlung gebucht.")).toBeVisible();
    await expect(settings.getByText("50,00 €", { exact: true })).toBeVisible();
  });
});
