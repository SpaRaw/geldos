import { expect, test } from "./fixtures.ts";
import { password } from "./session.ts";
import { api } from "./origins.ts";

test.describe("friend link landing", () => {
  test("a signed-in visitor sends a request that the owner accepts", async ({
    page,
    browser,
    baseURL,
    loginAs,
    seedUser,
  }) => {
    const origin = baseURL ?? "";
    const ownerContext = await browser.newContext({ baseURL: origin });
    const ownerPage = await ownerContext.newPage();
    const owner = await seedUser();
    await ownerPage.goto("/login");
    await ownerPage.getByLabel("E-Mail-Adresse").fill(owner.email);
    await ownerPage.getByLabel("Passwort").fill(password);
    await ownerPage.getByRole("button", { name: "Anmelden" }).click();
    await expect(
      ownerPage.getByRole("heading", { level: 1, name: "Übersicht" }),
    ).toBeVisible();

    const link = await ownerPage.request.get(api("/api/v1/friend-link"), {
      headers: {
        Accept: "application/json",
        Origin: origin,
        Referer: `${origin}/`,
      },
    });
    expect(link.status(), await link.text()).toBe(200);
    const { url } = parseLink(await link.json());

    const visitor = await loginAs();
    await page.goto(new URL(url).pathname);

    await expect(
      page.getByRole("heading", { level: 1, name: "Freundschaftsanfrage" }),
    ).toBeVisible();
    await expect(
      page.getByText(`Freundschaftsanfrage an ${owner.username} senden?`),
    ).toBeVisible();

    await page.getByRole("button", { name: "Anfrage senden" }).click();
    await expect(page.getByRole("status")).toContainText("Anfrage gesendet");
    await page.getByRole("link", { name: "Zu den Freunden" }).click();
    await expect(page).toHaveURL(/\/friends$/);

    await ownerPage.goto("/friends");
    await ownerPage
      .getByRole("button", { name: /Anfrage von .* annehmen/ })
      .click();
    await expect(
      ownerPage
        .getByRole("list", { name: "Deine Freunde" })
        .getByText(visitor.username),
    ).toBeVisible();

    await ownerContext.close();
  });

  test("an unknown link shows the invalid message", async ({
    page,
    loginAs,
  }) => {
    await loginAs();
    await page.goto(`/f/${"a".repeat(43)}`);

    await expect(
      page.getByText("Dieser Freundschafts-Link ist ungültig"),
    ).toBeVisible();
    await expect(
      page.getByRole("button", { name: "Anfrage senden" }),
    ).toHaveCount(0);
  });
});

function parseLink(body: unknown): { url: string } {
  if (
    typeof body === "object" &&
    body !== null &&
    "url" in body &&
    typeof body.url === "string"
  ) {
    return { url: body.url };
  }
  throw new Error("Unexpected friend-link response");
}
