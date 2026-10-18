import { screen } from "@testing-library/react";
import userEvent from "@testing-library/user-event";

import { i18n } from "@/i18n";
import { renderRoute } from "@/test/render";

describe("LanguageSwitcher", () => {
  it("switches the UI language between German and English", async () => {
    const user = userEvent.setup();
    renderRoute("/does-not-exist");

    await user.click(await screen.findByRole("button", { name: "English" }));

    expect(i18n.language).toBe("en");
    expect(
      screen.getByRole("heading", { name: "Page not found" }),
    ).toBeInTheDocument();

    await user.click(screen.getByRole("button", { name: "Deutsch" }));

    expect(i18n.language).toBe("de");
    expect(
      screen.getByRole("heading", { name: "Seite nicht gefunden" }),
    ).toBeInTheDocument();
  });
});
