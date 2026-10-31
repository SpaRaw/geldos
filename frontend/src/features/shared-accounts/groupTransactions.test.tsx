import { screen, within } from "@testing-library/react";
import userEvent from "@testing-library/user-event";
import { http, HttpResponse } from "msw";

import { mockGroup, tx } from "@/features/shared-accounts/groupFixtures";
import { server } from "@/test/msw-server";
import { renderRoute } from "@/test/render";
import { mockSession } from "@/test/session";

const twoRows = {
  1: {
    data: [
      tx("Pizza", 1, [
        [1, 1000],
        [2, 1000],
      ]),
      tx("Taxi", 2, [
        [2, 3000],
        [3, 3000],
      ]),
    ],
    meta: { current_page: 1, last_page: 1 },
  },
};

describe("group transaction list", () => {
  beforeEach(() => {
    mockSession();
  });

  it("shows description, date, amount, payer and people count", async () => {
    mockGroup({ pages: twoRows });
    renderRoute("/shared/10");

    const list = await screen.findByRole("list", { name: "Buchungen" });
    const [pizza, taxi] = within(list).getAllByRole("listitem");

    expect(pizza).toHaveTextContent("Pizza");
    expect(pizza).toHaveTextContent("12.10.2026");
    expect(pizza).toHaveTextContent("20,00 €");
    expect(pizza).toHaveTextContent("Du hast bezahlt");
    expect(taxi).toHaveTextContent("ben hat bezahlt");
  });

  it("counts the people on the split", async () => {
    mockGroup({ pages: twoRows });
    renderRoute("/shared/10");

    const list = await screen.findByRole("list", { name: "Buchungen" });

    expect(within(list).getAllByText("2 Personen")).toHaveLength(2);
  });

  it("shows my share, or not involved when I have none", async () => {
    mockGroup({ pages: twoRows });
    renderRoute("/shared/10");

    const list = await screen.findByRole("list", { name: "Buchungen" });
    const [pizza, taxi] = within(list).getAllByRole("listitem");

    expect(pizza).toHaveTextContent("Dein Anteil 10,00 €");
    expect(taxi).toHaveTextContent("nicht beteiligt");
  });

  it("signs the amount: money in is + in the accent color, money out is -", async () => {
    mockGroup({
      pages: {
        1: {
          data: [
            { ...tx("Gehalt", 1, [[1, 5000]]), type: "income" },
            tx("Taxi", 2, [
              [2, 3000],
              [3, 3000],
            ]),
          ],
          meta: { current_page: 1, last_page: 1 },
        },
      },
    });
    renderRoute("/shared/10");

    const list = await screen.findByRole("list", { name: "Buchungen" });

    expect(within(list).getByText("+50,00 €")).toHaveClass("text-brand-300");
    expect(within(list).getByText("-60,00 €")).toHaveClass("text-foreground");
  });

  it("falls back when a transaction has no description", async () => {
    mockGroup({
      pages: {
        1: {
          data: [tx(null, 1, [[1, 500]])],
          meta: { current_page: 1, last_page: 1 },
        },
      },
    });
    renderRoute("/shared/10");

    expect(await screen.findByText("Ohne Beschreibung")).toBeVisible();
  });

  it("words the payer when they are no longer a member", async () => {
    mockGroup({
      pages: {
        1: {
          data: [tx("Kino", 99, [[1, 500]])],
          meta: { current_page: 1, last_page: 1 },
        },
      },
    });
    renderRoute("/shared/10");

    expect(
      await screen.findByText("Ein ehemaliges Mitglied hat bezahlt"),
    ).toBeVisible();
  });

  it("shows the empty state", async () => {
    mockGroup();
    renderRoute("/shared/10");

    expect(await screen.findByText("Noch keine Buchungen.")).toBeVisible();
  });

  it("loads more transactions", async () => {
    mockGroup({
      pages: {
        1: {
          data: [tx("Pizza", 1, [[1, 1000]])],
          meta: { current_page: 1, last_page: 2 },
        },
        2: {
          data: [tx("Taxi", 2, [[2, 3000]])],
          meta: { current_page: 2, last_page: 2 },
        },
      },
    });
    renderRoute("/shared/10");

    await userEvent.click(
      await screen.findByRole("button", { name: "Mehr laden" }),
    );

    expect(await screen.findByText("Taxi")).toBeVisible();
    expect(screen.getByText("Pizza")).toBeVisible();
    expect(screen.queryByRole("button", { name: "Mehr laden" })).toBeNull();
  });

  it("retries after an error", async () => {
    mockGroup();
    let fail = true;
    server.use(
      http.get("/api/v1/shared-accounts/10/transactions", () => {
        if (fail) {
          return new HttpResponse(null, { status: 500 });
        }

        return HttpResponse.json({
          data: [tx("Pizza", 1, [[1, 1000]])],
          meta: { current_page: 1, last_page: 1 },
        });
      }),
    );
    renderRoute("/shared/10");

    expect(
      await screen.findByText("Buchungen konnten nicht geladen werden."),
    ).toBeVisible();

    fail = false;
    await userEvent.click(
      screen.getByRole("button", { name: "Erneut versuchen" }),
    );

    expect(await screen.findByText("Pizza")).toBeVisible();
  });
});
