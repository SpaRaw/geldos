import { randomUUID } from "node:crypto";

import { mainAccountId } from "./accounts.ts";
import { expect, test } from "./fixtures.ts";
import { createGroup } from "./groups.ts";
import { api } from "./origins.ts";
import { csrfHeaders } from "./session.ts";

test.describe("group payment method (TRA-07)", () => {
  test("books with a member's private card, which fixes the payer, and defaults to it next time", async ({
    page,
    baseURL,
    loginAs,
    openSession,
    makeFriends,
  }) => {
    const origin = baseURL ?? "";
    const category = `E2E ${randomUUID().slice(0, 8)}`;
    const owner = await loginAs();
    const { page: friendPage, user: friend } = await openSession();
    await makeFriends(owner, friend);
    const mainId = await mainAccountId(friendPage.request, origin);
    const digits = await friendPage.request.put(
      api(`/api/v1/accounts/${String(mainId)}/card-digits`),
      {
        headers: await csrfHeaders(friendPage.request, origin),
        data: { card_digits: ["9876"] },
      },
    );
    expect(digits.ok()).toBe(true);
    const groupId = await createGroup({
      owner: page.context().request,
      origin,
      name: `Trip ${randomUUID().slice(0, 6)}`,
      friend,
    });

    await page.goto(`/shared/${String(groupId)}`);
    await page.getByRole("button", { name: "Buchung erfassen" }).click();
    const sheet = page.getByRole("dialog", { name: "Neue Gruppenbuchung" });
    const card = `9876 – ${friend.username} privat`;
    await sheet.getByRole("radio", { name: card }).click();

    await expect(
      sheet.getByRole("radiogroup", { name: "Bezahlt von" }),
    ).toHaveCount(0);
    await sheet.getByLabel("Betrag").fill("12");
    await sheet.getByRole("combobox", { name: /^Kategorie/u }).click();
    await page.getByPlaceholder("Kategorie suchen oder anlegen").fill(category);
    await page.getByRole("option", { name: /anlegen/u }).click();
    // Creating the category is a request: save only once the popover closed with it picked.
    await expect(page.getByRole("listbox")).toBeHidden();
    await sheet.getByRole("button", { name: "Speichern" }).click();

    await expect(page.getByText("Buchung gespeichert.")).toBeVisible();
    const list = page.getByRole("list", { name: "Buchungen" });
    await expect(list).toContainText(`${friend.username} hat bezahlt`);
    await expect(list).toContainText(card);

    await page.getByRole("button", { name: "Buchung erfassen" }).click();
    await expect(
      page
        .getByRole("dialog", { name: "Neue Gruppenbuchung" })
        .getByRole("radio", { name: card }),
    ).toBeChecked();
  });
});
