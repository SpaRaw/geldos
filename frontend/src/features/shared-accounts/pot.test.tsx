import { screen, within } from "@testing-library/react";
import userEvent from "@testing-library/user-event";
import { http, HttpResponse } from "msw";

import { mockGroup } from "@/features/shared-accounts/groupFixtures";
import { server } from "@/test/msw-server";
import { renderRoute } from "@/test/render";
import { csrfOk, mockSession } from "@/test/session";

const potUrl = "/api/v1/shared-accounts/10/pot";

function mockPot(active: boolean, balanceCents: number): void {
  server.use(
    http.get(potUrl, () =>
      HttpResponse.json({
        data: { active, balance_cents: balanceCents, card_digits: [] },
      }),
    ),
  );
}

describe("shared pot card (GEM-16, GEM-20)", () => {
  beforeEach(() => {
    mockSession();
    mockGroup();
    csrfOk();
  });

  it("offers to activate an inactive pot", async () => {
    mockPot(false, 0);
    renderRoute("/shared/10");

    expect(
      await screen.findByRole("button", { name: "Kasse aktivieren" }),
    ).toBeVisible();
  });

  it("activates with a start balance and shows the card without a reload", async () => {
    mockPot(false, 0);
    let body: unknown = null;
    server.use(
      http.post(potUrl, async ({ request }) => {
        body = await request.json();

        return HttpResponse.json(
          { data: { active: true, balance_cents: 20000, card_digits: [] } },
          { status: 201 },
        );
      }),
    );
    const user = userEvent.setup();
    renderRoute("/shared/10");

    await user.click(
      await screen.findByRole("button", { name: "Kasse aktivieren" }),
    );
    const dialog = await screen.findByRole("dialog");
    await user.type(within(dialog).getByLabelText("Startsaldo"), "200");
    await user.click(
      within(dialog).getByRole("button", { name: "Aktivieren" }),
    );

    expect(await screen.findByText(/200,00/u)).toBeVisible();
    expect(body).toStrictEqual({
      opening_balance_cents: 20000,
    });
    expect(
      screen.queryByRole("button", { name: "Kasse aktivieren" }),
    ).not.toBeInTheDocument();
  });

  it("activates with no start balance", async () => {
    mockPot(false, 0);
    let body: unknown = null;
    server.use(
      http.post(potUrl, async ({ request }) => {
        body = await request.json();

        return HttpResponse.json(
          { data: { active: true, balance_cents: 0, card_digits: [] } },
          { status: 201 },
        );
      }),
    );
    const user = userEvent.setup();
    renderRoute("/shared/10");

    await user.click(
      await screen.findByRole("button", { name: "Kasse aktivieren" }),
    );
    const dialog = await screen.findByRole("dialog");
    await user.click(
      within(dialog).getByRole("button", { name: "Aktivieren" }),
    );

    expect(
      await screen.findByRole("button", { name: "Kasse ausschalten" }),
    ).toBeVisible();
    expect(body).toStrictEqual({});
  });

  it("shows the server's error at the start balance field", async () => {
    mockPot(false, 0);
    server.use(
      http.post(potUrl, () =>
        HttpResponse.json(
          {
            message: "invalid",
            errors: { opening_balance_cents: ["Zu groß."] },
          },
          { status: 422 },
        ),
      ),
    );
    const user = userEvent.setup();
    renderRoute("/shared/10");

    await user.click(
      await screen.findByRole("button", { name: "Kasse aktivieren" }),
    );
    const dialog = await screen.findByRole("dialog");
    await user.type(within(dialog).getByLabelText("Startsaldo"), "200");
    await user.click(
      within(dialog).getByRole("button", { name: "Aktivieren" }),
    );

    expect(await within(dialog).findByText("Zu groß.")).toBeVisible();
  });

  it("shows the balance of an active pot", async () => {
    mockPot(true, 80000);
    renderRoute("/shared/10");

    expect(await screen.findByText(/800,00/u)).toBeVisible();
    expect(screen.queryByText(/im Minus/u)).not.toBeInTheDocument();
  });

  it("warns on a negative balance and blocks nothing", async () => {
    mockPot(true, -500);
    renderRoute("/shared/10");

    expect(await screen.findByText(/im Minus/u)).toBeVisible();
    expect(
      screen.getByRole("button", { name: "Kasse ausschalten" }),
    ).toBeEnabled();
  });

  it("deactivates after a confirmation", async () => {
    let active = true;
    server.use(
      http.get(potUrl, () =>
        HttpResponse.json({
          data: { active, balance_cents: 0, card_digits: [] },
        }),
      ),
      http.delete(potUrl, () => {
        active = false;

        return new HttpResponse(null, { status: 204 });
      }),
    );
    const user = userEvent.setup();
    renderRoute("/shared/10");

    await user.click(
      await screen.findByRole("button", { name: "Kasse ausschalten" }),
    );
    const dialog = await screen.findByRole("dialog");
    await user.click(
      within(dialog).getByRole("button", { name: "Ausschalten" }),
    );

    expect(
      await screen.findByRole("button", { name: "Kasse aktivieren" }),
    ).toBeVisible();
    expect(screen.queryByRole("dialog")).not.toBeInTheDocument();
  });

  it("keeps a rejected deactivation visible in the dialog", async () => {
    mockPot(true, 500);
    server.use(
      http.delete(potUrl, () =>
        HttpResponse.json(
          { message: "x", errors: { pot: ["Nur bei 0 €."] } },
          { status: 422 },
        ),
      ),
    );
    const user = userEvent.setup();
    renderRoute("/shared/10");

    await user.click(
      await screen.findByRole("button", { name: "Kasse ausschalten" }),
    );
    const dialog = await screen.findByRole("dialog");
    await user.click(
      within(dialog).getByRole("button", { name: "Ausschalten" }),
    );

    expect(await within(dialog).findByRole("alert")).toHaveTextContent(
      "Nur bei 0 €.",
    );
  });

  it("offers a retry when the pot fails to load", async () => {
    let fail = true;
    server.use(
      http.get(potUrl, () =>
        fail
          ? HttpResponse.json({}, { status: 500 })
          : HttpResponse.json({
              data: { active: true, balance_cents: 1000, card_digits: [] },
            }),
      ),
    );
    const user = userEvent.setup();
    renderRoute("/shared/10");

    expect(
      await screen.findByText("Die Kasse konnte nicht geladen werden."),
    ).toBeVisible();

    fail = false;
    await user.click(screen.getByRole("button", { name: "Erneut versuchen" }));

    expect(await screen.findByText(/10,00/u)).toBeVisible();
  });
});
