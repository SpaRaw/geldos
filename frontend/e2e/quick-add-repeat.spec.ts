import { randomUUID } from "node:crypto";

import { expect, type Locator } from "@playwright/test";

import { test } from "./fixtures.ts";

async function boxOf(
  locator: Locator,
): Promise<{ x: number; y: number; width: number; height: number }> {
  const box = await locator.boundingBox();
  if (box === null) {
    throw new Error("Element has no layout box");
  }

  return box;
}

test.describe("quick-add repeat toggle", () => {
  test("creates a monthly rule from the dashboard and lists it under Wiederkehrend", async ({
    page,
    loginAs,
  }) => {
    // Categories are global: a unique name keeps parallel projects from finding each other's category.
    const category = `E2E ${randomUUID().slice(0, 8)}`;
    const description = `Abo ${randomUUID().slice(0, 8)}`;
    await loginAs();
    await page.goto("/");

    await page.getByRole("button", { name: "Buchung erfassen" }).click();
    const sheet = page.getByRole("dialog", { name: "Neue Transaktion" });
    await sheet.getByLabel("Betrag").fill("9,99");
    await sheet.getByRole("combobox", { name: /^Kategorie/u }).click();
    await page.getByPlaceholder("Kategorie suchen oder anlegen").fill(category);
    await page.getByRole("option", { name: /anlegen/u }).click();
    await expect(page.getByRole("listbox")).toBeHidden();
    await sheet.getByLabel("Beschreibung").fill(description);

    await sheet
      .getByRole("switch", { name: "Automatisch wiederholen" })
      .click();
    await expect(sheet.getByLabel("Start")).toBeVisible();
    await expect(sheet.getByLabel("Ende (optional)")).toBeVisible();
    await expect(
      sheet.getByText(/jedes Monats automatisch gebucht/u),
    ).toBeVisible();

    // The two date inputs sit side by side and stay inside the sheet on a phone-width screen.
    const frame = await boxOf(sheet);
    const start = await boxOf(sheet.getByLabel("Start"));
    const end = await boxOf(sheet.getByLabel("Ende (optional)"));
    expect(start.x + start.width).toBeLessThanOrEqual(end.x);
    expect(end.x + end.width).toBeLessThanOrEqual(frame.x + frame.width);

    await sheet.getByRole("button", { name: "Speichern" }).click();

    await expect(
      page.getByText("Wiederkehrende Buchung angelegt."),
    ).toBeVisible();
    await expect(sheet).toBeHidden();

    await page.goto("/accounts");
    const list = page.getByRole("list", { name: "Wiederkehrende Buchungen" });
    await expect(list.getByText(description)).toBeVisible();
  });

  // jsdom evaluates no Tailwind variants: this is the only check that the switch is drawn on (filled track, moved knob).
  test("draws the switch on: filled track and the knob moved to the end", async ({
    page,
    loginAs,
  }) => {
    const transparent = "rgba(0, 0, 0, 0)";
    await loginAs();
    await page.goto("/");

    await page.getByRole("button", { name: "Buchung erfassen" }).click();
    const sheet = page.getByRole("dialog", { name: "Neue Transaktion" });
    const toggle = sheet.getByRole("switch", {
      name: "Automatisch wiederholen",
    });
    const knob = toggle.locator("[data-slot=switch-thumb]");
    const off = await boxOf(knob);

    await expect(toggle).toHaveCSS("background-color", transparent);

    await toggle.click();

    await expect(toggle).not.toHaveCSS("background-color", transparent);
    await expect
      .poll(async () => (await boxOf(knob)).x)
      .toBeGreaterThan(off.x + 10);
  });
});
