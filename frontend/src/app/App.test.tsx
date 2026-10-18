import { render, screen } from "@testing-library/react";

import { App } from "@/app/App";

describe(App, () => {
  it("boots the browser router with all providers", async () => {
    render(<App />);

    expect(
      await screen.findByRole("heading", { level: 1, name: "Übersicht" }),
    ).toBeInTheDocument();
  });
});
