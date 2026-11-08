import { screen, within } from "@testing-library/react";
import userEvent from "@testing-library/user-event";
import { http, HttpResponse } from "msw";

import { mockGroup } from "@/features/shared-accounts/groupFixtures";
import { server } from "@/test/msw-server";
import { renderRoute } from "@/test/render";
import { mockSession } from "@/test/session";

function mockMonths(): string[] {
  const asked: string[] = [];
  server.use(
    http.get("/api/v1/shared-accounts/10/pot/months/:month", ({ params }) => {
      const month = String(params["month"]);
      asked.push(month);

      return HttpResponse.json({
        data: {
          month,
          members: [
            { user_id: 1, contribution_cents: 100000, payout_cents: 0 },
            { user_id: 2, contribution_cents: 50000, payout_cents: 2500 },
            { user_id: 3, contribution_cents: 0, payout_cents: 0 },
          ],
        },
      });
    }),
  );

  return asked;
}

describe("pot month overview (GEM-19)", () => {
  beforeEach(() => {
    vi.useFakeTimers({
      toFake: ["Date"],
      now: new Date("2026-05-20T10:00:00Z"),
    });
    mockSession();
    mockGroup({ pot: { active: true, balance_cents: 147500 } });
  });

  afterEach(() => {
    vi.useRealTimers();
  });

  it("shows what every member paid in and out, for the current month", async () => {
    const asked = mockMonths();
    renderRoute("/shared/10");

    const table = await screen.findByRole("table", {
      name: "Beiträge im Monat",
    });
    const rows = within(table).getAllByRole("row");

    expect(rows).toHaveLength(4);
    expect(rows[1]).toHaveTextContent(/Du.*1\.000,00.*0,00/su);
    expect(rows[2]).toHaveTextContent(/ben.*500,00.*25,00/su);
    expect(asked).toStrictEqual(["2026-05"]);
  });

  it("switches the month", async () => {
    const asked = mockMonths();
    renderRoute("/shared/10");

    await screen.findByRole("table", { name: "Beiträge im Monat" });
    await userEvent.click(
      screen.getByRole("button", { name: "Vorheriger Monat" }),
    );

    expect(await screen.findByText("April 2026")).toBeVisible();
    expect(asked).toContain("2026-04");
  });

  it("warns about nothing when contributions are unequal", async () => {
    mockMonths();
    renderRoute("/shared/10");

    await screen.findByRole("table", { name: "Beiträge im Monat" });

    expect(screen.queryByText(/Schuld/u)).not.toBeInTheDocument();
    expect(screen.queryByText(/zu wenig/iu)).not.toBeInTheDocument();
  });

  it("offers a retry when the month fails", async () => {
    let fail = true;
    server.use(
      http.get("/api/v1/shared-accounts/10/pot/months/:month", () =>
        fail
          ? HttpResponse.json({}, { status: 500 })
          : HttpResponse.json({
              data: {
                month: "2026-05",
                members: [
                  { user_id: 1, contribution_cents: 700, payout_cents: 0 },
                ],
              },
            }),
      ),
    );
    renderRoute("/shared/10");

    expect(
      await screen.findByText("Die Beiträge konnten nicht geladen werden."),
    ).toBeVisible();

    fail = false;
    await userEvent.click(
      screen.getByRole("button", { name: "Erneut versuchen" }),
    );

    expect(await screen.findByText(/7,00/u)).toBeVisible();
  });
});
