import { screen, within } from "@testing-library/react";

import { renderRoute } from "@/test/render";

async function findFab(): Promise<HTMLElement> {
  renderRoute("/");
  const navs = await screen.findAllByRole("navigation");
  const bottom = navs[navs.length - 1] ?? document.body;

  return within(bottom).getByRole("button", { name: "Buchung erfassen" });
}

describe("bottom nav FAB", () => {
  it("stacks above the nav divider", async () => {
    const fab = await findFab();

    expect(fab).toHaveClass("relative", "z-10");
  });

  it("keeps an opaque fill on rest, hover and active", async () => {
    const fab = await findFab();
    const fills = Array.from(fab.classList).filter((name) =>
      /(^|:)bg-/.test(name),
    );

    expect(fills).toStrictEqual(
      expect.arrayContaining([
        "bg-background",
        "hover:bg-brand-900",
        "active:bg-brand-800",
        "dark:hover:bg-brand-900",
        "dark:active:bg-brand-800",
      ]),
    );
  });

  it("uses no translucent background", async () => {
    const fab = await findFab();
    const translucent = Array.from(fab.classList).filter((name) =>
      /(^|:)bg-.*\/\d+$/.test(name),
    );

    expect(translucent).toStrictEqual([]);
  });
});
