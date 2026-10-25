import { act, render, screen, within } from "@testing-library/react";
import { toast } from "sonner";

import { App } from "@/app/App";
import { i18n } from "@/i18n";

describe(App, () => {
  afterEach(() => {
    toast.dismiss();
  });

  it("boots the browser router with all providers", async () => {
    render(<App />);

    expect(
      await screen.findByRole("heading", { level: 1, name: "Übersicht" }),
    ).toBeInTheDocument();
  });

  it("mounts a single toast region so any feature can show notifications", async () => {
    render(<App />);
    await screen.findByRole("heading", { level: 1, name: "Übersicht" });

    act(() => {
      toast("Gespeichert");
    });

    expect(await screen.findByText("Gespeichert")).toBeVisible();
    expect(
      screen.getByRole("region", { name: /^Benachrichtigungen/u }),
    ).toBeInTheDocument();
  });

  it("places toasts at the top so they never cover the mobile bottom nav", async () => {
    render(<App />);
    await screen.findByRole("heading", { level: 1, name: "Übersicht" });

    act(() => {
      toast("Gespeichert");
    });
    await screen.findByText("Gespeichert");

    const region = screen.getByRole("region", { name: /^Benachrichtigungen/u });

    expect(within(region).getByRole("list")).toHaveAttribute(
      "data-y-position",
      "top",
    );
  });

  it("labels the toast region in the active language", async () => {
    await i18n.changeLanguage("en");
    render(<App />);

    expect(
      await screen.findByRole("region", { name: /^Notifications/u }),
    ).toBeInTheDocument();
  });
});
