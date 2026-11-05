import { screen, within } from "@testing-library/react";
import userEvent from "@testing-library/user-event";
import { http, HttpResponse } from "msw";

import { server } from "@/test/msw-server";
import { renderRoute } from "@/test/render";

interface Row {
  category: { id: number; name: string };
  cents: number;
}

const stats = {
  income: [{ category: { id: 3, name: "Gehalt" }, cents: 300000 }],
  expense: [
    { category: { id: 1, name: "Miete" }, cents: 80000 },
    { category: { id: 2, name: "Essen" }, cents: 20000 },
  ],
} satisfies { income: Row[]; expense: Row[] };

const requested: URL[] = [];

function mockStats(body: typeof stats | null = stats): void {
  server.use(
    http.get("/api/v1/stats/categories", ({ request }) => {
      requested.push(new URL(request.url));

      return HttpResponse.json({ data: body });
    }),
  );
}

describe("dashboard category chart", () => {
  beforeEach(() => {
    requested.length = 0;
    server.use(
      http.get("/api/v1/accounts", () => HttpResponse.json({ data: [] })),
      http.get("/api/v1/savings-goals", () => HttpResponse.json({ data: [] })),
    );
  });

  it("shows expense bars sorted by amount relative to the largest", async () => {
    mockStats();
    renderRoute("/");

    expect(
      await screen.findByRole("heading", { name: "Kategorien", level: 2 }),
    ).toBeVisible();

    const list = await screen.findByRole("list", { name: "Ausgaben" });
    const items = within(list).getAllByRole("listitem");

    expect(items.map((item) => item.textContent)).toStrictEqual([
      expect.stringMatching(/^Miete−800,00/u),
      expect.stringMatching(/^Essen−200,00/u),
    ]);
    expect(
      within(list)
        .getAllByTestId("bar-fill")
        .map((bar) => bar.style.width),
    ).toStrictEqual(["100%", "25%"]);
  });

  it("switches to income", async () => {
    mockStats();
    renderRoute("/");
    await screen.findByRole("list", { name: "Ausgaben" });

    await userEvent.click(screen.getByRole("radio", { name: "Einnahmen" }));

    const list = await screen.findByRole("list", { name: "Einnahmen" });

    expect(within(list).getByText("Gehalt")).toBeVisible();
    expect(list).toHaveTextContent(/\+\s?3\.000,00/u);
  });

  it("offers the same numbers as a table", async () => {
    mockStats();
    renderRoute("/");

    const table = await screen.findByRole("table", {
      name: "Ausgaben nach Kategorie",
    });

    expect(within(table).getByRole("cell", { name: "Essen" })).toBeVisible();
    expect(within(table).getByRole("cell", { name: /200,00/u })).toBeVisible();
  });

  it("requests the current month first and refetches on a period change", async () => {
    mockStats();
    renderRoute("/");
    await screen.findByRole("list", { name: "Ausgaben" });

    const first = requested[0];

    expect(first?.searchParams.get("from")).toMatch(/^\d{4}-\d{2}-01$/u);

    await userEvent.click(screen.getByRole("radio", { name: "Dieses Jahr" }));
    await screen.findByRole("list", { name: "Ausgaben" });

    const last = requested.at(-1);

    expect(requested.length).toBeGreaterThan(1);
    expect(last?.searchParams.get("from")).toMatch(/^\d{4}-01-01$/u);
    expect(last?.searchParams.get("to")).toMatch(/^\d{4}-\d{2}-\d{2}$/u);
  });

  it("shows an empty state", async () => {
    mockStats({ income: [], expense: [] });
    renderRoute("/");

    expect(
      await screen.findByText("Keine Ausgaben in diesem Zeitraum."),
    ).toBeVisible();
  });

  it("shows a skeleton while loading", async () => {
    server.use(
      http.get("/api/v1/stats/categories", async () => {
        await new Promise(() => undefined);
        return HttpResponse.json({ data: stats });
      }),
    );
    renderRoute("/");

    expect(
      await screen.findByRole("status", { name: "Kategorien werden geladen" }),
    ).toBeVisible();
  });

  it("shows an error and retries", async () => {
    server.use(
      http.get("/api/v1/stats/categories", () =>
        HttpResponse.json({ message: "x" }, { status: 500 }),
      ),
    );
    renderRoute("/");

    expect(
      await screen.findByRole("alert", {}, { timeout: 5000 }),
    ).toHaveTextContent("Kategorien konnten nicht geladen werden.");

    mockStats();
    await userEvent.click(
      screen.getByRole("button", { name: "Erneut versuchen" }),
    );

    expect(await screen.findByRole("list", { name: "Ausgaben" })).toBeVisible();
  });

  it("shows the server message of a 422", async () => {
    server.use(
      http.get("/api/v1/stats/categories", () =>
        HttpResponse.json(
          { message: "Der Zeitraum ist zu lang.", errors: { to: ["x"] } },
          { status: 422 },
        ),
      ),
    );
    renderRoute("/");

    expect(await screen.findByRole("alert")).toHaveTextContent(
      "Der Zeitraum ist zu lang.",
    );
  });
});
