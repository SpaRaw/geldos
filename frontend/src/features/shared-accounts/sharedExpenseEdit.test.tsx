import { screen, waitFor, within } from "@testing-library/react";
import userEvent from "@testing-library/user-event";
import { http, HttpResponse } from "msw";

import {
  memberInput,
  mockWrites,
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

const mine = {
  ...tx("Pizza", 1, [
    [1, 1000],
    [2, 1000],
  ]),
  can_edit: true,
};
const theirs = tx("Taxi", 2, [
  [2, 3000],
  [3, 3000],
]);

function listOf(...rows: readonly object[]): Record<number, object> {
  return { 1: { data: rows, meta: { current_page: 1, last_page: 1 } } };
}

async function openEdit(name: string): Promise<HTMLElement> {
  await userEvent.click(
    await screen.findByRole("button", { name: `Buchung bearbeiten: ${name}` }),
  );
  const sheet = await screen.findByRole("dialog", {
    name: "Buchung bearbeiten",
  });
  await within(sheet).findByLabelText("Betrag");

  return sheet;
}

function deleteButton(sheet: HTMLElement): HTMLElement {
  return within(sheet).getByRole("button", { name: "Löschen" });
}

// Every keystroke re-renders the sheet; under coverage on a busy machine a typing journey needs more than 5 s.
vi.setConfig({ testTimeout: 15_000 });

describe("edit a shared expense", () => {
  beforeEach(() => {
    mockSession();
    prepareSheet();
  });

  it("offers editing on my own rows only", async () => {
    mockGroup({ pages: listOf(mine, theirs) });
    renderRoute("/shared/10");

    const list = await screen.findByRole("list", { name: "Buchungen" });

    expect(
      within(list).getAllByRole("button", { name: /^Buchung bearbeiten/u }),
    ).toHaveLength(1);
    expect(
      within(list).getByRole("button", { name: "Buchung bearbeiten: Pizza" }),
    ).toBeVisible();
    expect(
      within(list).queryByRole("button", { name: "Buchung bearbeiten: Taxi" }),
    ).toBeNull();
  });

  it("opens the entry with its amount, text, date and category", async () => {
    mockGroup({ pages: listOf(mine) });
    renderRoute("/shared/10");

    const sheet = await openEdit("Pizza");

    expect(within(sheet).getByLabelText("Betrag")).toHaveValue("20,00");
    expect(within(sheet).getByLabelText("Beschreibung")).toHaveValue("Pizza");
    expect(within(sheet).getByLabelText("Datum")).toHaveValue("2026-10-12");
    expect(
      within(sheet).getByRole("combobox", { name: "Kategorie: Lebensmittel" }),
    ).toBeVisible();
  });

  it("opens the entry with its payer and the people who took part", async () => {
    mockGroup({ pages: listOf(mine) });
    renderRoute("/shared/10");

    const sheet = await openEdit("Pizza");
    const people = within(
      within(sheet).getByRole("group", { name: "Beteiligte" }),
    ).getAllByRole("button");

    expect(within(sheet).getByRole("radio", { name: "Ich" })).toBeChecked();
    expect(people.map((person) => person.ariaPressed)).toStrictEqual([
      "true",
      "true",
      "false",
    ]);
  });

  it("saves the change with a PATCH", async () => {
    mockGroup({ pages: listOf(mine) });
    const requests: Recorded[] = [];
    mockWrites(requests);
    renderRoute("/shared/10");

    const sheet = await openEdit("Pizza");
    await typeAmount(sheet, "30");
    await saveAndWait(sheet, "Buchung aktualisiert.");

    expect(requests[0]).toMatchObject({
      method: "PATCH",
      url: `/api/v1/shared-accounts/10/transactions/${String(mine.id)}`,
      body: {
        type: "expense",
        amount_cents: 3000,
        description: "Pizza",
        category_id: 7,
        paid_by: 1,
        split: {
          mode: "equal",
          participants: [{ user_id: 1 }, { user_id: 2 }],
        },
      },
    });

    await waitFor(() => {
      expect(screen.queryByRole("dialog")).toBeNull();
    });
  });

  it("fills in the typed amounts of an absolute split", async () => {
    const entry = {
      ...tx("Hotel", 1, [
        [1, 400],
        [2, 300],
        [3, 300],
      ]),
      can_edit: true,
      split: {
        mode: "absolute",
        shares: [
          { user_id: 1, share_cents: 400, input_value: 400 },
          { user_id: 2, share_cents: 300, input_value: 300 },
          { user_id: 3, share_cents: 300, input_value: 300 },
        ],
      },
    };
    mockGroup({ pages: listOf(entry) });
    renderRoute("/shared/10");

    const sheet = await openEdit("Hotel");

    expect(within(sheet).getByRole("radio", { name: "Beträge" })).toBeChecked();
    expect(memberInput(sheet, "Du")).toHaveValue("4,00");
    expect(memberInput(sheet, "ben")).toHaveValue("3,00");
    expect(within(sheet).getByRole("status")).toHaveTextContent("✓");
  });

  it("fills in the typed percent of a percent split", async () => {
    const entry = {
      ...tx("Bahn", 1, [
        [1, 500],
        [2, 500],
      ]),
      can_edit: true,
      split: {
        mode: "percent",
        shares: [
          { user_id: 1, share_cents: 500, input_value: 3333 },
          { user_id: 2, share_cents: 500, input_value: 6667 },
        ],
      },
    };
    mockGroup({ pages: listOf(entry) });
    renderRoute("/shared/10");

    const sheet = await openEdit("Bahn");

    expect(within(sheet).getByRole("radio", { name: "Prozent" })).toBeChecked();
    expect(memberInput(sheet, "Du")).toHaveValue("33,33");
    expect(memberInput(sheet, "ben")).toHaveValue("66,67");
    expect(memberInput(sheet, "cleo")).toHaveValue("");
  });

  it("shows 422 messages of the update and keeps the sheet open", async () => {
    mockGroup({ pages: listOf(mine) });
    mockWrites([], 422);
    renderRoute("/shared/10");

    const sheet = await openEdit("Pizza");
    await save(sheet);

    expect(await within(sheet).findByText("Betrag zu hoch.")).toBeVisible();
    expect(screen.getByRole("dialog")).toBeVisible();
  });
});

describe("delete a shared expense", () => {
  beforeEach(() => {
    mockSession();
    prepareSheet();
  });

  it("asks before it deletes", async () => {
    mockGroup({ pages: listOf(mine) });
    const requests: Recorded[] = [];
    mockWrites(requests);
    renderRoute("/shared/10");

    const sheet = await openEdit("Pizza");
    await userEvent.click(deleteButton(sheet));

    expect(
      within(sheet).getByText(/„Pizza“ wird für alle Mitglieder entfernt/u),
    ).toBeVisible();
    expect(requests).toHaveLength(0);
  });

  it("deletes after the confirmation and refreshes the list", async () => {
    mockGroup({ pages: listOf(mine) });
    let loads = 0;
    server.use(
      http.get("/api/v1/shared-accounts/10/transactions", () => {
        loads += 1;

        return HttpResponse.json(listOf(mine)[1]);
      }),
    );
    const requests: Recorded[] = [];
    mockWrites(requests);
    renderRoute("/shared/10");

    const sheet = await openEdit("Pizza");
    await userEvent.click(deleteButton(sheet));
    const before = loads;
    await userEvent.click(deleteButton(sheet));

    expect(await screen.findByText("Buchung gelöscht.")).toBeVisible();
    expect(requests[0]).toMatchObject({
      method: "DELETE",
      url: `/api/v1/shared-accounts/10/transactions/${String(mine.id)}`,
    });

    await waitFor(() => {
      expect(loads).toBeGreaterThan(before);
    });
    await waitFor(() => {
      expect(screen.queryByRole("dialog")).toBeNull();
    });
  });

  it("goes back to the form on cancel and keeps what was typed", async () => {
    mockGroup({ pages: listOf(mine) });
    const requests: Recorded[] = [];
    mockWrites(requests);
    renderRoute("/shared/10");

    const sheet = await openEdit("Pizza");
    await typeAmount(sheet, "31");
    await userEvent.click(deleteButton(sheet));
    await userEvent.click(
      within(sheet).getByRole("button", { name: "Abbrechen" }),
    );

    expect(within(sheet).getByLabelText("Betrag")).toHaveValue("31");
    expect(requests).toHaveLength(0);
  });

  it("toasts a failed delete and keeps the entry", async () => {
    mockGroup({ pages: listOf(mine) });
    mockWrites([], 500);
    renderRoute("/shared/10");

    const sheet = await openEdit("Pizza");
    await userEvent.click(deleteButton(sheet));
    await userEvent.click(deleteButton(sheet));

    expect(
      await screen.findByText(
        "Etwas ist schiefgelaufen. Bitte später erneut versuchen.",
      ),
    ).toBeVisible();
    expect(screen.getByRole("dialog")).toBeVisible();
  });
});
