import { screen, waitFor, within } from "@testing-library/react";
import userEvent from "@testing-library/user-event";
import { http, HttpResponse } from "msw";

import { mockGroup as mockGroupScreen } from "@/features/shared-accounts/groupFixtures";
import {
  anna,
  ben,
  cleo,
  group,
} from "@/features/shared-accounts/settingsFixtures";
import { cash, main, mockList as mockAccounts } from "@/test/accounts";
import { server } from "@/test/msw-server";
import { renderRoute } from "@/test/render";
import { mockSession } from "@/test/session";

const bankGroup = (cards: readonly unknown[] = [], bank = true): unknown =>
  group({
    has_bank_account: bank,
    bank_balance_cents: 0,
    members: [anna, ben, cleo],
    cards: bank ? cards : [],
  });

const card = (id: number, digits: string, holder: typeof ben): unknown => ({
  id,
  digits,
  holder: { id: holder.id, name: holder.username },
});

function mockData(data: unknown): void {
  mockGroupScreen();
  server.use(
    http.get("/api/v1/savings-goals", () => HttpResponse.json({ data: [] })),
    http.get("/api/v1/shared-accounts", () =>
      HttpResponse.json({ data: [data] }),
    ),
    http.get("/api/v1/shared-accounts/10", () => HttpResponse.json({ data })),
    http.get("/api/v1/friends", () => HttpResponse.json({ data: [] })),
  );
  mockAccounts([main, cash]);
}

async function openSettings(): Promise<HTMLElement> {
  renderRoute("/shared/10");
  await userEvent.click(
    await screen.findByRole("button", { name: "Gruppeneinstellungen" }),
  );

  return screen.findByRole("dialog", { name: "Gruppeneinstellungen" });
}

function cardRows(sheet: HTMLElement): HTMLElement[] {
  return within(
    within(sheet).getByRole("list", { name: "Gruppenkarten" }),
  ).getAllByRole("listitem");
}

