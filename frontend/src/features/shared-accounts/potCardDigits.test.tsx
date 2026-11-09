import { screen, waitFor, within } from "@testing-library/react";
import userEvent from "@testing-library/user-event";
import { http, HttpResponse } from "msw";

import { prepareSheet } from "@/features/shared-accounts/expenseFixtures";
import { mockGroup } from "@/features/shared-accounts/groupFixtures";
import { server } from "@/test/msw-server";
import { renderRoute } from "@/test/render";
import { mockSession } from "@/test/session";

const url = "/api/v1/shared-accounts/10/pot/card-digits";

async function openDialog(): Promise<HTMLElement> {
  await userEvent.click(
    await screen.findByRole("button", { name: "Kartenendziffern der Kasse" }),
  );

  return screen.findByRole("dialog", { name: "Kartenendziffern der Kasse" });
}

describe("card digits on the pot (GEM-22)", () => {
  beforeEach(() => {
    mockSession();
    prepareSheet();
    mockGroup({
      pot: { active: true, balance_cents: 0, card_digits: ["1234"] },
    });
  });

  it("adds a digit and sends the whole list", async () => {
    let body: unknown = null;
    server.use(
      http.put(url, async ({ request }) => {
        body = await request.json();

        return HttpResponse.json({
          data: {
            active: true,
            balance_cents: 0,
            card_digits: ["0042", "1234"],
          },
        });
      }),
    );
    renderRoute("/shared/10");

    const dialog = await openDialog();
    await userEvent.type(
      within(dialog).getByLabelText("Letzte 4 Ziffern der Karte"),
      "0042",
    );
    await userEvent.click(
      within(dialog).getByRole("button", { name: "Hinzufügen" }),
    );
    await userEvent.click(
      within(dialog).getByRole("button", { name: "Speichern" }),
    );

    await screen.findByText("Kartenendziffern gespeichert.");

    expect(body).toStrictEqual({ card_digits: ["0042", "1234"] });
  });

  it("removes a digit", async () => {
    let body: unknown = null;
    server.use(
      http.put(url, async ({ request }) => {
        body = await request.json();

        return HttpResponse.json({
          data: { active: true, balance_cents: 0, card_digits: [] },
        });
      }),
    );
    renderRoute("/shared/10");

    const dialog = await openDialog();
    await userEvent.click(
      within(dialog).getByRole("button", { name: "1234 entfernen" }),
    );
    await userEvent.click(
      within(dialog).getByRole("button", { name: "Speichern" }),
    );

    await waitFor(() => {
      expect(body).toStrictEqual({ card_digits: [] });
    });
  });

  it("shows a 422 at the field", async () => {
    server.use(
      http.put(url, () =>
        HttpResponse.json(
          { message: "x", errors: { "card_digits.0": ["Ungültig."] } },
          { status: 422 },
        ),
      ),
    );
    renderRoute("/shared/10");

    const dialog = await openDialog();
    await userEvent.click(
      within(dialog).getByRole("button", { name: "Speichern" }),
    );

    expect(await within(dialog).findByText("Ungültig.")).toBeVisible();
  });

  it("offers no digits on an inactive pot", async () => {
    mockGroup({ pot: { active: false, balance_cents: 0 } });
    renderRoute("/shared/10");

    await screen.findByRole("button", { name: "Kasse aktivieren" });

    expect(
      screen.queryByRole("button", { name: "Kartenendziffern der Kasse" }),
    ).not.toBeInTheDocument();
  });
});
