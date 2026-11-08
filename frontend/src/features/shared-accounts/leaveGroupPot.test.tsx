import { screen, within } from "@testing-library/react";
import userEvent from "@testing-library/user-event";
import { http, HttpResponse, type JsonBodyType } from "msw";

import { prepareSheet } from "@/features/shared-accounts/expenseFixtures";
import { mockGroup } from "@/features/shared-accounts/groupFixtures";
import { cash, main, mockList } from "@/test/accounts";
import { server } from "@/test/msw-server";
import { renderRoute } from "@/test/render";
import { mockSession } from "@/test/session";

const settled: JsonBodyType = {
  members: [
    { user_id: 1, net_cents: 0 },
    { user_id: 2, net_cents: 0 },
    { user_id: 3, net_cents: 0 },
  ],
  debts: [],
  open_entry_count: 0,
};

async function openConfirm(): Promise<HTMLElement> {
  await userEvent.click(
    await screen.findByRole("button", { name: "Gruppeneinstellungen" }),
  );
  const sheet = await screen.findByRole("dialog", {
    name: "Gruppeneinstellungen",
  });
  await userEvent.click(
    await within(sheet).findByRole("button", { name: "Gruppe verlassen" }),
  );

  return screen.findByRole("dialog", { name: "Gruppe verlassen?" });
}

function prepare(pot: { active: boolean; balance_cents: number }): void {
  mockSession();
  prepareSheet();
  mockGroup({ balances: settled, pot });
  mockList([main, cash]);
  server.use(
    http.get("/api/v1/savings-goals", () => HttpResponse.json({ data: [] })),
    http.get("/api/v1/friends", () => HttpResponse.json({ data: [] })),
  );
}

describe("leaving with money in the pot (GEM-21)", () => {
  it("shows the balance and offers a payout first", async () => {
    prepare({ active: true, balance_cents: 150000 });
    renderRoute("/shared/10");

    const confirm = await openConfirm();

    expect(await within(confirm).findByText(/1\.500,00/u)).toBeVisible();

    await userEvent.click(
      within(confirm).getByRole("button", { name: "Erst auszahlen" }),
    );

    expect(
      await screen.findByRole("dialog", { name: "Aus der Kasse auszahlen" }),
    ).toBeVisible();
  });

  it("shows a negative balance without offering a payout", async () => {
    prepare({ active: true, balance_cents: -500 });
    renderRoute("/shared/10");

    const confirm = await openConfirm();

    expect(await within(confirm).findByText(/-5,00/u)).toBeVisible();
    expect(
      within(confirm).queryByRole("button", { name: "Erst auszahlen" }),
    ).not.toBeInTheDocument();
  });

  it.each([
    ["an empty pot", { active: true, balance_cents: 0 }],
    ["no active pot", { active: false, balance_cents: 0 }],
  ])("says nothing about the pot with %s", async (_name, pot) => {
    prepare(pot);
    renderRoute("/shared/10");

    const confirm = await openConfirm();

    expect(within(confirm).queryByText(/Kasse/u)).not.toBeInTheDocument();
  });

  it("keeps the last member's 422 visible in the dialog", async () => {
    prepare({ active: true, balance_cents: 500 });
    server.use(
      http.delete("/api/v1/shared-accounts/10/membership", () =>
        HttpResponse.json(
          { message: "x", errors: { membership: ["Erst die Kasse leeren."] } },
          { status: 422 },
        ),
      ),
    );
    renderRoute("/shared/10");

    const confirm = await openConfirm();
    await userEvent.click(
      within(confirm).getByRole("button", { name: "Verlassen" }),
    );

    expect(await within(confirm).findByRole("alert")).toHaveTextContent(
      "Erst die Kasse leeren.",
    );
  });
});
