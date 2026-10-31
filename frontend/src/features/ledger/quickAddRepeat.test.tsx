import { screen, waitFor, within } from "@testing-library/react";
import userEvent from "@testing-library/user-event";
import { http, HttpResponse } from "msw";

import { todayIso } from "@/features/savings/schemas";
import { cash, main, mockList } from "@/test/accounts";
import { server } from "@/test/msw-server";
import {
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

describe("quick-add repeat toggle", () => {
  beforeEach(() => {
    stubBrowser();
    csrfOk();
  });

  it("is off by default and shows no schedule fields", async () => {
    mockList([main]);
    mockApi();
    renderRoute("/");

    const sheet = await openSheet();

    expect(
      within(sheet).getByRole("switch", { name: "Automatisch wiederholen" }),
    ).not.toBeChecked();
    expect(within(sheet).getByLabelText("Datum")).toHaveValue(todayIso());
    expect(within(sheet).queryByLabelText("Start")).toBeNull();
    expect(within(sheet).queryByLabelText("Ende (optional)")).toBeNull();
    expect(
      within(sheet).queryByRole("radio", { name: "Monatlich" }),
    ).toBeNull();
  });

  it("books a single transaction while it is off", async () => {
    mockList([main]);
    const calls = mockApi();
    renderRoute("/");

    const sheet = await openSheet();
    await fill(sheet);
    await save(sheet);

    expect(await screen.findByText("Transaktion gespeichert.")).toBeVisible();
    expect(calls.transactions).toBe(1);
    expect(calls.rules).toHaveLength(0);
  });

  it("shows interval, start and end when switched on, and swaps the date for the start", async () => {
    mockList([main]);
    mockApi();
    renderRoute("/");

    const sheet = await openSheet();
    await turnOn(sheet);

    expect(
      within(sheet).getByRole("switch", { name: "Automatisch wiederholen" }),
    ).toBeChecked();
    expect(
      within(sheet).getByRole("radio", { name: "Monatlich" }),
    ).toBeChecked();
    expect(within(sheet).getByLabelText("Start")).toHaveValue(todayIso());
    expect(within(sheet).getByLabelText("Ende (optional)")).toHaveValue("");
    expect(within(sheet).queryByLabelText("Datum")).toBeNull();
  });

  it("hints the day of the month, or the date of a yearly rule", async () => {
    mockList([main]);
    mockApi();
    renderRoute("/");

    const sheet = await openSheet();
    await turnOn(sheet);
    await setStart(sheet, "2026-11-05");

    expect(
      within(sheet).getByText("Wird am 5. jedes Monats automatisch gebucht."),
    ).toBeVisible();

    await userEvent.click(
      within(sheet).getByRole("radio", { name: "Jährlich" }),
    );

    expect(
      within(sheet).getByText(
        "Wird jedes Jahr am 5. Nov. automatisch gebucht.",
      ),
    ).toBeVisible();
  });

  it("adds the end date to the hint", async () => {
    mockList([main]);
    mockApi();
    renderRoute("/");

    const sheet = await openSheet();
    await turnOn(sheet);
    await setStart(sheet, "2026-11-05");
    await userEvent.type(
      within(sheet).getByLabelText("Ende (optional)"),
      "2027-12-31",
    );

    expect(
      within(sheet).getByText(
        "Wird am 5. jedes Monats automatisch gebucht, bis 31.12.2027.",
      ),
    ).toBeVisible();

    await userEvent.click(
      within(sheet).getByRole("radio", { name: "Jährlich" }),
    );

    expect(
      within(sheet).getByText(
        "Wird jedes Jahr am 5. Nov. automatisch gebucht, bis 31.12.2027.",
      ),
    ).toBeVisible();
  });

  it("offers no repeat for a transfer and books it once", async () => {
    mockList([main, cash]);
    const calls = mockApi();
    const transfers: unknown[] = [];
    server.use(
      http.post("/api/v1/transfers", async ({ request }) => {
        transfers.push(await request.json());

        return HttpResponse.json({ data: { id: 5 } }, { status: 201 });
      }),
    );
    renderRoute("/");

    const sheet = await openSheet();
    await turnOn(sheet);
    await userEvent.click(
      within(sheet).getByRole("radio", { name: "Umbuchung" }),
    );

    expect(
      within(sheet).queryByRole("switch", { name: "Automatisch wiederholen" }),
    ).toBeNull();
    expect(within(sheet).getByLabelText("Datum")).toBeVisible();

    await userEvent.type(within(sheet).getByLabelText("Betrag"), "20");
    await userEvent.click(
      within(within(sheet).getByRole("radiogroup", { name: "Nach" })).getByRole(
        "radio",
        { name: "Bargeld" },
      ),
    );
    await save(sheet);

    await waitFor(() => {
      expect(transfers).toHaveLength(1);
    });

    expect(calls.rules).toHaveLength(0);
  });
});
