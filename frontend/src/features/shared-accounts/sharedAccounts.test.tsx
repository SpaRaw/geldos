import { screen, waitFor } from "@testing-library/react";
import userEvent from "@testing-library/user-event";
import { delay, http, HttpResponse } from "msw";

import { server } from "@/test/msw-server";
import { renderRoute } from "@/test/render";
import { locationOf, mockSession } from "@/test/session";

const ben = { id: 2, username: "ben" };
const anna = { id: 1, username: "anna" };

const trip = {
  id: 10,
  name: "Urlaub",
  settlement_mode: "manual",
  has_bank_account: false,
  bank_balance_cents: 0,
  members: [anna, ben],
};

const groupDataHandlers = [
  http.get("/api/v1/shared-accounts/10/balances", () =>
    HttpResponse.json({
      data: { members: [], debts: [], open_entry_count: 0 },
    }),
  ),
  http.get("/api/v1/shared-accounts/10/transactions", () =>
    HttpResponse.json({
      data: [],
      meta: { current_page: 1, last_page: 1 },
    }),
  ),
];

function mockList(rows: readonly unknown[]): void {
  server.use(
    http.get("/api/v1/shared-accounts", () =>
      HttpResponse.json({ data: rows }),
    ),
  );
}

describe("shared accounts list", () => {
  beforeEach(() => {
    mockSession();
  });

  it("lists shared accounts with a link to the detail page", async () => {
    mockList([trip]);
    renderRoute("/shared");

    const link = await screen.findByRole("link", { name: /Urlaub/ });

    expect(link).toHaveAttribute("href", "/shared/10");
    expect(link).toHaveTextContent("anna, ben");
  });

  it("shows skeleton while loading", async () => {
    server.use(
      http.get("/api/v1/shared-accounts", async () => {
        await delay("infinite");

        return HttpResponse.json({ data: [] });
      }),
    );
    renderRoute("/shared");

    expect(
      await screen.findByTestId("shared-accounts-skeleton"),
    ).toBeInTheDocument();
  });

  it("shows an empty state", async () => {
    mockList([]);
    renderRoute("/shared");

    expect(
      await screen.findByText("Noch keine Gemeinschaftskonten."),
    ).toBeInTheDocument();
  });

  it("shows an error with retry", async () => {
    let calls = 0;
    server.use(
      http.get("/api/v1/shared-accounts", () => {
        calls += 1;

        return calls === 1
          ? new HttpResponse(null, { status: 500 })
          : HttpResponse.json({ data: [trip] });
      }),
    );
    renderRoute("/shared");

    await userEvent.click(
      await screen.findByRole("button", { name: "Erneut versuchen" }),
    );

    expect(await screen.findByRole("link", { name: /Urlaub/ })).toBeVisible();
  });
});

describe("shared account detail", () => {
  beforeEach(() => {
    mockSession();
  });

  it("shows the group name and settlement mode", async () => {
    server.use(
      http.get("/api/v1/shared-accounts/10", () =>
        HttpResponse.json({ data: trip }),
      ),
      ...groupDataHandlers,
    );
    renderRoute("/shared/10");

    expect(
      await screen.findByRole("heading", { name: "Urlaub" }),
    ).toBeVisible();
    expect(screen.getByText("Manueller Ausgleich")).toBeVisible();
  });

  it("shows not found on 404", async () => {
    server.use(
      http.get(
        "/api/v1/shared-accounts/99",
        () => new HttpResponse(null, { status: 404 }),
      ),
    );
    renderRoute("/shared/99");

    expect(
      await screen.findByText("Gemeinschaftskonto nicht gefunden."),
    ).toBeVisible();
  });

  it("is reached from the list", async () => {
    mockList([trip]);
    server.use(
      http.get("/api/v1/shared-accounts/10", () =>
        HttpResponse.json({ data: trip }),
      ),
      ...groupDataHandlers,
    );
    const { router } = renderRoute("/shared");

    await userEvent.click(await screen.findByRole("link", { name: /Urlaub/ }));

    await waitFor(() => {
      expect(locationOf(router)).toBe("/shared/10");
    });
  });
});
