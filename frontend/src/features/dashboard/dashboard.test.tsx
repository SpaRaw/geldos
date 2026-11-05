import { screen, within } from "@testing-library/react";
import userEvent from "@testing-library/user-event";
import { http, HttpResponse } from "msw";

import type { SavingsGoal } from "@/features/savings/api";
import { server } from "@/test/msw-server";
import { renderRoute } from "@/test/render";

const goal: SavingsGoal = {
  id: 7,
  account_id: 2,
  name: "Urlaub",
  target_cents: 500000,
  monthly_rate_cents: 20000,
  ends_on: "2099-06-30",
  current_cents: 120000,
  progress_bp: 2400,
};

function mockGoals(goals: SavingsGoal[]): void {
  server.use(
    http.get("/api/v1/savings-goals", () => HttpResponse.json({ data: goals })),
  );
}

describe("dashboard page", () => {
  beforeEach(() => {
    // The balance card reads the accounts; unmocked, it fails and adds a second alert.
    server.use(
      http.get("/api/v1/accounts", () => HttpResponse.json({ data: [] })),
    );
  });

  it("shows the savings goal card with values and progress", async () => {
    mockGoals([goal]);
    renderRoute("/");

    const bar = await screen.findByRole("progressbar", { name: "Urlaub" });
    const card = within(screen.getByRole("list", { name: "Sparziele" }));

    expect(bar).toHaveAttribute("aria-valuenow", "24");
    expect(screen.getByTestId("goal-bar-fill")).toHaveStyle({ width: "24%" });
    expect(card.getByText("24 %")).toBeVisible();
    expect(card.getByText(/1\.200,00.*\/.*5\.000,00/u)).toBeVisible();
    expect(card.getByText(/200,00.*Monat.*bis/u)).toBeVisible();
  });

  it("shows 0 %", async () => {
    mockGoals([{ ...goal, current_cents: 0, progress_bp: 0 }]);
    renderRoute("/");

    const bar = await screen.findByRole("progressbar", { name: "Urlaub" });

    expect(bar).toHaveAttribute("aria-valuenow", "0");
    expect(screen.getByTestId("goal-bar-fill")).toHaveStyle({ width: "0%" });
    expect(
      within(screen.getByRole("list", { name: "Sparziele" })).getByText("0 %"),
    ).toBeVisible();
    expect(
      screen.getByRole("heading", { name: "Sparziele", level: 2 }),
    ).toBeVisible();
  });

  it("caps the bar at 100 % but caps the percentage tag too", async () => {
    mockGoals([{ ...goal, current_cents: 750000, progress_bp: 15000 }]);
    renderRoute("/");

    const bar = await screen.findByRole("progressbar", { name: "Urlaub" });

    expect(bar).toHaveAttribute("aria-valuenow", "100");
    expect(screen.getByTestId("goal-bar-fill")).toHaveStyle({ width: "100%" });
    expect(
      within(screen.getByRole("list", { name: "Sparziele" })).getByText(
        "100 %",
      ),
    ).toBeVisible();
  });

  it("shows an empty state linking to accounts", async () => {
    mockGoals([]);
    renderRoute("/");

    expect(await screen.findByText(/Noch keine Sparziele/u)).toBeVisible();
    expect(screen.getByRole("link", { name: "Konto anlegen" })).toHaveAttribute(
      "href",
      "/accounts",
    );
  });

  it("shows a skeleton while loading", async () => {
    server.use(
      http.get("/api/v1/savings-goals", async () => {
        await new Promise(() => undefined);
        return HttpResponse.json({ data: [] });
      }),
    );
    renderRoute("/");

    expect(
      await screen.findByRole("status", { name: "Sparziele werden geladen" }),
    ).toBeVisible();
  });

  it("shows an error and retries", async () => {
    server.use(
      http.get("/api/v1/savings-goals", () =>
        HttpResponse.json({ message: "x" }, { status: 500 }),
      ),
    );
    renderRoute("/");

    expect(
      await screen.findByRole("alert", {}, { timeout: 5000 }),
    ).toHaveTextContent("Sparziele konnten nicht geladen werden.");

    mockGoals([goal]);
    await userEvent.click(
      screen.getByRole("button", { name: "Erneut versuchen" }),
    );

    expect(
      await screen.findByRole("progressbar", { name: "Urlaub" }),
    ).toBeVisible();
  });
});
