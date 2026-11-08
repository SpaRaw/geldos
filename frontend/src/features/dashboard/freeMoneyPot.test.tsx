import { screen } from "@testing-library/react";
import { http, HttpResponse } from "msw";

import { server } from "@/test/msw-server";
import { renderRoute } from "@/test/render";
import { mockSettings } from "@/test/session";

interface Summary {
  income_cents: number;
  expense_cents: number;
  savings_rates_cents: number;
  net_contributions_cents: number;
  free_cents: number;
}

function mockDashboard(summaryOf: () => Summary): void {
  mockSettings();
  server.use(
    http.get("/api/v1/dashboard", () =>
      HttpResponse.json({ data: summaryOf() }),
    ),
  );
}

describe("free money with a shared pot", () => {
  it("shows net contributions only when there are any (DAS-01)", async () => {
    mockDashboard(() => ({
      income_cents: 300000,
      expense_cents: 5000,
      savings_rates_cents: 0,
      net_contributions_cents: 100000,
      free_cents: 195000,
    }));
    renderRoute("/");

    expect(await screen.findByText("Einzahlungen Kasse")).toBeVisible();
    expect(screen.getByText("1.000,00 €")).toBeVisible();
  });

  it("hides the net contributions row at zero", async () => {
    mockDashboard(() => ({
      income_cents: 300000,
      expense_cents: 5000,
      savings_rates_cents: 0,
      net_contributions_cents: 0,
      free_cents: 295000,
    }));
    renderRoute("/");

    await screen.findByTestId("dashboard-free");

    expect(screen.queryByText("Einzahlungen Kasse")).not.toBeInTheDocument();
  });
});
