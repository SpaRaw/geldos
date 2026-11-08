import { screen, within } from "@testing-library/react";
import userEvent from "@testing-library/user-event";
import { http, HttpResponse } from "msw";

import { main, mockList } from "@/test/accounts";
import { server } from "@/test/msw-server";
import { renderRoute } from "@/test/render";
import { mockSettings } from "@/test/session";
import { txRow } from "@/test/transactions";

const contribution = txRow({
  id: 1,
  amount_cents: 100000,
  description: "Einzahlung in die Kasse von Zuhause",
  shared_account_id: 10,
  shared_pot_movement_id: 5,
  can_edit: false,
});

const payout = txRow({
  id: 2,
  type: "income",
  amount_cents: 2500,
  description: "Auszahlung aus der Kasse von Zuhause",
  shared_account_id: 10,
  shared_pot_movement_id: 6,
  can_edit: false,
  direction: "in",
});

function mockRows(): void {
  mockSettings();
  mockList([main]);
  server.use(
    http.get("/api/v1/categories", () => HttpResponse.json({ data: [] })),
    http.get(`/api/v1/accounts/${String(main.id)}/transactions`, () =>
      HttpResponse.json({
        data: [contribution, payout],
        meta: { next_cursor: null },
      }),
    ),
  );
}

describe("pot rows on the account detail page (VER-07)", () => {
  it("tags a contribution and a payout", async () => {
    mockRows();
    renderRoute(`/accounts/${String(main.id)}`);

    expect(
      await screen.findByText("Einzahlung in die Gemeinschaftskasse"),
    ).toBeVisible();
    expect(
      screen.getByText("Auszahlung aus der Gemeinschaftskasse"),
    ).toBeVisible();
  });

  it("opens read-only with a link to the group", async () => {
    mockRows();
    renderRoute(`/accounts/${String(main.id)}`);

    await userEvent.click(
      await screen.findByRole("button", {
        name: /Einzahlung in die Kasse von Zuhause/u,
      }),
    );
    const sheet = await screen.findByRole("dialog");

    expect(
      within(sheet).getByRole("link", { name: "Zur Gruppe" }),
    ).toHaveAttribute("href", "/shared/10");
    expect(
      within(sheet).queryByRole("button", { name: "Speichern" }),
    ).not.toBeInTheDocument();
    expect(
      within(sheet).queryByRole("button", { name: "Löschen" }),
    ).not.toBeInTheDocument();
  });
});
