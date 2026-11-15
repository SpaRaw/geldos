import { screen, within } from "@testing-library/react";
import userEvent from "@testing-library/user-event";
import { http, HttpResponse } from "msw";

import { mockGroup } from "@/features/shared-accounts/groupFixtures";
import { cash, main, mockList } from "@/test/accounts";
import { server } from "@/test/msw-server";
import { renderRoute } from "@/test/render";
import { mockSession } from "@/test/session";

async function openSettings(): Promise<HTMLElement> {
  renderRoute("/shared/10");
  await userEvent.click(
    await screen.findByRole("button", { name: "Gruppeneinstellungen" }),
  );

  return screen.findByRole("dialog", { name: "Gruppeneinstellungen" });
}

describe("bank account in the group settings (GEM-26)", () => {
  beforeEach(() => {
    mockSession();
    mockList([main, cash]);
    server.use(
      http.get("/api/v1/savings-goals", () => HttpResponse.json({ data: [] })),
      http.get("/api/v1/friends", () => HttpResponse.json({ data: [] })),
    );
  });

  it("shows balance, pay-in, pay-out and the movement list when the bank account is on", async () => {
    mockGroup({ bank: { balance_cents: 97500 } });
    const sheet = await openSettings();

    expect(await within(sheet).findByText(/975,00/u)).toBeVisible();
    expect(
      within(sheet).getByRole("button", { name: "Einzahlen" }),
    ).toBeVisible();
    expect(
      within(sheet).getByRole("button", { name: "Auszahlen" }),
    ).toBeVisible();
    expect(
      await within(sheet).findByText("Noch keine Ein- oder Auszahlungen."),
    ).toBeVisible();
  });

  it("hides all of it when the bank account is off", async () => {
    mockGroup();
    const sheet = await openSettings();

    await within(sheet).findByRole("button", {
      name: "Einstellungen speichern",
    });

    expect(
      within(sheet).queryByRole("button", { name: "Einzahlen" }),
    ).not.toBeInTheDocument();
    expect(
      within(sheet).queryByRole("button", { name: "Auszahlen" }),
    ).not.toBeInTheDocument();
  });
});
