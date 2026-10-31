import type { QueryClient } from "@tanstack/react-query";
import { screen, waitFor, within } from "@testing-library/react";
import userEvent from "@testing-library/user-event";
import { http, HttpResponse } from "msw";

import type { SavingsGoal } from "@/features/savings/api";
import { savingsGoalsKey } from "@/features/savings/queries";
import { cash, main, mockList, old } from "@/test/accounts";
import { server } from "@/test/msw-server";
import { stubBrowser } from "@/test/quickAddRepeat";
import { renderRoute } from "@/test/render";
import { csrfOk } from "@/test/session";

function goalOn(accountId: number): SavingsGoal {
  return {
    id: 7,
    account_id: accountId,
    name: "Urlaub",
    target_cents: 500000,
    monthly_rate_cents: 20000,
    ends_on: "2099-06-30",
    current_cents: 0,
    progress_bp: 0,
  };
}

/** Serves what the account detail page and the sheet load. */
function mockBackend(goals: SavingsGoal[] = []): void {
  server.use(
    http.get("/api/v1/savings-goals", () => HttpResponse.json({ data: goals })),
    http.get("/api/v1/accounts/:id/transactions", () =>
      HttpResponse.json({ data: [], meta: { next_cursor: null } }),
    ),
    http.get("/api/v1/categories", () => HttpResponse.json({ data: [] })),
  );
}

/** The FAB reads the goals when it opens the sheet: let the page load them first. */
async function goalsLoaded(queryClient: QueryClient): Promise<void> {
  await waitFor(() => {
    expect(queryClient.getQueryData(savingsGoalsKey)).toBeDefined();
  });
}

async function pressFab(): Promise<HTMLElement> {
  // The shell renders the mobile `+` and the desktop button; CSS hides one of them.
  const [add] = await screen.findAllByRole("button", {
    name: "Buchung erfassen",
  });
  if (add === undefined) {
    throw new Error("No add button");
  }
  await userEvent.click(add);

  return screen.findByRole("dialog", { name: "Neue Transaktion" });
}

function checked(sheet: HTMLElement, group: string): HTMLElement[] {
  return within(within(sheet).getByRole("radiogroup", { name: group }))
    .getAllByRole("radio")
    .filter((radio) => radio.getAttribute("aria-checked") === "true");
}

describe("quick-add context of the FAB", () => {
  beforeEach(() => {
    stubBrowser();
    csrfOk();
  });

  it("preselects the account whose page is open", async () => {
    mockList([main, cash]);
    mockBackend();
    renderRoute("/accounts/2");

    const sheet = await pressFab();

    await waitFor(() => {
      expect(
        checked(sheet, "Konto").map((radio) => radio.textContent),
      ).toStrictEqual(["Bargeld"]);
    });

    expect(within(sheet).getByRole("radio", { name: "Ausgabe" })).toBeChecked();
  });

  it("opens Umbuchung with Nach set to a savings-goal account", async () => {
    mockList([main, cash]);
    mockBackend([goalOn(2)]);
    const { queryClient } = renderRoute("/accounts/2");

    await goalsLoaded(queryClient);
    const sheet = await pressFab();

    expect(
      within(sheet).getByRole("radio", { name: "Umbuchung" }),
    ).toBeChecked();

    await waitFor(() => {
      expect(
        checked(sheet, "Von").map((radio) => radio.textContent),
      ).toStrictEqual(["Girokonto"]);
    });

    expect(
      checked(sheet, "Nach").map((radio) => radio.textContent),
    ).toStrictEqual(["Bargeld"]);
  });

  it("takes another account as source when the savings-goal account is the main account", async () => {
    mockList([main, cash]);
    mockBackend([goalOn(1)]);
    const { queryClient } = renderRoute("/accounts/1");

    await goalsLoaded(queryClient);
    const sheet = await pressFab();

    await waitFor(() => {
      expect(
        checked(sheet, "Von").map((radio) => radio.textContent),
      ).toStrictEqual(["Bargeld"]);
    });

    expect(
      checked(sheet, "Nach").map((radio) => radio.textContent),
    ).toStrictEqual(["Girokonto"]);
  });

  it("keeps the default for an account that is not active", async () => {
    mockList([main, cash], [old]);
    mockBackend();
    renderRoute("/accounts/3");

    const sheet = await pressFab();

    await waitFor(() => {
      expect(
        checked(sheet, "Konto").map((radio) => radio.textContent),
      ).toStrictEqual(["Girokonto"]);
    });
  });

  it("keeps the default on pages that are not an account", async () => {
    mockList([main, cash]);
    mockBackend();
    renderRoute("/accounts");

    const sheet = await pressFab();

    await waitFor(() => {
      expect(
        checked(sheet, "Konto").map((radio) => radio.textContent),
      ).toStrictEqual(["Girokonto"]);
    });

    expect(within(sheet).getByRole("radio", { name: "Ausgabe" })).toBeChecked();
  });
});
