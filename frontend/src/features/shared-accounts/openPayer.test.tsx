import { screen, waitFor, within } from "@testing-library/react";
import userEvent from "@testing-library/user-event";
import { http, HttpResponse } from "msw";

import {
  mockWrites,
  openNewExpense,
  pickCategory,
  prepareSheet,
  saveAndWait,
  typeAmount,
  type Recorded,
} from "@/features/shared-accounts/expenseFixtures";
import { mockGroup, owing, tx } from "@/features/shared-accounts/groupFixtures";
import { server } from "@/test/msw-server";
import { renderRoute } from "@/test/render";
import { mockSession } from "@/test/session";

/** An expense booked by ben with the payer still open (GEM-10). */
const open = {
  ...tx("Kiosk", 2, [
    [1, 500],
    [2, 500],
  ]),
  paid_by: null,
  can_claim: true,
};
/** An entry I (anna) claimed: I may edit it and give it back (GEM-12, GEM-13). */
const claimedByMe = {
  ...tx("Bäcker", 1, [
    [1, 300],
    [3, 300],
  ]),
  created_by: 2,
  claimed: true,
  can_edit: true,
  can_release: true,
};

function listOf(...rows: readonly object[]): Record<number, object> {
  return { 1: { data: rows, meta: { current_page: 1, last_page: 1 } } };
}

function recordClaims(requests: Recorded[], status = 200): void {
  const answer = (request: Request): Response => {
    requests.push({
      method: request.method,
      url: new URL(request.url).pathname,
      body: null,
    });

    return status === 200
      ? HttpResponse.json({ data: { ...open, paid_by: 1, claimed: true } })
      : HttpResponse.json(
          {
            message: "Dieser Eintrag hat bereits einen Zahler.",
            errors: { claim: ["Dieser Eintrag hat bereits einen Zahler."] },
          },
          { status },
        );
  };
  server.use(
    http.post(
      "/api/v1/shared-accounts/10/transactions/:id/claim",
      ({ request }) => answer(request),
    ),
    http.delete(
      "/api/v1/shared-accounts/10/transactions/:id/claim",
      ({ request }) => answer(request),
    ),
  );
}

// Every keystroke re-renders the sheet; under coverage on a busy machine a typing journey needs more than 5 s.
vi.setConfig({ testTimeout: 15_000 });

