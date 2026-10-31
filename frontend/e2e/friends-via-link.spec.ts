import { z } from "zod";

import { expect, test } from "./fixtures.ts";

test.describe("friends via link", () => {
  test("A copies the link, B requests, A accepts, both see each other", async ({
    page,
    loginAs,
    openSession,
  }) => {
    // Pin the copy path: where the browser offers the share sheet the button says "Link teilen" instead.
    await page.addInitScript(() => {
      Object.defineProperty(navigator, "share", { value: undefined });
    });
    await page
      .context()
      .grantPermissions(["clipboard-read", "clipboard-write"]);

    const a = await loginAs();
    const b = await openSession();

    // A copies the friend link.
    await page.goto("/friends");
    await page.getByRole("link", { name: "Freund hinzufügen" }).click();
    await expect(
      page.getByRole("heading", { level: 1, name: "Freund hinzufügen" }),
    ).toBeVisible();
    await page.getByRole("button", { name: "Link kopieren" }).click();
    await expect(page.getByText("Link kopiert.")).toBeVisible();
    const link = new URL(
      z.string().parse(await page.evaluate("navigator.clipboard.readText()")),
    );
    expect(link.pathname).toMatch(/^\/f\/.+/u);

    // B opens that link and sends the request.
    await b.page.goto(`${link.pathname}${link.search}`);
    await expect(
      b.page.getByText(`Freundschaftsanfrage an ${a.username} senden?`),
    ).toBeVisible();
    await b.page.getByRole("button", { name: "Anfrage senden" }).click();
    await expect(b.page.getByRole("status")).toContainText("Anfrage gesendet");
    await b.page.getByRole("link", { name: "Zu den Freunden" }).click();
    await expect(b.page).toHaveURL(/\/friends$/u);

    // Not friends yet: A still has to confirm.
    await expect(
      b.page.getByRole("list", { name: "Gesendet" }).getByText(a.username),
    ).toBeVisible();
    await expect(b.page.getByText(/^Noch keine Freunde\./u)).toBeVisible();

    // A accepts.
    await page.goto("/friends");
    await expect(
      page.getByRole("list", { name: "Anfragen" }).getByText(b.user.username),
    ).toBeVisible();
    await page
      .getByRole("button", { name: `Anfrage von ${b.user.username} annehmen` })
      .click();
    await expect(
      page
        .getByRole("list", { name: "Deine Freunde" })
        .getByText(b.user.username),
    ).toBeVisible();

    // B sees A as friend after a reload.
    await b.page.reload();
    await expect(
      b.page.getByRole("list", { name: "Deine Freunde" }).getByText(a.username),
    ).toBeVisible();
  });

  test("makeFriends befriends two seeded users without the UI", async ({
    page,
    seedUser,
    loginAs,
    openSession,
    makeFriends,
  }) => {
    const a = await seedUser();
    const b = await seedUser();
    await makeFriends(a, b);

    await loginAs(a);
    const session = await openSession(b);

    await page.goto("/friends");
    await expect(
      page.getByRole("list", { name: "Deine Freunde" }).getByText(b.username),
    ).toBeVisible();

    await session.page.goto("/friends");
    await expect(
      session.page
        .getByRole("list", { name: "Deine Freunde" })
        .getByText(a.username),
    ).toBeVisible();
  });
});
