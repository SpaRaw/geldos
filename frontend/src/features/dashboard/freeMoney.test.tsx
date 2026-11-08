import { screen, waitFor } from "@testing-library/react";
import userEvent from "@testing-library/user-event";
import { http, HttpResponse } from "msw";

import { dashboardKey } from "@/features/ledger/queries";
import { i18n } from "@/i18n";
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

const october: Summary = {
  income_cents: 300000,
  expense_cents: 12500,
  savings_rates_cents: 20000,
  net_contributions_cents: 0,
  free_cents: 267500,
};

/** Answers `GET /api/v1/dashboard`; `summaryOf` picks the answer per requested month. Returns the requested months. */
function mockDashboard(
  summaryOf: (month: string | null) => Summary = () => october,
): (string | null)[] {
  const months: (string | null)[] = [];
  server.use(
    http.get("/api/v1/dashboard", ({ request }) => {
      const month = new URL(request.url).searchParams.get("month");
      months.push(month);

      return HttpResponse.json({ data: summaryOf(month) });
    }),
  );

  return months;
}

describe("dashboard free money", () => {
  beforeEach(() => {
    // 28 Oct 2026, 11:00 in Berlin: today and the 3 days after it are left.
    vi.useFakeTimers({
      toFake: ["Date"],
      now: new Date("2026-10-28T10:00:00Z"),
    });
  });

  afterEach(() => {
    vi.useRealTimers();
  });

  it("shows free money, income and the free percentage of the month", async () => {
    const months = mockDashboard();
    renderRoute("/");

    expect(await screen.findByTestId("dashboard-free")).toHaveTextContent(
      /^2\.675,00\s€$/u,
    );
    expect(months).toStrictEqual(["2026-10"]);
    expect(screen.getByText("Freies Geld · Oktober")).toBeVisible();
    expect(screen.getByText(/frei von 3\.000,00\s€/u)).toBeVisible();
    // 2.675,00 of 3.000,00 is 89.2 %.
    expect(screen.getByText("89 %")).toBeVisible();
  });

  it("draws the ring arc for the free percentage", async () => {
    mockDashboard();
    renderRoute("/");

    expect(await screen.findByTestId("free-ring-arc")).toHaveAttribute(
      "stroke-dasharray",
      "89 100",
    );
  });

  it("lists income, expenses and savings rates", async () => {
    mockDashboard();
    renderRoute("/");

    const amounts = await screen.findAllByRole("definition");

    expect(
      screen.getAllByRole("term").map((label) => label.textContent),
    ).toStrictEqual(["Einnahmen", "Ausgaben", "Sparraten"]);
    expect(amounts[0]).toHaveTextContent(/^3\.000,00\s€$/u);
    expect(amounts[1]).toHaveTextContent(/^125,00\s€$/u);
    expect(amounts[2]).toHaveTextContent(/^200,00\s€$/u);
  });

  it("sits above the savings goals and keeps the quick-add button", async () => {
    mockDashboard();
    renderRoute("/");

    const free = await screen.findByTestId("dashboard-free");
    const goals = screen.getByRole("heading", { name: "Sparziele", level: 2 });

    const following = Node.DOCUMENT_POSITION_FOLLOWING;

    expect(free.compareDocumentPosition(goals) & following).toBe(following);
    // The shell renders the mobile `+` and the desktop button; CSS hides one of them.
    expect(
      screen.getAllByRole("button", { name: "Buchung erfassen" }).length,
    ).toBeGreaterThan(0);
  });

  it("shows what is left per day, rounded down to whole cents, for the rest of the current month", async () => {
    // 267.503 cents over 4 days (28th to 31st) = 66.875,75 cents: shown as 66.875 cents = 668,75 EUR.
    mockDashboard(() => ({ ...october, free_cents: 267503 }));
    renderRoute("/");

    expect(
      await screen.findByText(/noch 4 Tage · ≈ 668,75\s€ pro Tag/u),
    ).toBeVisible();
  });

  it("counts a single day in the singular", async () => {
    vi.setSystemTime(new Date("2026-10-31T10:00:00Z"));
    mockDashboard(() => ({ ...october, free_cents: 100 }));
    renderRoute("/");

    expect(
      await screen.findByText(/noch 1 Tag · ≈ 1,00\s€ pro Tag/u),
    ).toBeVisible();
  });

  it("rounds a per-day amount below one cent down to zero", async () => {
    vi.setSystemTime(new Date("2026-10-01T10:00:00Z"));
    mockDashboard(() => ({ ...october, free_cents: 5 }));
    renderRoute("/");

    expect(
      await screen.findByText(/noch 31 Tage · ≈ 0,00\s€ pro Tag/u),
    ).toBeVisible();
  });

  it("announces the loaded free money to screen readers", async () => {
    mockDashboard();
    renderRoute("/");

    const announcement = await screen.findByText(
      /^Freies Geld Oktober 2026: 2\.675,00\s€$/u,
    );

    expect(announcement).toHaveAttribute("role", "status");
  });

  it("leaves the announcement of a month change to the status region", async () => {
    mockDashboard();
    renderRoute("/");

    // Two live regions would read the new month twice; the status region names month and amount.
    expect(await screen.findByText("Oktober 2026")).not.toHaveAttribute(
      "aria-live",
    );
  });

  it("uses the Berlin calendar for the default month", async () => {
    // Still 31 Oct in UTC, but already 1 Nov in Berlin.
    vi.setSystemTime(new Date("2026-10-31T23:30:00Z"));
    const months = mockDashboard();
    renderRoute("/");

    expect(await screen.findByTestId("dashboard-free")).toBeVisible();
    expect(months).toStrictEqual(["2026-11"]);
    expect(screen.getByText("Freies Geld · November")).toBeVisible();
    expect(screen.getByText(/noch 30 Tage/u)).toBeVisible();
  });

  it("marks negative free money with a minus sign and a text, and shows the ring empty", async () => {
    mockDashboard(() => ({
      income_cents: 100000,
      expense_cents: 150000,
      savings_rates_cents: 0,
      net_contributions_cents: 0,
      free_cents: -50000,
    }));
    renderRoute("/");

    expect(await screen.findByTestId("dashboard-free")).toHaveTextContent(
      /^-500,00\s€$/u,
    );
    expect(screen.getByText("überzogen")).toBeVisible();
    expect(screen.getByText("0 %")).toBeVisible();
    expect(screen.queryByTestId("free-ring-arc")).not.toBeInTheDocument();
    expect(screen.queryByText(/pro Tag/u)).not.toBeInTheDocument();
  });

  it("shows 0 % without dividing by zero when there is no income", async () => {
    mockDashboard(() => ({
      income_cents: 0,
      expense_cents: 0,
      savings_rates_cents: 0,
      net_contributions_cents: 0,
      free_cents: 0,
    }));
    renderRoute("/");

    expect(await screen.findByTestId("dashboard-free")).toHaveTextContent(
      /^0,00\s€$/u,
    );
    expect(screen.getByText("0 %")).toBeVisible();
    expect(screen.getByText(/frei von 0,00\s€/u)).toBeVisible();
    expect(screen.queryByText(/pro Tag/u)).not.toBeInTheDocument();
    expect(screen.queryByText(/NaN|Infinity/u)).not.toBeInTheDocument();
  });

  it("shows expenses without income as overdrawn, still 0 %", async () => {
    mockDashboard(() => ({
      income_cents: 0,
      expense_cents: 1250,
      savings_rates_cents: 0,
      net_contributions_cents: 0,
      free_cents: -1250,
    }));
    renderRoute("/");

    expect(await screen.findByTestId("dashboard-free")).toHaveTextContent(
      /^-12,50\s€$/u,
    );
    expect(screen.getByText("überzogen")).toBeVisible();
    expect(screen.getByText("0 %")).toBeVisible();
  });

  it("caps the ring at 100 %", async () => {
    mockDashboard(() => ({
      income_cents: 1000,
      expense_cents: 0,
      savings_rates_cents: 0,
      net_contributions_cents: 0,
      free_cents: 1000,
    }));
    renderRoute("/");

    expect(await screen.findByText("100 %")).toBeVisible();
    expect(screen.getByTestId("free-ring-arc")).toHaveAttribute(
      "stroke-dasharray",
      "100 100",
    );
  });

  it("switches to the previous month, refetches and hides the per-day line", async () => {
    const months = mockDashboard((month) =>
      month === "2026-09" ? { ...october, free_cents: 150000 } : october,
    );
    renderRoute("/");
    await screen.findByText(/noch 4 Tage/u);

    await userEvent.click(
      screen.getByRole("button", { name: "Vorheriger Monat" }),
    );

    expect(await screen.findByText("September 2026")).toBeVisible();
    expect(await screen.findByText("Freies Geld · September")).toBeVisible();
    expect(screen.getByTestId("dashboard-free")).toHaveTextContent(
      /^1\.500,00\s€$/u,
    );
    expect(screen.queryByText(/pro Tag/u)).not.toBeInTheDocument();
    expect(months).toStrictEqual(["2026-10", "2026-09"]);
  });

  it("switches to the next month and back to the current one", async () => {
    const months = mockDashboard();
    renderRoute("/");

    expect(await screen.findByText("Oktober 2026")).toBeVisible();

    await userEvent.click(
      screen.getByRole("button", { name: "Nächster Monat" }),
    );

    expect(await screen.findByText("November 2026")).toBeVisible();

    await userEvent.click(
      screen.getByRole("button", { name: "Vorheriger Monat" }),
    );

    expect(await screen.findByText(/noch 4 Tage/u)).toBeVisible();

    await waitFor(() => {
      expect(months).toStrictEqual(["2026-10", "2026-11", "2026-10"]);
    });
  });

  it("shows a skeleton while the month loads", async () => {
    server.use(
      http.get("/api/v1/dashboard", async () => {
        await new Promise(() => undefined);
        return HttpResponse.json({ data: october });
      }),
    );
    renderRoute("/");

    expect(
      await screen.findByRole("status", { name: "Freies Geld wird geladen" }),
    ).toBeVisible();
    // The month switcher stays usable while loading.
    expect(
      screen.getByRole("button", { name: "Vorheriger Monat" }),
    ).toBeEnabled();
  });

  it("shows an error with retry", async () => {
    server.use(
      http.get("/api/v1/dashboard", () =>
        HttpResponse.json({ message: "x" }, { status: 500 }),
      ),
    );
    renderRoute("/");

    expect(await screen.findByRole("alert")).toHaveTextContent(
      "Freies Geld konnte nicht geladen werden.",
    );

    mockDashboard();
    await userEvent.click(
      screen.getByRole("button", { name: "Erneut versuchen" }),
    );

    expect(await screen.findByTestId("dashboard-free")).toHaveTextContent(
      "2.675,00",
    );
    expect(screen.queryByRole("alert")).not.toBeInTheDocument();
  });

  it("refetches when the dashboard queries are invalidated, e.g. after a booking", async () => {
    const months = mockDashboard();
    const { queryClient } = renderRoute("/");
    await screen.findByTestId("dashboard-free");

    await queryClient.invalidateQueries({ queryKey: dashboardKey });

    await waitFor(() => {
      expect(months).toStrictEqual(["2026-10", "2026-10"]);
    });
  });

  it("formats in the UI language", async () => {
    mockSettings({ locale: "en", paypal_me_name: null });
    await i18n.changeLanguage("en");
    mockDashboard();
    renderRoute("/");

    expect(await screen.findByTestId("dashboard-free")).toHaveTextContent(
      "€2,675.00",
    );
    expect(screen.getByText("Free to spend · October")).toBeVisible();
    expect(screen.getByText(/free of €3,000\.00/u)).toBeVisible();
    expect(screen.getByText(/4 days left · ≈ €668\.75 a day/u)).toBeVisible();
    expect(
      screen.getByRole("button", { name: "Previous month" }),
    ).toBeVisible();
  });
});
