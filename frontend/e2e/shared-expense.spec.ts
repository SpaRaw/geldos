import { randomUUID } from "node:crypto";

import { expect, test } from "./fixtures.ts";
import { createGroup } from "./groups.ts";
import { openGroupSettings } from "./groupSettings.ts";

test.describe("shared expense", () => {
  test("books a group expense with a typed split, shows balances, and only the booker can delete it", async ({
    page,
    baseURL,
    loginAs,
    openSession,
    makeFriends,
  }) => {
    // Categories are global: a unique name keeps parallel projects from finding each other's category.
    const category = `E2E ${randomUUID().slice(0, 8)}`;
    const description = `Essen ${randomUUID().slice(0, 8)}`;

    const owner = await loginAs();
    const { page: friendPage, user: friend } = await openSession();
    await makeFriends(owner, friend);
    const groupId = await createGroup({
      owner: page.context().request,
      origin: baseURL ?? "",
      name: `Trip ${randomUUID().slice(0, 6)}`,
      friend,
    });

    // Step 1: tap + on the group screen.
    await page.goto(`/shared/${String(groupId)}`);
    await page.getByRole("button", { name: "Buchung erfassen" }).click();
    const sheet = page.getByRole("dialog", { name: "Neue Gruppenbuchung" });

    // Step 2: amount, category, a typed split that must add up before it can be saved.
    await sheet.getByLabel("Betrag").fill("10");
    await sheet.getByRole("combobox", { name: /^Kategorie/u }).click();
    await page.getByPlaceholder("Kategorie suchen oder anlegen").fill(category);
    await page.getByRole("option", { name: /anlegen/u }).click();
    await expect(page.getByRole("listbox")).toBeHidden();
    await sheet.getByLabel("Beschreibung").fill(description);
    await sheet.getByRole("radio", { name: "Beträge" }).click();
    await sheet.getByRole("textbox", { name: "Du" }).fill("7");

    await expect(sheet.getByRole("status")).toContainText("noch 3,00");
    await expect(
      sheet.getByRole("button", { name: "Speichern" }),
    ).toBeDisabled();

    await sheet.getByRole("textbox", { name: friend.username }).fill("3");

    await expect(sheet.getByRole("status")).toContainText("✓");

    // Step 3: save.
    await sheet.getByRole("button", { name: "Speichern" }).click();

    await expect(page.getByText("Buchung gespeichert.")).toBeVisible();
    await expect(sheet).toBeHidden();
    const row = page
      .getByRole("list", { name: "Buchungen" })
      .getByRole("listitem")
      .filter({ hasText: description });

    await expect(row).toContainText("Du hast bezahlt");
    await expect(row).toContainText("Bar");
    await expect(row).toContainText("Dein Anteil 7,00");
    // GEM-05/06: the net shows in the title row, the debt line lives in the group settings.
    await expect(page.getByText("+3,00")).toBeVisible();
    const settings = await openGroupSettings(page);
    await expect(
      settings.getByText(`${friend.username} schuldet dir 3,00`),
    ).toBeVisible();
    await page.keyboard.press("Escape");
    await expect(settings).toBeHidden();

    // The other member sees the entry but cannot change it.
    await friendPage.goto(`/shared/${String(groupId)}`);
    const friendRow = friendPage
      .getByRole("list", { name: "Buchungen" })
      .getByRole("listitem")
      .filter({ hasText: description });

    await expect(friendRow).toContainText("Dein Anteil 3,00");
    await expect(
      friendRow.getByRole("button", { name: /^Buchung bearbeiten/u }),
    ).toHaveCount(0);

    // The booker deletes it after a confirmation.
    await row
      .getByRole("button", { name: `Buchung bearbeiten: ${description}` })
      .click();
    // The dialog title changes to the delete question on the first click, so the dialog is found by role only.
    const edit = page.getByRole("dialog");
    await edit.getByRole("button", { name: "Löschen" }).click();
    await edit.getByRole("button", { name: "Löschen" }).click();

    await expect(page.getByText("Buchung gelöscht.")).toBeVisible();
    await expect(row).toHaveCount(0);
  });
});
