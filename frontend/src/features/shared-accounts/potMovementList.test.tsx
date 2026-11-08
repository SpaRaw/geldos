import { screen, waitFor, within } from "@testing-library/react";
import userEvent from "@testing-library/user-event";
import { http, HttpResponse } from "msw";

import { prepareSheet } from "@/features/shared-accounts/expenseFixtures";
import { mockGroup } from "@/features/shared-accounts/groupFixtures";
import { cash, main, mockList } from "@/test/accounts";
import { server } from "@/test/msw-server";
import { renderRoute } from "@/test/render";
import { mockSession } from "@/test/session";

const url = "/api/v1/shared-accounts/10/pot/movements";

// Every keystroke re-renders the sheet; under coverage on a busy machine a typing journey takes longer.
vi.setConfig({ testTimeout: 15_000 });

const mine = {
  id: 1,
  user_id: 1,
  kind: "contribution",
  amount_cents: 100000,
  booked_on: "2026-05-02",
  description: "Mai",
  account_id: main.id,
  can_edit: true,
  created_at: "2026-05-02T00:00:00Z",
};

const theirs = {
  ...mine,
  id: 2,
  user_id: 2,
  kind: "payout",
  amount_cents: 2500,
  booked_on: "2026-05-01",
  description: null,
  account_id: null,
  can_edit: false,
};

function mockMovements(rows: readonly object[]): void {
  server.use(
    http.get(url, () =>
      HttpResponse.json({
        data: rows,
        meta: { current_page: 1, last_page: 1, total: rows.length },
      }),
    ),
  );
}

async function openEdit(): Promise<HTMLElement> {
  await userEvent.click(
    await screen.findByRole("button", { name: "Bewegung bearbeiten: Mai" }),
  );
  const sheet = await screen.findByRole("dialog", {
    name: "Bewegung bearbeiten",
  });
  await within(sheet).findByRole("radio", { name: main.name });

  return sheet;
}

describe("pot movements (GEM-16, GEM-18)", () => {
  beforeEach(() => {
    mockSession();
    prepareSheet();
    mockList([main, cash]);
    mockGroup({ pot: { active: true, balance_cents: 97500 } });
  });

  it("lists the movements of every member with kind, amount and date", async () => {
    mockMovements([mine, theirs]);
    renderRoute("/shared/10");

    const list = await screen.findByRole("list", {
      name: "Bewegungen der Kasse",
    });
    const rows = within(list).getAllByRole("listitem");

    expect(rows).toHaveLength(2);
    expect(rows[0]).toHaveTextContent(/Mai.*Einzahlung.*\+1\.000,00/su);
    expect(rows[1]).toHaveTextContent(/ben.*Auszahlung.*-25,00/su);
  });

  it("offers editing only on own movements", async () => {
    mockMovements([mine, theirs]);
    renderRoute("/shared/10");

    expect(
      await screen.findByRole("button", { name: "Bewegung bearbeiten: Mai" }),
    ).toBeVisible();
    expect(
      screen.getAllByRole("button", { name: /^Bewegung bearbeiten/u }),
    ).toHaveLength(1);
  });

  it("shows an empty state", async () => {
    mockMovements([]);
    renderRoute("/shared/10");

    expect(
      await screen.findByText("Noch keine Ein- oder Auszahlungen."),
    ).toBeVisible();
  });

  it("offers a retry when the list fails", async () => {
    let fail = true;
    server.use(
      http.get(url, () =>
        fail
          ? HttpResponse.json({}, { status: 500 })
          : HttpResponse.json({
              data: [mine],
              meta: { current_page: 1, last_page: 1, total: 1 },
            }),
      ),
    );
    renderRoute("/shared/10");

    expect(
      await screen.findByText("Die Bewegungen konnten nicht geladen werden."),
    ).toBeVisible();

    fail = false;
    await userEvent.click(
      screen.getByRole("button", { name: "Erneut versuchen" }),
    );

    expect(
      await screen.findByRole("button", { name: "Bewegung bearbeiten: Mai" }),
    ).toBeVisible();
  });

  it("sends the changed values and leaves an unchanged account out", async () => {
    mockMovements([mine]);
    let body: unknown = null;
    server.use(
      http.patch(`${url}/1`, async ({ request }) => {
        body = await request.json();

        return HttpResponse.json({ data: mine });
      }),
    );
    renderRoute("/shared/10");

    const sheet = await openEdit();
    const amount = within(sheet).getByLabelText("Betrag");

    expect(amount).toHaveValue("1000,00");

    await userEvent.clear(amount);
    await userEvent.type(amount, "300");
    await userEvent.click(
      within(sheet).getByRole("button", { name: "Speichern" }),
    );
    await screen.findByText("Bewegung geändert.");

    expect(body).toStrictEqual({
      amount_cents: 30000,
      booked_on: "2026-05-02",
      description: "Mai",
    });
  });

  it("moves a movement to another account", async () => {
    mockMovements([mine]);
    let body: unknown = null;
    server.use(
      http.patch(`${url}/1`, async ({ request }) => {
        body = await request.json();

        return HttpResponse.json({ data: mine });
      }),
    );
    renderRoute("/shared/10");

    const sheet = await openEdit();
    await userEvent.click(
      within(sheet).getByRole("radio", { name: cash.name }),
    );
    await userEvent.click(
      within(sheet).getByRole("button", { name: "Speichern" }),
    );
    await waitFor(() => {
      expect(body).toMatchObject({ account_id: cash.id });
    });
  });

  it("deletes after a confirmation", async () => {
    mockMovements([mine]);
    let deleted = false;
    server.use(
      http.delete(`${url}/1`, () => {
        deleted = true;

        return new HttpResponse(null, { status: 204 });
      }),
    );
    renderRoute("/shared/10");

    const sheet = await openEdit();
    await userEvent.click(
      within(sheet).getByRole("button", { name: "Löschen" }),
    );

    expect(deleted).toBe(false);

    await userEvent.click(
      within(sheet).getByRole("button", { name: "Endgültig löschen" }),
    );
    await screen.findByText("Bewegung gelöscht.");

    expect(deleted).toBe(true);
  });

  it("goes back from the delete confirmation", async () => {
    mockMovements([mine]);
    renderRoute("/shared/10");

    const sheet = await openEdit();
    await userEvent.click(
      within(sheet).getByRole("button", { name: "Löschen" }),
    );
    await userEvent.click(
      within(sheet).getByRole("button", { name: "Zurück" }),
    );

    expect(within(sheet).getByLabelText("Betrag")).toBeVisible();
  });

  it("shows a 422 at the field", async () => {
    mockMovements([mine]);
    server.use(
      http.patch(`${url}/1`, () =>
        HttpResponse.json(
          { message: "x", errors: { amount_cents: ["Zu viel."] } },
          { status: 422 },
        ),
      ),
    );
    renderRoute("/shared/10");

    const sheet = await openEdit();
    await userEvent.click(
      within(sheet).getByRole("button", { name: "Speichern" }),
    );

    expect(await within(sheet).findByText("Zu viel.")).toBeVisible();
  });
});