describe("group cards in group settings (GEM-24)", () => {
  beforeEach(() => {
    mockSession();
  });

  it("is hidden when the group has no bank account", async () => {
    mockData(bankGroup([], false));
    const sheet = await openSettings();
    await within(sheet).findByLabelText("Name");

    expect(
      within(sheet).queryByRole("heading", { name: "Karten" }),
    ).not.toBeInTheDocument();
  });

  it("lists cards as masked digits with the holder", async () => {
    mockData(bankGroup([card(1, "1234", ben), card(2, "9876", cleo)]));
    const sheet = await openSettings();

    const list = await within(sheet).findByRole("list", {
      name: "Gruppenkarten",
    });
    const items = within(list).getAllByRole("listitem");

    expect(items[0]).toHaveTextContent("••••1234");
    expect(items[0]).toHaveTextContent("ben");
    expect(items[1]).toHaveTextContent("••••9876");
    expect(items[1]).toHaveTextContent("cleo");
  });

  it("shows an empty hint without cards", async () => {
    mockData(bankGroup());
    const sheet = await openSettings();

    expect(
      await within(sheet).findByText("Noch keine Gruppenkarten."),
    ).toBeVisible();
  });

  it("lists the members as holder options", async () => {
    mockData(bankGroup());
    const sheet = await openSettings();
    const holder = await within(sheet).findByLabelText("Karteninhaber");

    expect(
      within(holder)
        .getAllByRole("option")
        .map((option) => option.textContent),
    ).toStrictEqual(["anna", "ben", "cleo"]);
  });

  it("adds a card and saves the full set", async () => {
    let body: unknown = null;
    mockData(bankGroup([card(1, "9876", cleo)]));
    server.use(
      http.put("/api/v1/shared-accounts/10/cards", async ({ request }) => {
        body = await request.json();

        return HttpResponse.json({
          data: bankGroup([card(1, "4711", ben), card(2, "9876", cleo)]),
        });
      }),
    );
    const sheet = await openSettings();

    await userEvent.type(
      await within(sheet).findByLabelText("Letzte 4 Ziffern"),
      "4711",
    );
    await userEvent.selectOptions(
      within(sheet).getByLabelText("Karteninhaber"),
      "ben",
    );
    await userEvent.click(
      within(sheet).getByRole("button", { name: "Karte hinzufügen" }),
    );
    await userEvent.click(
      within(sheet).getByRole("button", { name: "Karten speichern" }),
    );

    await waitFor(() => {
      expect(body).toStrictEqual({
        cards: [
          { digits: "4711", holder_id: 2 },
          { digits: "9876", holder_id: 3 },
        ],
      });
    });

    expect(await screen.findByText("Karten gespeichert.")).toBeVisible();
  });

  it("changes the holder of a card", async () => {
    let body: unknown = null;
    mockData(bankGroup([card(1, "9876", cleo)]));
    server.use(
      http.put("/api/v1/shared-accounts/10/cards", async ({ request }) => {
        body = await request.json();

        return HttpResponse.json({ data: bankGroup() });
      }),
    );
    const sheet = await openSettings();

    await userEvent.selectOptions(
      await within(sheet).findByLabelText("Karteninhaber von ••••9876"),
      "anna",
    );
    await userEvent.click(
      within(sheet).getByRole("button", { name: "Karten speichern" }),
    );

    await waitFor(() => {
      expect(body).toStrictEqual({ cards: [{ digits: "9876", holder_id: 1 }] });
    });
  });

  it("removes a card and sends an empty set", async () => {
    let body: unknown = null;
    mockData(bankGroup([card(1, "9876", cleo)]));
    server.use(
      http.put("/api/v1/shared-accounts/10/cards", async ({ request }) => {
        body = await request.json();

        return HttpResponse.json({ data: bankGroup() });
      }),
    );
    const sheet = await openSettings();

    await userEvent.click(
      await within(sheet).findByRole("button", { name: "••••9876 entfernen" }),
    );

    expect(within(sheet).getByText("Noch keine Gruppenkarten.")).toBeVisible();

    await userEvent.click(
      within(sheet).getByRole("button", { name: "Karten speichern" }),
    );

    await waitFor(() => {
      expect(body).toStrictEqual({ cards: [] });
    });
  });

  it("rejects duplicate digits and invalid input before sending", async () => {
    mockData(bankGroup([card(1, "9876", cleo)]));
    const sheet = await openSettings();
    const input = await within(sheet).findByLabelText("Letzte 4 Ziffern");
    const add = within(sheet).getByRole("button", { name: "Karte hinzufügen" });

    await userEvent.type(input, "98");
    await userEvent.click(add);

    expect(await within(sheet).findByRole("alert")).toHaveTextContent(
      "Genau 4 Ziffern eingeben.",
    );

    await userEvent.clear(input);
    await userEvent.type(input, "9876");
    await userEvent.click(add);

    expect(await within(sheet).findByRole("alert")).toHaveTextContent(
      "Diese Ziffern gibt es schon.",
    );
    expect(cardRows(sheet)).toHaveLength(1);
  });

  it("stops adding at 10 cards", async () => {
    mockData(
      bankGroup(
        Array.from({ length: 10 }, (_, i) =>
          card(i + 1, String(1000 + i), ben),
        ),
      ),
    );
    const sheet = await openSettings();

    expect(
      await within(sheet).findByRole("button", { name: "Karte hinzufügen" }),
    ).toBeDisabled();
    expect(within(sheet).getByText("Höchstens 10 Karten.")).toBeVisible();
  });

  it("shows 422 messages on the card fields and keeps the input", async () => {
    mockData(bankGroup([card(1, "9876", cleo)]));
    server.use(
      http.put("/api/v1/shared-accounts/10/cards", () =>
        HttpResponse.json(
          {
            message: "x",
            errors: {
              "cards.0.digits": ["Ziffern ungültig vom Server."],
              "cards.0.holder_id": ["Inhaber ungültig vom Server."],
              cards: ["Karten ungültig vom Server."],
            },
          },
          { status: 422 },
        ),
      ),
    );
    const sheet = await openSettings();

    await userEvent.click(
      await within(sheet).findByRole("button", { name: "Karten speichern" }),
    );

    expect(
      await within(sheet).findByText("Ziffern ungültig vom Server."),
    ).toBeVisible();
    expect(
      within(sheet).getByText("Inhaber ungültig vom Server."),
    ).toBeVisible();
    expect(
      within(sheet).getByText("Karten ungültig vom Server."),
    ).toBeVisible();
    expect(cardRows(sheet)).toHaveLength(1);
  });

  it("toasts a failure that is not a validation error", async () => {
    mockData(bankGroup([card(1, "9876", cleo)]));
    server.use(
      http.put("/api/v1/shared-accounts/10/cards", () =>
        HttpResponse.json({ message: "boom" }, { status: 500 }),
      ),
    );
    const sheet = await openSettings();

    await userEvent.click(
      await within(sheet).findByRole("button", { name: "Karten speichern" }),
    );

    expect(await screen.findByText(/Etwas ist schiefgelaufen/u)).toBeVisible();
    expect(cardRows(sheet)).toHaveLength(1);
  });
});
