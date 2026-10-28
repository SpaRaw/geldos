import { expect, test, type Page } from "@playwright/test";

import {
  logOut,
  newCredentials,
  openProfile,
  password,
  signUp,
  submitRegistration,
} from "./session.ts";

async function logIn(page: Page, email: string): Promise<void> {
  await page.getByLabel("E-Mail-Adresse").fill(email);
  await page.getByLabel("Passwort").fill(password);
  await page.getByRole("button", { name: "Anmelden" }).click();
}

test.describe("auth journey", () => {
  test("registers, logs out, is guarded, and logs in again to the wanted page", async ({
    page,
  }) => {
    const credentials = await signUp(page);

    await (
      await openProfile(page)
    )
      .getByRole("button", { name: "Abmelden" })
      .click();
    await expect(page).toHaveURL(/\/login$/u);

    await page.goto("/accounts");
    await expect(page).toHaveURL(/\/login\?next=%2Faccounts$/u);

    await logIn(page, credentials.email);

    await expect(page).toHaveURL(/\/accounts$/u);
    await expect(
      page.getByRole("heading", { level: 1, name: "Konten" }),
    ).toBeVisible();
  });

  test("keeps the session after a reload and sends a signed-in user away from /login", async ({
    page,
  }) => {
    await signUp(page);

    await page.reload();
    await expect(
      page.getByRole("heading", { level: 1, name: "Übersicht" }),
    ).toBeVisible();

    await page.goto("/login");
    await expect(page).toHaveURL(/\/$/u);
  });

  test("shows the server error for a duplicate username", async ({ page }) => {
    const credentials = await signUp(page);
    await (
      await openProfile(page)
    )
      .getByRole("button", { name: "Abmelden" })
      .click();

    await page.goto("/register");
    await submitRegistration(page, {
      username: credentials.username,
      email: newCredentials().email,
    });

    await expect(page.getByRole("alert").first()).toBeVisible();
    await expect(page).toHaveURL(/\/register$/u);
  });

  test("ignores an open redirect target after login", async ({ page }) => {
    const credentials = await signUp(page);
    await (
      await openProfile(page)
    )
      .getByRole("button", { name: "Abmelden" })
      .click();

    await page.goto("/login?next=%2F%2Fevil.com");
    await logIn(page, credentials.email);

    await expect(page).toHaveURL(/localhost:\d+\/$/u);
  });
});
