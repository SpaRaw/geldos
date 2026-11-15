import { randomUUID } from "node:crypto";

import { expect, test } from "./fixtures.ts";
import { openGroupSettings } from "./groupSettings.ts";

test.describe("group creation", () => {
  test("creates a group through the UI with the shared bank account chosen, then edits it in the settings", async ({
    page,
    loginAs,
    openSession,
    makeFriends,
  }) => {
    const name = `Trip ${randomUUID().slice(0, 6)}`;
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

    // GEM-23: no default, so create stays disabled until the choice is made.
    const submit = dialog.getByRole("button", { name: "Erstellen" });
    await expect(submit).toBeDisabled();
    await dialog.getByText("Ja", { exact: true }).click();
    await expect(submit).toBeEnabled();
    await submit.click();

    await page.getByRole("link", { name: new RegExp(name, "u") }).click();
    const settings = await openGroupSettings(page);
    await expect(settings.getByRole("radio", { name: /^Ja/u })).toBeChecked();

    await settings.getByText("Nein", { exact: true }).click();
    await settings
      .getByRole("button", { name: "Einstellungen speichern" })
      .click();
    await expect(page.getByText("Einstellungen gespeichert.")).toBeVisible();

    const reopened = await openGroupSettings(page);
    await expect(reopened.getByRole("radio", { name: /^Nein/u })).toBeChecked();
  });
});
