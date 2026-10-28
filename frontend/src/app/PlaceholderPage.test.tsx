import { render, screen } from "@testing-library/react";

import { PlaceholderPage } from "@/app/PlaceholderPage";

describe(PlaceholderPage, () => {
  it("sets the document title and leaves the h1 to the shell header", () => {
    render(<PlaceholderPage titleKey="nav.accounts" />);

    expect(screen.queryByRole("heading", { level: 1 })).not.toBeInTheDocument();
    expect(document.title).toBe("Konten · Geldos");
    expect(screen.getByText("Dieser Bereich folgt bald.")).toBeInTheDocument();
  });
});
