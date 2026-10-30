import { screen, waitFor, within } from "@testing-library/react";
import userEvent from "@testing-library/user-event";
import { http, HttpResponse } from "msw";

import { main, mockList } from "@/test/accounts";
import { server } from "@/test/msw-server";
import { mockRules, openEditSheet, rent } from "@/test/recurring";
import { renderRoute } from "@/test/render";
import { csrfOk } from "@/test/session";

const confirmTitle = "Wiederkehrende Buchung beenden?";

/** Serves DELETE for rule 5 with `status` and reports whether it was called. */
function mockDelete(status: number): { called: () => boolean } {
  let called = false;
  server.use(
    http.delete("/api/v1/recurring-transactions/5", () => {
      called = true;

      return status === 204
        ? new HttpResponse(null, { status })
        : HttpResponse.json({}, { status });
    }),
  );

  return { called: () => called };
}

async function openConfirm(): Promise<HTMLElement> {
  const dialog = await openEditSheet();
  await userEvent.click(
    within(dialog).getByRole("button", { name: "Beenden" }),
  );

  return screen.findByRole("dialog", { name: confirmTitle });
}

describe("ending a rule", () => {
  it("asks first, then deletes and refetches the list", async () => {
    csrfOk();
    mockList([main]);
    const rules = mockRules([rent]);
    const request = mockDelete(204);
    renderRoute("/accounts");

    const confirm = await openConfirm();

    expect(request.called()).toBe(false);
    expect(
      within(confirm).getByText(/Bisherige Buchungen bleiben/u),
    ).toBeVisible();

    await userEvent.click(
      within(confirm).getByRole("button", { name: "Beenden" }),
    );

    expect(
      await screen.findByText("Wiederkehrende Buchung beendet."),
    ).toBeVisible();
    expect(request.called()).toBe(true);

    await waitFor(() => {
      expect(rules.fetches()).toBe(2);
    });
  });

  it("goes back to the form on cancel without deleting", async () => {
    mockList([main]);
    mockRules([rent]);
    const request = mockDelete(204);
    renderRoute("/accounts");

    await openConfirm();
    await userEvent.click(
      await screen.findByRole("button", { name: "Abbrechen" }),
    );

    expect(
      await screen.findByRole("dialog", { name: "Wiederkehrend bearbeiten" }),
    ).toBeVisible();
    expect(request.called()).toBe(false);
  });

  it("keeps the confirm open and toasts when ending fails", async () => {
    csrfOk();
    mockList([main]);
    mockRules([rent]);
    mockDelete(500);
    renderRoute("/accounts");

    const confirm = await openConfirm();
    await userEvent.click(
      within(confirm).getByRole("button", { name: "Beenden" }),
    );

    expect(await screen.findByText(/Etwas ist schiefgelaufen/u)).toBeVisible();
    expect(screen.getByRole("dialog", { name: confirmTitle })).toBeVisible();
  });
});
