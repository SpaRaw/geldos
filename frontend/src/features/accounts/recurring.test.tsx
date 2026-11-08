import { screen, waitFor, within } from "@testing-library/react";
import userEvent from "@testing-library/user-event";
import { http, HttpResponse } from "msw";

import { cash, main, mockList } from "@/test/accounts";
import { server } from "@/test/msw-server";
import { mockRules, openEditSheet, rent, salary } from "@/test/recurring";
import { renderRoute } from "@/test/render";
import { csrfOk } from "@/test/session";

describe("recurring section", () => {
  it("lists rules with repeat meta, next date, account and signed amount", async () => {
    mockList([main, cash]);
    mockRules([rent, salary]);
    renderRoute("/accounts");

    const list = await screen.findByRole("list", {
      name: "Wiederkehrende Buchungen",
    });
    const rows = within(list).getAllByRole("listitem");

    expect(rows).toHaveLength(2);
    expect(rows[0]).toHaveTextContent(
      /Miete\s*monatlich · nächste 1\. Nov\. · Girokonto\s*-800,00/u,
    );
    expect(rows[1]).toHaveTextContent(
      /Gehalt\s*jährlich · beendet · Bargeld\s*\+2\.500,00/u,
    );
  });

  it("keeps the list working with a shared rule, which has no account", async () => {
    mockList([main]);
    mockRules([
      rent,
      { ...rent, id: 90, description: "Miete Kasse", account_id: null },
    ]);
    renderRoute("/accounts");

    const list = await screen.findByRole("list", {
      name: "Wiederkehrende Buchungen",
    });
    const rows = within(list).getAllByRole("listitem");

    expect(rows).toHaveLength(2);
    expect(rows[1]).toHaveTextContent(/Miete Kasse\s*monatlich/u);
    expect(rows[1]).not.toHaveTextContent("Girokonto");
  });

  it.each([
    ["contribution", "Einzahlung in die Kasse"],
    ["payout", "Auszahlung aus der Kasse"],
  ] as const)(
    "names a pot %s rule, which has no category",
    async (kind, name) => {
      mockList([main]);
      mockRules([
        {
          ...rent,
          id: 91,
          description: null,
          category: null,
          pot_movement_kind: kind,
        },
      ]);
      renderRoute("/accounts");

      expect(
        await screen.findByRole("button", { name: `${name} bearbeiten` }),
      ).toBeVisible();
    },
  );

  it("gives every row a pencil named after the rule", async () => {
    mockList([main, cash]);
    mockRules([rent, salary]);
    renderRoute("/accounts");

    expect(
      await screen.findByRole("button", { name: "Miete bearbeiten" }),
    ).toBeVisible();
    expect(
      screen.getByRole("button", { name: "Gehalt bearbeiten" }),
    ).toBeVisible();
  });

  it("shows an empty state", async () => {
    mockList([main]);
    mockRules([]);
    renderRoute("/accounts");

    expect(
      await screen.findByText("Noch keine wiederkehrenden Buchungen."),
    ).toBeVisible();
  });

  it("offers a retry when the list fails", async () => {
    mockList([main]);
    let fail = true;
    server.use(
      http.get("/api/v1/recurring-transactions", () =>
        fail
          ? HttpResponse.json({}, { status: 500 })
          : HttpResponse.json({ data: [rent] }),
      ),
    );
    renderRoute("/accounts");

    expect(
      await screen.findByText(
        "Wiederkehrende Buchungen konnten nicht geladen werden.",
      ),
    ).toBeVisible();

    fail = false;
    await userEvent.click(
      screen.getByRole("button", { name: "Erneut versuchen" }),
    );

    expect(await screen.findByText("Miete")).toBeVisible();
  });
});

