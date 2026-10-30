import type { Locator, Page } from "@playwright/test";

import { expect, test } from "./fixtures.ts";
import { waitForMailText } from "./mailpit.ts";
import { enableEmailTwoFactor, password, type Credentials } from "./session.ts";

async function submitLogin(page: Page, user: Credentials): Promise<void> {
  await page.goto("/login");
  await page.getByLabel("E-Mail-Adresse").fill(user.email);
  await page.getByLabel("Passwort").fill(password);
  await page.getByRole("button", { name: "Anmelden" }).click();
}

function challenge(page: Page): Locator {
  return page.getByRole("heading", { level: 1, name: "Zwei-Faktor-Prüfung" });
}

test.describe("email two-factor login", () => {
  test("logs in with the code from the mail", async ({
    page,
    playwright,
    baseURL,
    seedUser,
  }) => {
    const user = await seedUser();
    await enableEmailTwoFactor(playwright, baseURL ?? "", user);

    await submitLogin(page, user);
    await expect(challenge(page)).toBeVisible();

    const text = await waitForMailText(page.request, user.email, "Anmeldecode");
    const code = /\b\d{6}\b/u.exec(text)?.[0];
    expect(code).toBeDefined();

    await page.getByLabel("Bestätigungscode").fill(code ?? "");
    await page.getByRole("button", { name: "Bestätigen" }).click();

    await expect(page).toHaveURL(/\/$/u);
    await expect(
      page.getByRole("heading", { level: 1, name: "Übersicht" }),
    ).toBeVisible();
  });

  test("shows an error for a wrong code and stays on the challenge", async ({
    page,
    playwright,
    baseURL,
    seedUser,
  }) => {
    const user = await seedUser();
    await enableEmailTwoFactor(playwright, baseURL ?? "", user);

    await submitLogin(page, user);
    await expect(challenge(page)).toBeVisible();

    await page.getByLabel("Bestätigungscode").fill("000000");
    await page.getByRole("button", { name: "Bestätigen" }).click();

    await expect(
      page.getByText("Der Code ist ungültig oder abgelaufen."),
    ).toBeVisible();
    await expect(challenge(page)).toBeVisible();
    await expect(page).toHaveURL(/\/login$/u);
  });

  test("goes straight to the dashboard without two-factor", async ({
    page,
    seedUser,
  }) => {
    const user = await seedUser();

    await submitLogin(page, user);

    await expect(
      page.getByRole("heading", { level: 1, name: "Übersicht" }),
    ).toBeVisible();
    await expect(challenge(page)).toHaveCount(0);
  });
});
