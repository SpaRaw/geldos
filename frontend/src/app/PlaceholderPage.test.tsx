import { render, screen } from "@testing-library/react";

import { PlaceholderPage } from "@/app/PlaceholderPage";

describe(PlaceholderPage, () => {
  it("renders the translated destination name as the page heading", () => {
    render(<PlaceholderPage titleKey="nav.accounts" />);

    expect(
      screen.getByRole("heading", { level: 1, name: "Konten" }),
    ).toBeInTheDocument();
    expect(screen.getByText("Dieser Bereich folgt bald.")).toBeInTheDocument();
  });
});