describe("edit sheet", () => {
  it("saves amount, interval and end date, then refetches the list", async () => {
    csrfOk();
    mockList([main]);
    const rules = mockRules([rent]);
    let body: unknown = null;
    server.use(
      http.patch("/api/v1/recurring-transactions/5", async ({ request }) => {
        body = await request.json();

        return HttpResponse.json({ data: rent });
      }),
    );
    renderRoute("/accounts");
    const dialog = await openEditSheet();

    expect(within(dialog).getByLabelText("Betrag")).toHaveValue("800,00");
    expect(within(dialog).getByText("Nächste Buchung: 1. Nov.")).toBeVisible();

    await userEvent.clear(within(dialog).getByLabelText("Betrag"));
    await userEvent.type(within(dialog).getByLabelText("Betrag"), "850,5");
    await userEvent.click(
      within(dialog).getByRole("radio", { name: "Jährlich" }),
    );
    await userEvent.type(
      within(dialog).getByLabelText("Ende (optional)"),
      "2027-12-31",
    );
    await userEvent.click(
      within(dialog).getByRole("button", { name: "Speichern" }),
    );

    await waitFor(() => {
      expect(body).toStrictEqual({
        amount_cents: 85050,
        interval: "yearly",
        end_on: "2027-12-31",
      });
    });

    expect(
      await screen.findByText("Wiederkehrende Buchung gespeichert."),
    ).toBeVisible();

    await waitFor(() => {
      expect(rules.fetches()).toBe(2);
    });
  });

  it("sends an empty end date as null", async () => {
    csrfOk();
    mockList([main]);
    mockRules([{ ...rent, end_on: "2027-01-01" }]);
    let body: unknown = null;
    server.use(
      http.patch("/api/v1/recurring-transactions/5", async ({ request }) => {
        body = await request.json();

        return HttpResponse.json({ data: rent });
      }),
    );
    renderRoute("/accounts");
    const dialog = await openEditSheet();

    await userEvent.clear(within(dialog).getByLabelText("Ende (optional)"));
    await userEvent.click(
      within(dialog).getByRole("button", { name: "Speichern" }),
    );

    await waitFor(() => {
      expect(body).toStrictEqual({
        amount_cents: 80000,
        interval: "monthly",
        end_on: null,
      });
    });
  });

  it("rejects a zero amount without calling the API", async () => {
    mockList([main]);
    mockRules([rent]);
    renderRoute("/accounts");
    const dialog = await openEditSheet();

    await userEvent.clear(within(dialog).getByLabelText("Betrag"));
    await userEvent.type(within(dialog).getByLabelText("Betrag"), "0");
    await userEvent.click(
      within(dialog).getByRole("button", { name: "Speichern" }),
    );

    expect(
      await within(dialog).findByText("Der Betrag muss größer als 0 sein."),
    ).toBeVisible();
  });

  it("shows API field errors (422) and keeps the input", async () => {
    csrfOk();
    mockList([main]);
    mockRules([rent]);
    server.use(
      http.patch("/api/v1/recurring-transactions/5", () =>
        HttpResponse.json(
          {
            message: "invalid",
            errors: { end_on: ["Das Ende darf nicht vor dem Start liegen."] },
          },
          { status: 422 },
        ),
      ),
    );
    renderRoute("/accounts");
    const dialog = await openEditSheet();

    await userEvent.type(
      within(dialog).getByLabelText("Ende (optional)"),
      "2026-01-01",
    );
    await userEvent.click(
      within(dialog).getByRole("button", { name: "Speichern" }),
    );

    expect(
      await within(dialog).findByText(
        "Das Ende darf nicht vor dem Start liegen.",
      ),
    ).toBeVisible();
    expect(within(dialog).getByLabelText("Ende (optional)")).toHaveValue(
      "2026-01-01",
    );
  });

  it("shows an amount_cents 422 error on the amount field", async () => {
    csrfOk();
    mockList([main]);
    mockRules([rent]);
    server.use(
      http.patch("/api/v1/recurring-transactions/5", () =>
        HttpResponse.json(
          {
            message: "invalid",
            errors: { amount_cents: ["Der Betrag ist zu hoch."] },
          },
          { status: 422 },
        ),
      ),
    );
    renderRoute("/accounts");
    const dialog = await openEditSheet();

    await userEvent.click(
      within(dialog).getByRole("button", { name: "Speichern" }),
    );

    expect(
      await within(dialog).findByText("Der Betrag ist zu hoch."),
    ).toBeVisible();
    expect(within(dialog).getByLabelText("Betrag")).toBeInvalid();
  });

  it("toasts a generic error when saving fails", async () => {
    csrfOk();
    mockList([main]);
    mockRules([rent]);
    server.use(
      http.patch("/api/v1/recurring-transactions/5", () =>
        HttpResponse.json({}, { status: 500 }),
      ),
    );
    renderRoute("/accounts");
    const dialog = await openEditSheet();

    await userEvent.click(
      within(dialog).getByRole("button", { name: "Speichern" }),
    );

    expect(await screen.findByText(/Etwas ist schiefgelaufen/u)).toBeVisible();
    expect(screen.getByRole("dialog")).toBeVisible();
  });
});
