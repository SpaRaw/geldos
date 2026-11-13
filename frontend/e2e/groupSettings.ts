import type { Locator, Page } from "@playwright/test";

/** Opens the group settings sheet from the header gear (GEM-06: the Ausgleich lives there). Idempotent. */
export async function openGroupSettings(page: Page): Promise<Locator> {
  const sheet = page.getByRole("dialog", { name: "Gruppeneinstellungen" });

  if (!(await sheet.isVisible())) {
    await page.getByRole("button", { name: "Gruppeneinstellungen" }).click();
  }

  return sheet;
}

/** Opens the settings sheet and taps Ausgleichen, which opens the settlement sheet. */
export async function openSettlementSheet(page: Page): Promise<Locator> {
  const settings = await openGroupSettings(page);
  await settings.getByRole("button", { name: "Ausgleichen" }).click();

  return page.getByRole("dialog", { name: /^Ausgleich · / });
}
