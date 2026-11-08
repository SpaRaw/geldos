import { screen, within } from "@testing-library/react";
import userEvent from "@testing-library/user-event";
import { http, HttpResponse } from "msw";

import {
  mockWrites,
  openNewExpense,
  pickCategory,
  prepareSheet,
  save,
  saveAndWait,
  typeAmount,
  type Recorded,
} from "@/features/shared-accounts/expenseFixtures";
import { mockGroup, tx } from "@/features/shared-accounts/groupFixtures";
import { server } from "@/test/msw-server";
import { renderRoute } from "@/test/render";
import { mockSession } from "@/test/session";

const activePot = { active: true, balance_cents: 200000 };

// Every keystroke re-renders the sheet; under coverage on a busy machine a typing journey takes longer.
vi.setConfig({ testTimeout: 15_000 });

const potEntry = {
  ...tx("Miete", 1, [
    [1, 60000],
    [2, 60000],
  ]),
  paid_by: null,
  paid_from_pot: true,
  created_by: 1,
  can_edit: true,
};

describe("repeating shared entries (GEM-17, TRA-05)", () => {
  beforeEach(() => {
    mockSession();
    prepareSheet();
  });

  it("books a monthly rule from the pot", async () => {
    mockGroup({ pot: activePot });
    let body: unknown = null;
    server.use(
      http.post(
        "/api/v1/shared-accounts/10/recurring-transactions",
        async ({ request }) => {
          body = await request.json();

          return HttpResponse.json({ data: {} }, { status: 201 });
        },
      ),
    );
    const requests: Recorded[] = [];
    mockWrites(requests);
    renderRoute("/shared/10");

    const sheet = await openNewExpense();
    await typeAmount(sheet, "1200");
    await pickCategory(sheet);
    await userEvent.click(
      await within(sheet).findByRole("radio", { name: "Kasse" }),
    );
    await userEvent.click(
      within(sheet).getByRole("switch", { name: "Automatisch wiederholen" }),
    );
    await saveAndWait(sheet, "Wiederkehrende Buchung angelegt.");

    expect(body).toMatchObject({
      type: "expense",
      amount_cents: 120000,
      interval: "monthly",
      paid_from_pot: true,
      split: { mode: "equal" },
    });
    expect(body).not.toHaveProperty("paid_by");
    expect(body).not.toHaveProperty("booked_on");
    expect(requests).toHaveLength(0);
  });

  it("repeats with a member as payer and offers no open payer", async () => {
    mockGroup({ pot: activePot });
    let body: unknown = null;
    server.use(
      http.post(
        "/api/v1/shared-accounts/10/recurring-transactions",
        async ({ request }) => {
          body = await request.json();

          return HttpResponse.json({ data: {} }, { status: 201 });
        },
      ),
    );
    renderRoute("/shared/10");

    const sheet = await openNewExpense();
    await typeAmount(sheet, "30");
    await pickCategory(sheet);
    await userEvent.click(within(sheet).getByRole("radio", { name: "Offen" }));
    await userEvent.click(
      within(sheet).getByRole("switch", { name: "Automatisch wiederholen" }),
    );

    expect(
      within(sheet).queryByRole("radio", { name: "Offen" }),
    ).not.toBeInTheDocument();
    expect(within(sheet).getByRole("radio", { name: "Ich" })).toBeChecked();

    await saveAndWait(sheet, "Wiederkehrende Buchung angelegt.");

    expect(body).toMatchObject({ paid_by: 1 });
    expect(body).not.toHaveProperty("paid_from_pot");
  });

  it("shows the server's error at the end date of a rule", async () => {
    mockGroup({ pot: activePot });
    server.use(
      http.post("/api/v1/shared-accounts/10/recurring-transactions", () =>
        HttpResponse.json(
          { message: "x", errors: { end_on: ["Ende vor Start."] } },
          { status: 422 },
        ),
      ),
    );
    renderRoute("/shared/10");

    const sheet = await openNewExpense();
    await typeAmount(sheet, "30");
    await pickCategory(sheet);
    await userEvent.click(
      within(sheet).getByRole("switch", { name: "Automatisch wiederholen" }),
    );
    await save(sheet);

    expect(await within(sheet).findByText("Ende vor Start.")).toBeVisible();
  });

  it("offers repeat on new entries only", async () => {
    mockGroup({
      pot: activePot,
      pages: {
        1: { data: [potEntry], meta: { current_page: 1, last_page: 1 } },
      },
    });
    renderRoute("/shared/10");

    await userEvent.click(
      await screen.findByRole("button", { name: "Buchung bearbeiten: Miete" }),
    );
    const sheet = await screen.findByRole("dialog", {
      name: "Buchung bearbeiten",
    });
    await within(sheet).findByLabelText("Betrag");

    expect(
      within(sheet).queryByRole("switch", { name: "Automatisch wiederholen" }),
    ).not.toBeInTheDocument();
  });
});
