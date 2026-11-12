import { randomUUID } from "node:crypto";

import { expect, test } from "./fixtures.ts";
import { createGroup } from "./groups.ts";
import { openGroupSettings, openSettlementSheet } from "./groupSettings.ts";

test.describe("settlement", () => {
  test("calculates the settlement, the payer marks it as paid and the recipient confirms the receipt", async ({
    page,
    baseURL,
    loginAs,
    openSession,
    makeFriends,
  }) => {
    // Categories are global: a unique name keeps parallel projects from finding each other's category.
    const category = `E2E ${randomUUID().slice(0, 8)}`;

    const owner = await loginAs();
    const { page: friendPage, user: friend } = await openSession();
    await makeFriends(owner, friend);
    const groupId = await createGroup({
      owner: page.context().request,
      origin: baseURL ?? "",
      name: `Trip ${randomUUID().slice(0, 6)}`,
      friend,
    });

    // The owner pays 10,00 for both, so the friend owes 5,00.
    await page.goto(`/shared/${String(groupId)}`);
    await page.getByRole("button", { name: "Buchung erfassen" }).click();
    const expense = page.getByRole("dialog", { name: "Neue Gruppenbuchung" });
    await expense.getByLabel("Betrag").fill("10");
    await expense.getByRole("combobox", { name: /^Kategorie/u }).click();
    await page.getByPlaceholder("Kategorie suchen oder anlegen").fill(category);
    await page.getByRole("option", { name: /anlegen/u }).click();
    await expect(page.getByRole("listbox")).toBeHidden();
    await expense.getByRole("button", { name: "Speichern" }).click();

    await expect(page.getByText("Buchung gespeichert.")).toBeVisible();
    await expect(page.getByText("+5,00")).toBeVisible();
    const settings = await openGroupSettings(page);
    await expect(
      settings.getByText(`${friend.username} schuldet dir 5,00`),
    ).toBeVisible();

    // The owner starts the settlement: the friend pays, so the owner waits for the payment.
    const ownerSheet = await openSettlementSheet(page);
    const incoming = ownerSheet
      .getByRole("listitem")
      .filter({ hasText: `${friend.username} → Du` });

    await expect(incoming).toContainText("5,00");
    await expect(incoming).toContainText("Wartet auf Zahlung");
    await expect(
      incoming.getByRole("button", { name: "Erhalt bestätigen" }),
    ).toBeDisabled();
    await page.keyboard.press("Escape");
    await expect(ownerSheet).toBeHidden();
    await page.keyboard.press("Escape");

    // The friend finds the same open payment (no second settlement) and marks it as paid.
    await friendPage.goto(`/shared/${String(groupId)}`);
    const friendSheet = await openSettlementSheet(friendPage);
    const outgoing = friendSheet
      .getByRole("listitem")
      .filter({ hasText: `Du → ${owner.username}` });

    await expect(outgoing).toContainText("5,00");
    await outgoing
      .getByRole("button", { name: "Als bezahlt markieren" })
      .click();

    await expect(outgoing).toContainText("Wartet auf Bestätigung");
    await expect(
      outgoing.getByRole("button", { name: "Als bezahlt markieren" }),
    ).toHaveCount(0);

    // The owner confirms the receipt, which settles the group.
    await openSettlementSheet(page);
    await expect(incoming).toContainText("Als bezahlt markiert");
    await incoming.getByRole("button", { name: "Erhalt bestätigen" }).click();

    await expect(page.getByText("Erhalt bestätigt.")).toBeVisible();
    await expect(ownerSheet.getByText("Alles ausgeglichen")).toBeVisible();
  });
});
