import { expect, test } from "./fixtures.ts";
import { linkIn, waitForMailText } from "./mailpit.ts";
import {
  newCredentials,
  openProfile,
  password,
  submitRegistration,
} from "./session.ts";
import { api } from "./origins.ts";

test.describe("register, verify, login journey", () => {
  test("registers, verifies by mail link, logs out and in again", async ({
    page,
  }) => {
    const user = newCredentials();

    await page.goto("/register");
    await submitRegistration(page, user);
    await expect(
      page.getByRole("heading", { level: 1, name: "Übersicht" }),
    ).toBeVisible();
    await expect(
      page.getByRole("region", { name: /bestätig/iu }),
    ).toBeVisible();

    const text = await waitForMailText(page.request, user.email);
    await page.goto(linkIn(text, "verify-email"));

    await expect(page).toHaveURL(/\/$/u);
    await expect
      .poll(async () => {
        const response = await page.request.get(api("/api/v1/user"));
        const body = (await response.json()) as {
          readonly email_verified_at: string | null;
        };

        return body.email_verified_at === null;
      })
      .toBe(false);
    await expect(
      page.getByRole("heading", { level: 1, name: "Übersicht" }),
    ).toBeVisible();
    await expect(page.getByRole("region", { name: /bestätig/iu })).toHaveCount(
      0,
    );

    await (
      await openProfile(page)
    )
      .getByRole("button", { name: "Abmelden" })
      .click();
    await expect(page).toHaveURL(/\/login$/u);

    await page.getByLabel("E-Mail-Adresse").fill(user.email);
    await page.getByLabel("Passwort").fill(password);
    await page.getByRole("button", { name: "Anmelden" }).click();

    await expect(
      page.getByRole("heading", { level: 1, name: "Übersicht" }),
    ).toBeVisible();
  });

  test("shows an error for a wrong password", async ({ page, seedUser }) => {
    const user = await seedUser();

    await page.goto("/login");
    await page.getByLabel("E-Mail-Adresse").fill(user.email);
    await page.getByLabel("Passwort").fill("definitely-wrong-password");
    await page.getByRole("button", { name: "Anmelden" }).click();

    await expect(page.getByRole("alert").first()).toBeVisible();
    await expect(page).toHaveURL(/\/login$/u);
  });

  test("loginAs signs a seeded user in without the UI", async ({
    page,
    loginAs,
  }) => {
    await loginAs();

    await page.goto("/");

    await expect(
      page.getByRole("heading", { level: 1, name: "Übersicht" }),
    ).toBeVisible();
    await expect(page.getByRole("region", { name: /bestätig/iu })).toHaveCount(
      0,
    );
  });
});
