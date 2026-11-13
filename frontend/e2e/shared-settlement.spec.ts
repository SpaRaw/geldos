import { randomUUID } from "node:crypto";

import type { Page } from "@playwright/test";

import { mainAccountId } from "./accounts.ts";
import { expect, test } from "./fixtures.ts";
import { createGroup } from "./groups.ts";
import { openGroupSettings, openSettlementSheet } from "./groupSettings.ts";

/** Books an equally split group expense through the sheet (the form's default split). */
async function bookExpense(
  page: Page,
  expense: { amount: string; category: string; description: string },
): Promise<void> {
  await page.getByRole("button", { name: "Buchung erfassen" }).click();
  const sheet = page.getByRole("dialog", { name: "Neue Gruppenbuchung" });
  await sheet.getByLabel("Betrag").fill(expense.amount);
  await sheet.getByRole("combobox", { name: /^Kategorie/u }).click();
  await page
    .getByPlaceholder("Kategorie suchen oder anlegen")
    .fill(expense.category);
  await page.getByRole("option", { name: /anlegen/u }).click();
  await expect(page.getByRole("listbox")).toBeHidden();
  await sheet.getByLabel("Beschreibung").fill(expense.description);
  await sheet.getByRole("button", { name: "Speichern" }).click();

  await expect(page.getByText("Buchung gespeichert.")).toBeVisible();
}

/** The payer opens the settlement sheet and marks the open payment as paid. */
async function markPaid(page: Page, to: string): Promise<void> {
  const sheet = await openSettlementSheet(page);
  const outgoing = sheet
    .getByRole("listitem")
    .filter({ hasText: `Du → ${to}` });

  await expect(outgoing).toContainText("45,00");
  await outgoing.getByRole("button", { name: "Als bezahlt markieren" }).click();
  await expect(outgoing).toContainText("Wartet auf Bestätigung");
}

/** The recipient opens the settlement sheet and confirms the receipt, which settles the group. */
async function confirmReceipt(page: Page, from: string): Promise<void> {
  const sheet = await openSettlementSheet(page);
  const incoming = sheet
    .getByRole("listitem")
    .filter({ hasText: `${from} → Du` });

  await expect(incoming).toContainText("Als bezahlt markiert");
  await incoming.getByRole("button", { name: "Erhalt bestätigen" }).click();
  await expect(page.getByText("Erhalt bestätigt.")).toBeVisible();
  await expect(sheet.getByText("Alles ausgeglichen")).toBeVisible();
}

/** A settled group shows no debt line any more. */
async function expectBalanceZero(page: Page, debt: RegExp): Promise<void> {
  await page.reload();
  const settings = await openGroupSettings(page);
  await expect(
    settings.getByRole("button", { name: "Ausgleichen" }),
  ).toBeVisible();
  await expect(settings.getByText(debt)).toHaveCount(0);
}

test.describe("shared expense settlement journey", () => {
  test("90 EUR equal split, payer is paid back, private accounts show expense, refund and share", async ({
    page,
    baseURL,
    loginAs,
    openSession,
    makeFriends,
  }) => {
    // Two browser sessions and a full settlement: slower than a single-user journey.
    test.slow();
    const origin = baseURL ?? "";
    // Categories are global: a unique name keeps parallel projects from finding each other's category.
    const category = `E2E ${randomUUID().slice(0, 8)}`;
    const description = `Miete ${randomUUID().slice(0, 8)}`;

    // API setup: users A and B, friends, shared account.
    const userA = await loginAs();
    const { page: pageB, user: userB } = await openSession();
    await makeFriends(userA, userB);
    const groupId = await createGroup({
      owner: page.context().request,
      origin,
      name: `Trip ${randomUUID().slice(0, 6)}`,
      friend: userB,
    });
    const mainA = await mainAccountId(page.context().request, origin);
    const mainB = await mainAccountId(pageB.context().request, origin);

    // A books 90 EUR; B sees what they owe A.
    await page.goto(`/shared/${String(groupId)}`);
    await bookExpense(page, { amount: "90", category, description });
    await expect(page.getByText("+45,00")).toBeVisible();
    await expect(
      (await openGroupSettings(page)).getByText(
        `${userB.username} schuldet dir 45,00`,
      ),
    ).toBeVisible();
    await pageB.goto(`/shared/${String(groupId)}`);
    await expect(pageB.getByText("−45,00")).toBeVisible();
    await expect(
      (await openGroupSettings(pageB)).getByText(
        `Du schuldest ${userA.username} 45,00`,
      ),
    ).toBeVisible();

    // B marks the payment as paid, A confirms the receipt, balances are 0.
    await markPaid(pageB, userA.username);
    await page.reload();
    await confirmReceipt(page, userB.username);
    await expectBalanceZero(page, /schuldet dir/u);
    await expectBalanceZero(pageB, /Du schuldest/u);

    // A: full amount as expense, then the 45 EUR payment as refund income.
    await page.goto(`/accounts/${String(mainA)}`);
    const rowsA = page.getByRole("group").getByRole("button");
    await expect(rowsA.filter({ hasText: description })).toContainText(
      "-90,00",
    );
    await expect(rowsA.filter({ hasText: "Rückerstattung" })).toContainText(
      "+45,00",
    );

    // B: the share is paid by the settlement payment, which is an expense.
    await pageB.goto(`/accounts/${String(mainB)}`);
    await expect(
      pageB
        .getByRole("group")
        .getByRole("button")
        .filter({ hasText: /^Ausgleich /u }),
    ).toContainText("-45,00");
  });
});
