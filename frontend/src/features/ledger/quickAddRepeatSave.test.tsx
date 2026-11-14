import { screen, waitFor, within } from "@testing-library/react";
import userEvent from "@testing-library/user-event";
import { http, HttpResponse } from "msw";

import type { Recurring } from "@/features/accounts/recurringApi";
import { todayIso } from "@/features/savings/schemas";
import { main, mockList } from "@/test/accounts";
import { server } from "@/test/msw-server";
import {
  created,
  fill,
  mockApi,
  openSheet,
  save,
  setStart,
  stubBrowser,
  turnOn,
} from "@/test/quickAddRepeat";
import { renderRoute } from "@/test/render";
import { csrfOk } from "@/test/session";

/** Opens the sheet, fills a repeating expense with an end date before the start and saves it against a 422. */
async function saveRejected(): Promise<HTMLElement> {
  mockList([main]);
  mockApi(422);
  renderRoute("/");

  const sheet = await openSheet();
  await fill(sheet);
  await turnOn(sheet);
  await userEvent.type(
    within(sheet).getByLabelText("Ende (optional)"),
    "2020-01-01",
  );
  await save(sheet);

  return sheet;
}

describe("quick-add repeat toggle, saving", () => {
  beforeEach(() => {
    stubBrowser();
    csrfOk();
  });

  it("creates a monthly rule instead of a booking, toasts and closes", async () => {
    mockList([main]);
    const calls = mockApi();
    renderRoute("/");

    const sheet = await openSheet();
    await fill(sheet);
    await userEvent.type(
      within(sheet).getByLabelText("Beschreibung"),
      "Netflix",
    );
    await turnOn(sheet);
    await setStart(sheet, "2026-11-05");
    await save(sheet);

    expect(
      await screen.findByText("Wiederkehrende Buchung angelegt."),
    ).toBeVisible();

    await waitFor(() => {
      expect(screen.queryByRole("dialog")).toBeNull();
    });

    expect(calls.rules).toStrictEqual([
      {
        account_id: 1,
        type: "expense",
        amount_cents: 1250,
        description: "Netflix",
        category_id: 7,
        payment_method: "cash",
        interval: "monthly",
        start_on: "2026-11-05",
      },
    ]);
    expect(calls.transactions).toBe(0);
  });

  it("creates a yearly income rule with an end date", async () => {
    mockList([main]);
    const calls = mockApi();
    renderRoute("/");

    const sheet = await openSheet();
    await userEvent.click(
      within(sheet).getByRole("radio", { name: "Einnahme" }),
    );
    await fill(sheet);
    await turnOn(sheet);
    await userEvent.click(
      within(sheet).getByRole("radio", { name: "Jährlich" }),
    );
    await userEvent.type(
      within(sheet).getByLabelText("Ende (optional)"),
      "2030-01-31",
    );
    await save(sheet);

    await waitFor(() => {
      expect(calls.rules).toStrictEqual([
        {
          account_id: 1,
          type: "income",
          amount_cents: 1250,
          category_id: 7,
          payment_method: "cash",
          interval: "yearly",
          start_on: todayIso(),
          end_on: "2030-01-31",
        },
      ]);
    });
  });

  it("puts 422 messages on the fields", async () => {
    const sheet = await saveRejected();

    expect(await within(sheet).findByText("Betrag zu hoch.")).toBeVisible();
    expect(
      within(sheet).getByText("Das Ende darf nicht vor dem Start liegen."),
    ).toBeVisible();
    expect(within(sheet).getByText("Kategorie existiert nicht.")).toBeVisible();
    expect(
      within(sheet).getByText("Bitte ein Startdatum wählen."),
    ).toBeVisible();
  });

  it("keeps the input, the toggle and the sheet after a 422", async () => {
    const sheet = await saveRejected();
    await within(sheet).findByText("Betrag zu hoch.");

    expect(within(sheet).getByLabelText("Betrag")).toHaveValue("12,5");
    expect(within(sheet).getByLabelText("Ende (optional)")).toHaveValue(
      "2020-01-01",
    );
    expect(
      within(sheet).getByRole("switch", { name: "Automatisch wiederholen" }),
    ).toBeChecked();
    expect(screen.getByRole("dialog")).toBeVisible();
  });

  it("validates like a single booking before it sends a rule", async () => {
    mockList([main]);
    const calls = mockApi();
    renderRoute("/");

    const sheet = await openSheet();
    await turnOn(sheet);
    await save(sheet);

    expect(
      await within(sheet).findByText("Bitte einen Betrag eingeben."),
    ).toBeVisible();
    expect(calls.rules).toHaveLength(0);
  });

  it("lists the new rule under Wiederkehrend", async () => {
    mockList([main]);
    mockApi();
    let rules: Recurring[] = [];
    server.use(
      http.get("/api/v1/recurring-transactions", () =>
        HttpResponse.json({ data: rules }),
      ),
      http.post("/api/v1/recurring-transactions", () => {
        rules = [created];

        return HttpResponse.json({ data: created }, { status: 201 });
      }),
    );
    renderRoute("/accounts");

    expect(
      await screen.findByText("Noch keine wiederkehrenden Buchungen."),
    ).toBeVisible();

    const sheet = await openSheet();
    await fill(sheet);
    await turnOn(sheet);
    await save(sheet);

    const list = await screen.findByRole("list", {
      name: "Wiederkehrende Buchungen",
    });

    expect(await within(list).findByText("Netflix")).toBeVisible();
  });
});
