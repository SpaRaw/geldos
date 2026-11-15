import { randomUUID } from "node:crypto";

import { expect, test } from "./fixtures.ts";
import { createGroup } from "./groups.ts";
import { openGroupSettings } from "./groupSettings.ts";

test.describe("group cards (GEM-24)", () => {
  test("adds a card with a holder in group settings and shows it after a reload", async ({
    page,
    baseURL,
    loginAs,
    openSession,
    makeFriends,
  }) => {
    const owner = await loginAs();
    const { user: friend } = await openSession();
    await makeFriends(owner, friend);
    const groupId = await createGroup({
      owner: page.context().request,
      origin: baseURL ?? "",
      name: `Karten ${randomUUID().slice(0, 6)}`,
      friend,
      hasBankAccount: true,
    });

    await page.goto(`/shared/${String(groupId)}`);
    const sheet = await openGroupSettings(page);
    await sheet.getByLabel("Letzte 4 Ziffern").fill("4711");
    await sheet.getByLabel("Karteninhaber", { exact: true }).selectOption({
      label: friend.username,
    });
    await sheet.getByRole("button", { name: "Karte hinzufügen" }).click();
    await sheet.getByRole("button", { name: "Karten speichern" }).click();
    await expect(page.getByText("Karten gespeichert.")).toBeVisible();

    await page.reload();
    const reopened = await openGroupSettings(page);
    const list = reopened.getByRole("list", { name: "Gruppenkarten" });
    await expect(list).toContainText("••••4711");
    await expect(
      list.getByLabel("Karteninhaber von ••••4711").locator("option:checked"),
    ).toHaveText(friend.username);
  });
});
