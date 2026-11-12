import { randomUUID } from "node:crypto";

import type { APIRequestContext, Page } from "@playwright/test";
import { z } from "zod";

import { mainAccountId } from "./accounts.ts";
import { expect, test } from "./fixtures.ts";
import { createGroup } from "./groups.ts";
import { openGroupSettings } from "./groupSettings.ts";
import { api } from "./origins.ts";
import { csrfHeaders } from "./session.ts";

const accountsSchema = z.object({
  data: z.array(z.object({ id: z.number(), balance_cents: z.number() })),
});
const rowsSchema = z.object({ data: z.array(z.object({ id: z.number() })) });

/** The private balance as the API reports it: a formatted amount on screen would also match other rows. */
async function balanceOf(
  request: APIRequestContext,
  origin: string,
  accountId: number,
): Promise<number> {
  const response = await request.get(api("/api/v1/accounts"), {
    headers: await csrfHeaders(request, origin),
  });
  const account = accountsSchema
    .parse(await response.json())
    .data.find((candidate) => candidate.id === accountId);
  if (account === undefined) {
    throw new Error(`Account ${String(accountId)} not found`);
  }

  return account.balance_cents;
}

async function privateRows(
  request: APIRequestContext,
  origin: string,
  accountId: number,
): Promise<number> {
  const response = await request.get(
    api(`/api/v1/accounts/${String(accountId)}/transactions`),
    { headers: await csrfHeaders(request, origin) },
  );

  return rowsSchema.parse(await response.json()).data.length;
}

async function contribute(page: Page, amount: string): Promise<void> {
  await page.getByRole("button", { name: "Einzahlen" }).click();
  const sheet = page.getByRole("dialog", { name: "In die Kasse einzahlen" });
  await sheet.getByLabel("Betrag").fill(amount);
  await sheet.getByRole("button", { name: "Speichern" }).click();

  await expect(page.getByText("Einzahlung gebucht.")).toBeVisible();
  await expect(sheet).toBeHidden();
}

/** Books an equally split group expense through the sheet, by the pot if `fromPot` is set. */
async function bookExpense(
  page: Page,
  expense: {
    readonly amount: string;
    readonly category: string;
    readonly fromPot: boolean;
  },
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
  await sheet.getByLabel("Beschreibung").fill(expense.category);
  if (expense.fromPot) {
    await sheet.getByRole("radio", { name: "Kasse" }).click();
  }
  await sheet.getByRole("button", { name: "Speichern" }).click();

  await expect(page.getByText("Buchung gespeichert.").first()).toBeVisible();
  await expect(sheet).toBeHidden();
}

test.describe("shared pot journey", () => {
  test("rent from the pot creates no debt, groceries on a private card do", async ({
    page,
    baseURL,
    loginAs,
    openSession,
    makeFriends,
  }) => {
    // Two browser sessions and a long journey: slower than a single-user one.
    test.slow();
    const origin = baseURL ?? "";
    // Categories are global: unique names keep parallel projects apart.
    const rent = `Miete ${randomUUID().slice(0, 8)}`;
    const groceries = `Lebensmittel ${randomUUID().slice(0, 8)}`;

    const userA = await loginAs();
    const { page: pageB, user: userB } = await openSession();
    await makeFriends(userA, userB);
    const groupId = await createGroup({
      owner: page.context().request,
      origin,
      name: `Zuhause ${randomUUID().slice(0, 6)}`,
      friend: userB,
    });
    const requestA = page.context().request;
    const requestB = pageB.context().request;
    const mainA = await mainAccountId(requestA, origin);
    const mainB = await mainAccountId(requestB, origin);

    // A switches the pot on.
    await page.goto(`/shared/${String(groupId)}`);
    await page.getByRole("button", { name: "Kasse aktivieren" }).click();
    await page
      .getByRole("dialog", { name: "Gemeinschaftskasse aktivieren" })
      .getByRole("button", { name: "Aktivieren" })
      .click();
    await expect(page.getByText("Kasse aktiviert.")).toBeVisible();

    // Both contribute 1000 EUR: each private balance -1000, pot 2000.
    await contribute(page, "1000");
    await pageB.goto(`/shared/${String(groupId)}`);
    await contribute(pageB, "1000");
    expect(await balanceOf(requestA, origin, mainA)).toBe(-100_000);
    expect(await balanceOf(requestB, origin, mainB)).toBe(-100_000);
    await page.reload();
    await expect(page.getByText(/^2\.000,00\s€$/u)).toBeVisible();

    // Rent from the pot: pot 800, no private row, no debt.
    await bookExpense(page, { amount: "1200", category: rent, fromPot: true });
    await expect(page.getByText(/^800,00\s€$/u)).toBeVisible();
    const noDebt = await openGroupSettings(page);
    await expect(noDebt.getByText(/schuldet dir/u)).toHaveCount(0);
    await page.keyboard.press("Escape");
    await expect(noDebt).toBeHidden();
    expect(await privateRows(requestA, origin, mainA)).toBe(1);
    expect(await balanceOf(requestA, origin, mainA)).toBe(-100_000);

    // Groceries on a private card: A pays, B owes half.
    await bookExpense(page, {
      amount: "100",
      category: groceries,
      fromPot: false,
    });
    const debtA = await openGroupSettings(page);
    await expect(
      debtA.getByText(`${userB.username} schuldet dir 50,00`),
    ).toBeVisible();
    await page.keyboard.press("Escape");
    await expect(debtA).toBeHidden();
    await expect(page.getByText(/^800,00\s€$/u)).toBeVisible();
    expect(await balanceOf(requestA, origin, mainA)).toBe(-110_000);
    await pageB.reload();
    await expect(
      (await openGroupSettings(pageB)).getByText(
        `Du schuldest ${userA.username} 50,00`,
      ),
    ).toBeVisible();

    // A's dashboard: own shares in the chart, contribution in free money.
    await page.goto("/");
    await expect(page.getByTestId("dashboard-free")).toHaveText(
      /^-1\.050,00\s€$/u,
    );
    await expect(page.getByText("Einzahlungen Kasse")).toBeVisible();
    await expect(
      page.getByRole("listitem").filter({ hasText: rent }),
    ).toContainText("600,00");
    await expect(
      page.getByRole("listitem").filter({ hasText: groceries }),
    ).toContainText("50,00");
  });
});
