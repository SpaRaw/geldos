import { expect, test, type Locator, type Page } from "@playwright/test";

import { openProfile, signUp } from "./session.ts";

test.beforeEach(async ({ page }) => {
  await signUp(page);
});

const labels = ["Übersicht", "Konten", "Gemeinsam", "Freunde"] as const;

const minTouchTarget = 44;
// text-xs has a 16 px line height: anything taller means a label wrapped or was cut.
const singleLineLabelHeight = 16;

function mainNav(page: Page): Locator {
  return page.getByRole("navigation", { name: "Hauptnavigation" });
}

async function boxOf(
  locator: Locator,
): Promise<{ x: number; y: number; width: number; height: number }> {
  const box = await locator.boundingBox();
  if (box === null) {
    throw new Error("Element has no layout box");
  }

  return box;
}

test.describe("mobile shell", () => {
  test.skip(({ isMobile }) => !isMobile, "mobile project only");

  test("shows the bottom tab bar with touch-sized items and no side nav", async ({
    page,
  }) => {
    await page.goto("/");

    const nav = mainNav(page);
    await expect(nav).toBeVisible();
    await expect(nav.getByRole("link")).toHaveText([...labels]);
    await expect(page.getByRole("navigation")).toHaveCount(1);

    for (const link of await nav.getByRole("link").all()) {
      const { height, width } = await boxOf(link);

      expect(height).toBeGreaterThanOrEqual(minTouchTarget);
      expect(width).toBeGreaterThanOrEqual(minTouchTarget);
    }

    const { y, height } = await boxOf(nav);
    expect(Math.round(y + height)).toBe(page.viewportSize()?.height);
  });

  test("navigates between destinations and marks the current one", async ({
    page,
  }) => {
    await page.goto("/");
    const nav = mainNav(page);

    await nav.getByRole("link", { name: "Konten" }).click();

    await expect(page).toHaveURL(/\/accounts$/u);
    await expect(
      page.getByRole("heading", { level: 1, name: "Konten" }),
    ).toBeVisible();
    await expect(nav.getByRole("link", { name: "Konten" })).toHaveAttribute(
      "aria-current",
      "page",
    );
    await expect(
      nav.getByRole("link", { name: "Übersicht" }),
    ).not.toHaveAttribute("aria-current", "page");
  });

  test("lets keyboard users skip the navigation", async ({ page }) => {
    await page.goto("/");
    // The shell renders once the session check is done; Tab before that finds no skip link.
    await expect(
      page.getByRole("heading", { level: 1, name: "Übersicht" }),
    ).toBeVisible();

    await page.keyboard.press("Tab");
    await expect(
      page.getByRole("link", { name: "Zum Inhalt springen" }),
    ).toBeFocused();
    await page.keyboard.press("Enter");

    await expect(page.getByRole("main")).toBeFocused();
  });
});

test.describe("narrowest supported viewport", () => {
  test.skip(({ isMobile }) => !isMobile, "mobile project only");
  test.use({ viewport: { width: 320, height: 568 } });

  test("fits 320 px without horizontal scroll or wrapped German labels", async ({
    page,
  }) => {
    for (const path of ["/", "/accounts", "/does-not-exist"]) {
      await page.goto(path);
      await expect(page.getByRole("main")).toBeVisible();

      await expect(page.locator("html")).toHaveJSProperty("scrollWidth", 320);
    }

    for (const link of await mainNav(page).getByRole("link").all()) {
      const { width } = await boxOf(link);
      const { height } = await boxOf(link.locator("span"));

      expect(width).toBeGreaterThanOrEqual(minTouchTarget);
      expect(height).toBeLessThanOrEqual(singleLineLabelHeight);
    }
  });
});

test.describe("touch targets", () => {
  // Phone, tablet just above the md breakpoint (touch devices) and desktop.
  for (const width of [412, 768, 1280]) {
    test(`header controls and nav items are at least 44 px high at ${String(width)} px wide`, async ({
      page,
    }) => {
      await page.setViewportSize({ width, height: 800 });
      await page.goto("/");
      await expect(
        page.getByRole("heading", { level: 1, name: "Übersicht" }),
      ).toBeVisible();

      const controls = [
        ...(await page.getByRole("banner").getByRole("button").all()),
        ...(await page.getByRole("banner").getByRole("link").all()),
        ...(await mainNav(page).getByRole("link").all()),
      ];

      expect(controls).toHaveLength(2 + labels.length);
      for (const control of controls) {
        expect((await boxOf(control)).height).toBeGreaterThanOrEqual(
          minTouchTarget,
        );
      }
    });
  }
});

test.describe("desktop shell", () => {
  test.skip(({ isMobile }) => isMobile, "desktop project only");

  test("shows the side nav instead of the bottom tab bar", async ({ page }) => {
    await page.goto("/");

    const nav = mainNav(page);
    await expect(nav).toBeVisible();
    await expect(page.getByRole("navigation")).toHaveCount(1);
    await expect(nav.getByRole("link")).toHaveText([...labels]);

    const navBox = await boxOf(nav);
    const mainBox = await boxOf(page.getByRole("main"));
    expect(navBox.x).toBe(0);
    expect(mainBox.x).toBeGreaterThanOrEqual(navBox.width);
  });

  test("switches language from the profile sheet", async ({ page }) => {
    await page.goto("/shared");

    await (
      await openProfile(page)
    )
      .getByRole("button", { name: "English" })
      .click();
    // The modal sheet hides the page behind it from the a11y tree.
    await page.keyboard.press("Escape");

    await expect(
      page.getByRole("heading", { level: 1, name: "Shared" }),
    ).toBeVisible();
    await expect(
      page.getByRole("navigation", { name: "Main navigation" }),
    ).toBeVisible();
  });
});
