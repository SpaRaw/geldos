import { fireEvent, screen, within } from "@testing-library/react";
import userEvent from "@testing-library/user-event";
import { http, HttpResponse } from "msw";

import { cash, main, mockList } from "@/test/accounts";
import { server } from "@/test/msw-server";
import { renderRoute } from "@/test/render";

interface Tx {
  id: number;
  account_id: number;
  counter_account_id: number | null;
  type: "income" | "expense" | "transfer";
  amount_cents: number;
  booked_on: string;
  description: string | null;
  category: { id: number; name: string } | null;
  direction: "in" | "out";
}

function tx(overrides: Partial<Tx> & { id: number }): Tx {
  return {
    account_id: 1,
    counter_account_id: null,
    type: "expense",
    amount_cents: 2500,
    booked_on: "2026-05-15",
    description: null,
    category: null,
    direction: "out",
    ...overrides,
  };
}

/** Serves `pages` in order, one per request; records every query string. */
function mockTransactions(pages: Tx[][]): string[] {
  const queries: string[] = [];
  server.use(
    http.get("/api/v1/accounts/:id/transactions", ({ request }) => {
      const url = new URL(request.url);
      queries.push(url.search);
      const index = url.searchParams.has("cursor") ? 1 : 0;
      const next = index + 1 < pages.length ? `c${String(index + 1)}` : null;

      return HttpResponse.json({
        data: pages[index] ?? [],
        meta: { next_cursor: next },
      });
    }),
    http.get("/api/v1/categories", () =>
      HttpResponse.json({
        data: [
          { id: 7, name: "Lebensmittel" },
          { id: 8, name: "Gehalt" },
        ],
      }),
    ),
  );

  return queries;
}

describe("account detail page", () => {
  beforeEach(() => {
    vi.useFakeTimers({
      toFake: ["Date"],
      now: new Date("2026-05-20T10:00:00"),
    });
    mockList([main, cash]);
  });

  afterEach(() => {
    vi.useRealTimers();
  });

  it("shows name and balance, defaults to the current month", async () => {
    const queries = mockTransactions([[tx({ id: 1 })]]);
    renderRoute("/accounts/1");

    expect(
      await screen.findByRole("heading", { name: "Girokonto" }),
    ).toBeInTheDocument();
    expect(screen.getByTestId("account-balance")).toHaveTextContent("1.234,56");

    await screen.findByText("25,00", { exact: false });

    expect(queries[0]).toContain("from=2026-05-01");
    expect(queries[0]).toContain("to=2026-05-31");
    expect(queries[0]).not.toContain("category_id");
  });

  it("groups by date and signs amounts", async () => {
    mockTransactions([
      [
        tx({
          id: 1,
          type: "income",
          direction: "in",
          amount_cents: 100000,
          description: "Lohn",
        }),
        tx({ id: 2, description: "Rewe" }),
        tx({ id: 3, booked_on: "2026-05-10", description: "Kiosk" }),
      ],
    ]);
    renderRoute("/accounts/1");

    const groups = await screen.findAllByRole("group");

    expect(groups).toHaveLength(2);
    expect(
      within(
        screen.getByRole("group", { name: /15\. Mai 2026/u }),
      ).getAllByRole("listitem"),
    ).toHaveLength(2);
    expect(screen.getByText("+1.000,00", { exact: false })).toBeInTheDocument();
    expect(screen.getAllByText("-25,00", { exact: false })).toHaveLength(2);
  });

  it("refetches with the picked category and period", async () => {
    const queries = mockTransactions([[tx({ id: 1 })]]);
    renderRoute("/accounts/1");
    await screen.findByText("-25,00", { exact: false });

    await userEvent.selectOptions(
      await screen.findByLabelText("Kategorie"),
      "Gehalt",
    );
    fireEvent.change(screen.getByLabelText("Von"), {
      target: { value: "2026-04-01" },
    });
    fireEvent.change(screen.getByLabelText("Bis"), {
      target: { value: "2026-04-30" },
    });

    await vi.waitFor(() => {
      expect(queries.at(-1)).toContain("category_id=8");
      expect(queries.at(-1)).toContain("from=2026-04-01");
      expect(queries.at(-1)).toContain("to=2026-04-30");
    });
  });

  it("loads more with the cursor", async () => {
    const queries = mockTransactions([
      [tx({ id: 1, description: "Erste" })],
      [tx({ id: 2, description: "Zweite" })],
    ]);
    renderRoute("/accounts/1");
    await screen.findByText("Erste");

    await userEvent.click(screen.getByRole("button", { name: "Mehr laden" }));

    expect(await screen.findByText("Zweite")).toBeInTheDocument();
    expect(screen.getByText("Erste")).toBeInTheDocument();
    expect(queries.at(-1)).toContain("cursor=c1");
    expect(
      screen.queryByRole("button", { name: "Mehr laden" }),
    ).not.toBeInTheDocument();
  });

  it("shows transfer direction and counter account", async () => {
    mockTransactions([
      [
        tx({
          id: 1,
          type: "transfer",
          counter_account_id: 2,
          direction: "out",
        }),
        tx({
          id: 2,
          type: "transfer",
          account_id: 2,
          counter_account_id: 1,
          direction: "in",
          amount_cents: 4000,
        }),
      ],
    ]);
    renderRoute("/accounts/1");

    expect(
      await screen.findByText("Überweisung an Bargeld"),
    ).toBeInTheDocument();
    expect(screen.getByText("Überweisung von Bargeld")).toBeInTheDocument();
    expect(screen.getByText("+40,00", { exact: false })).toBeInTheDocument();
    expect(screen.getByText("-25,00", { exact: false })).toBeInTheDocument();
  });

  it("shows an empty state", async () => {
    mockTransactions([[]]);
    renderRoute("/accounts/1");

    expect(
      await screen.findByText("Keine Transaktionen in diesem Zeitraum."),
    ).toBeInTheDocument();
  });

  it("offers retry when the list fails", async () => {
    server.use(
      http.get("/api/v1/accounts/:id/transactions", () =>
        HttpResponse.json({}, { status: 500 }),
      ),
      http.get("/api/v1/categories", () => HttpResponse.json({ data: [] })),
    );
    renderRoute("/accounts/1");

    expect(await screen.findByRole("alert")).toHaveTextContent(
      "Transaktionen konnten nicht geladen werden.",
    );
    expect(
      screen.getByRole("button", { name: "Erneut versuchen" }),
    ).toBeInTheDocument();
  });

  it("says so for an unknown account", async () => {
    mockTransactions([[]]);
    renderRoute("/accounts/99");

    expect(await screen.findByRole("alert")).toHaveTextContent(
      "Konto nicht gefunden.",
    );
  });

  it("links to the account from the accounts page", async () => {
    renderRoute("/accounts");

    const link = await screen.findByRole("link", { name: "Girokonto" });

    expect(link).toHaveAttribute("href", "/accounts/1");
  });
});
