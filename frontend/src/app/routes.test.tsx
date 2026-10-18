import { screen } from "@testing-library/react";

import { renderRoute } from "@/test/render";

describe("app routes", () => {
  it("renders the home page inside the app shell", async () => {
    renderRoute("/");

    expect(
      await screen.findByRole("heading", { level: 1, name: "Geldos" }),
    ).toBeInTheDocument();
    expect(screen.getByRole("main")).toBeInTheDocument();
  });

  it("renders a translated not-found page for unknown paths", async () => {
    renderRoute("/does-not-exist");

    expect(
      await screen.findByRole("heading", { name: "Seite nicht gefunden" }),
    ).toBeInTheDocument();
    expect(
      screen.getByRole("link", { name: "Zur Startseite" }),
    ).toHaveAttribute("href", "/");
  });
});
