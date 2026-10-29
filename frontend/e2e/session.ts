import { expect, type Locator, type Page } from "@playwright/test";
import { randomUUID } from "node:crypto";

export const password = "correct-horse-battery";

export interface Credentials {
  readonly username: string;
  readonly email: string;
}

/** A fresh user per call, so parallel tests never collide on the unique username and email. */
export function newCredentials(): Credentials {
  const id = randomUUID().replaceAll("-", "").slice(0, 12);

  return { username: `user_${id}`, email: `user_${id}@example.com` };
}

/** Fills the register form and submits it. */
export async function submitRegistration(
  page: Page,
  credentials: Credentials,
): Promise<void> {
  await page.getByLabel("Benutzername").fill(credentials.username);
  await page.getByLabel("E-Mail-Adresse").fill(credentials.email);
  await page.getByLabel("Passwort", { exact: true }).fill(password);
  await page.getByLabel("Passwort wiederholen").fill(password);
  await page.getByRole("button", { name: "Registrieren" }).click();
}

/** Registers a new user through the UI. Afterwards the page shows the signed-in dashboard. */
export async function signUp(page: Page): Promise<Credentials> {
  const credentials = newCredentials();

  await page.goto("/register");
  await submitRegistration(page, credentials);
  await expect(
    page.getByRole("heading", { level: 1, name: "Übersicht" }),
  ).toBeVisible();

  return credentials;
}

/** Opens the profile sheet from the header avatar and returns the dialog. */
export async function openProfile(page: Page): Promise<Locator> {
  await page
    .getByRole("banner")
    .getByRole("button", { name: /^(Profil öffnen|Open profile)$/u })
    .click();
  const sheet = page.getByRole("dialog");
  await expect(sheet).toBeVisible();

  return sheet;
}

/** Logs out and waits until the logout request finished (the app then lands on /login), so a following navigation cannot abort it. */
export async function logOut(page: Page): Promise<void> {
  await (
    await openProfile(page)
  )
    .getByRole("button", { name: "Abmelden" })
    .click();
  await expect(page).toHaveURL(/\/login$/u);
}