describe("shared expense with an open payer", () => {
  beforeEach(() => {
    mockSession();
    prepareSheet();
  });

  describe("booking", () => {
    it("books an expense without a payer", async () => {
      mockGroup();
      const requests: Recorded[] = [];
      mockWrites(requests);
      renderRoute("/shared/10");

      const sheet = await openNewExpense();
      await typeAmount(sheet, "10");
      await pickCategory(sheet);
      await userEvent.click(
        within(sheet).getByRole("radio", { name: "Offen" }),
      );

      expect(
        within(sheet).getByText(
          "Noch kein Zahler. Die Buchung zählt erst, wenn ein Mitglied sie übernimmt.",
        ),
      ).toBeVisible();

      await saveAndWait(sheet);

      expect(requests).toHaveLength(1);
      expect(requests[0]?.body).toMatchObject({ paid_by: null });
    });

    it("offers no open payer for income and falls back to me", async () => {
      mockGroup();
      renderRoute("/shared/10");

      const sheet = await openNewExpense();
      await userEvent.click(
        within(sheet).getByRole("radio", { name: "Offen" }),
      );
      await userEvent.click(
        within(sheet).getByRole("radio", { name: "Einnahme" }),
      );

      expect(within(sheet).queryByRole("radio", { name: "Offen" })).toBeNull();
      expect(within(sheet).getByRole("radio", { name: "Ich" })).toBeChecked();
    });

    it("keeps the claimer as payer when the claimer edits", async () => {
      mockGroup({ pages: listOf(claimedByMe) });
      const requests: Recorded[] = [];
      mockWrites(requests);
      renderRoute("/shared/10");

      await userEvent.click(
        await screen.findByRole("button", {
          name: "Buchung bearbeiten: Bäcker",
        }),
      );
      const sheet = await screen.findByRole("dialog", {
        name: "Buchung bearbeiten",
      });

      expect(
        within(sheet).getByText(
          "Du hast diesen Eintrag übernommen. Gib ihn zurück, um den Zahler zu ändern.",
        ),
      ).toBeVisible();
      expect(within(sheet).queryByRole("radio", { name: "Offen" })).toBeNull();

      await saveAndWait(sheet, "Buchung aktualisiert.");

      expect(requests[0]?.body).toMatchObject({ paid_by: 1 });
    });
  });

  describe("list", () => {
    it("shows an open entry with its recorder and a claim button", async () => {
      mockGroup({ pages: listOf(open) });
      renderRoute("/shared/10");

      const list = await screen.findByRole("list", { name: "Buchungen" });
      const [row] = within(list).getAllByRole("listitem");

      expect(row).toHaveTextContent("Zahler offen");
      expect(row).toHaveTextContent("erfasst von ben");
      expect(
        within(list).getByRole("button", { name: "Ich habe bezahlt: Kiosk" }),
      ).toBeVisible();
    });

    it("claims an open entry", async () => {
      mockGroup({ pages: listOf(open) });
      const requests: Recorded[] = [];
      recordClaims(requests);
      renderRoute("/shared/10");

      await userEvent.click(
        await screen.findByRole("button", { name: "Ich habe bezahlt: Kiosk" }),
      );

      expect(await screen.findByText("Eintrag übernommen.")).toBeVisible();
      expect(requests).toStrictEqual([
        {
          method: "POST",
          url: `/api/v1/shared-accounts/10/transactions/${String(open.id)}/claim`,
          body: null,
        },
      ]);
    });

    it("shows why a claim failed", async () => {
      mockGroup({ pages: listOf(open) });
      recordClaims([], 422);
      renderRoute("/shared/10");

      await userEvent.click(
        await screen.findByRole("button", { name: "Ich habe bezahlt: Kiosk" }),
      );

      expect(
        await screen.findByText("Dieser Eintrag hat bereits einen Zahler."),
      ).toBeVisible();
    });

    it("shows a generic message when a claim fails without a reason", async () => {
      mockGroup({ pages: listOf(open) });
      recordClaims([], 500);
      renderRoute("/shared/10");

      await userEvent.click(
        await screen.findByRole("button", { name: "Ich habe bezahlt: Kiosk" }),
      );

      expect(
        await screen.findByText(
          "Etwas ist schiefgelaufen. Bitte später erneut versuchen.",
        ),
      ).toBeVisible();
    });

    it("gives my claim back", async () => {
      mockGroup({ pages: listOf(claimedByMe) });
      const requests: Recorded[] = [];
      recordClaims(requests);
      renderRoute("/shared/10");

      const list = await screen.findByRole("list", { name: "Buchungen" });

      expect(within(list).getByRole("listitem")).toHaveTextContent(
        "Du hast bezahlt",
      );

      await userEvent.click(
        within(list).getByRole("button", { name: "Zurückgeben: Bäcker" }),
      );

      expect(await screen.findByText("Eintrag zurückgegeben.")).toBeVisible();

      await waitFor(() => {
        expect(requests[0]?.method).toBe("DELETE");
      });
    });
  });

  describe("balance card", () => {
    it("says open entries do not count and block a manual settlement", async () => {
      mockGroup({ balances: { ...owing, open_entry_count: 2 } });
      renderRoute("/shared/10");

      expect(
        await screen.findByText(
          "2 Einträge ohne Zahler zählen noch nicht. Ein Ausgleich ist erst möglich, wenn alle übernommen sind.",
        ),
      ).toBeVisible();
    });

    it("says the automatic settlement leaves open entries out", async () => {
      mockGroup({
        mode: "automatic",
        balances: { ...owing, open_entry_count: 1 },
      });
      renderRoute("/shared/10");

      expect(
        await screen.findByText(
          "1 Eintrag ohne Zahler zählt noch nicht. Der automatische Ausgleich lässt ihn aus.",
        ),
      ).toBeVisible();
    });

    it("says nothing without open entries", async () => {
      mockGroup();
      renderRoute("/shared/10");

      await screen.findByText("Du schuldest ben 15,00 €");

      expect(screen.queryByText(/ohne Zahler/u)).toBeNull();
    });
  });
});
