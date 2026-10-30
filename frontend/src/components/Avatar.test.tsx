import { fireEvent, render, screen } from "@testing-library/react";

import { Avatar } from "@/components/Avatar";

describe(Avatar, () => {
  it("shows the uppercase initial without a source", () => {
    render(<Avatar name="anna" src={null} className="size-8" />);

    expect(screen.getByText("A")).toBeInTheDocument();
    expect(screen.queryByTestId("avatar-image")).not.toBeInTheDocument();
  });

  it("shows the image when a source is given", () => {
    render(<Avatar name="anna" src="/a.png" />);

    expect(screen.getByTestId("avatar-image")).toHaveAttribute("src", "/a.png");
  });

  it("falls back to the initial when the image fails to load", () => {
    render(<Avatar name="anna" src="/a.png" />);

    fireEvent.error(screen.getByTestId("avatar-image"));

    expect(screen.getByText("A")).toBeInTheDocument();
    expect(screen.queryByTestId("avatar-image")).not.toBeInTheDocument();
  });
});
