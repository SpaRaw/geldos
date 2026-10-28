import { screen, within } from "@testing-library/react";
import userEvent from "@testing-library/user-event";

import { i18n } from "@/i18n";
import { renderRoute } from "@/test/render";
import { mockSession } from "@/test/session";

describe("LanguageSwitcher", () => {
  it("switches the UI language between German and English", async () => {
    const user = userEvent.setup();
    mockSession(null);
    renderRoute("/login");

    await screen.findByRole("heading", { name: "Anmelden" });
    await user.click(screen.getByRole("button", { name: "English" }));

    expect(
      await screen.findByRole("heading", { name: "Log in" }),
    ).toBeInTheDocument();
    expect(i18n.language).toBe("en");

    await user.click(screen.getByRole("button", { name: "Deutsch" }));

    expect(
      await screen.findByRole("heading", { name: "Anmelden" }),
    ).toBeInTheDocument();
    expect(i18n.language).toBe("de");
  });

  it("mirrors the active language on the html lang attribute", async () => {
    await i18n.changeLanguage("en");

    expect(document.documentElement.lang).toBe("en");

    await i18n.changeLanguage("de");

    expect(document.documentElement.lang).toBe("de");
  });

  it("keeps every language button at least 44 px high at all breakpoints", async () => {
    renderRoute("/");
    await userEvent.click(
      await screen.findByRole("button", { name: "Profil öffnen" }),
    );

    const group = await screen.findByRole("group", { name: "Sprache" });
    const buttons = within(group).getAllByRole("button");

    expect(buttons).toHaveLength(2);

    for (const button of buttons) {
      const breakpointMinHeights = button.className
        .split(/\s+/u)
        .filter((token) => /^[a-z0-9-]+:min-h-/u.test(token));

      // min-h-11 = 44 px. A breakpoint override such as md:min-h-7 would shrink it again.
      expect(button).toHaveClass("min-h-11");
      expect(breakpointMinHeights).toStrictEqual([]);
    }
  });
});
