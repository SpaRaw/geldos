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

const goalAccount = { ...cash, id: 5, name: "Urlaubsziel" };

function mockGroup(
  data: unknown = group(),
  goalAccountIds: readonly number[] = [],
): void {
  mockGroupScreen();
  server.use(
    http.get("/api/v1/savings-goals", () =>
      HttpResponse.json({
        data: goalAccountIds.map((accountId) => ({
          id: accountId,
          account_id: accountId,
          name: "Ziel",
          target_cents: 1000,
          monthly_rate_cents: 100,
          ends_on: "2027-01-01",
          current_cents: 0,
          progress_bp: 0,
        })),
      }),
    ),
  );
  server.use(
    http.get("/api/v1/shared-accounts", () =>
      HttpResponse.json({ data: [data] }),
    ),
    http.get("/api/v1/shared-accounts/10", () => HttpResponse.json({ data })),
    http.get("/api/v1/friends", () => HttpResponse.json({ data: [ben, cleo] })),
  );
  mockAccounts([main, cash, goalAccount]);
}

async function openFromGear(): Promise<HTMLElement> {
  renderRoute("/shared/10");
  await userEvent.click(
    await screen.findByRole("button", { name: "Gruppeneinstellungen" }),
  );

  return screen.findByRole("dialog", { name: "Gruppeneinstellungen" });
}

describe("shared account settings sheet", () => {
  beforeEach(() => {
    mockSession();
    mockGroup();
  });

  it("opens from the header gear with name and mode prefilled", async () => {
    const sheet = await openFromGear();

    expect(await within(sheet).findByLabelText("Name")).toHaveValue("Urlaub");
    expect(within(sheet).getByRole("radio", { name: /Manuell/ })).toBeChecked();
    expect(
      within(sheet).getByRole("radio", { name: /Automatisch/ }),
    ).not.toBeChecked();
    expect(within(sheet).getByRole("radio", { name: /^Nein/ })).toBeChecked();
    expect(within(sheet).getByRole("radio", { name: /^Ja/ })).not.toBeChecked();
  });

  it("opens from the pencil on a group card", async () => {
    renderRoute("/shared");

    await userEvent.click(
      await screen.findByRole("button", {
        name: "Einstellungen von Urlaub",
      }),
    );

    const sheet = await screen.findByRole("dialog", {
      name: "Gruppeneinstellungen",
    });

    expect(await within(sheet).findByLabelText("Name")).toHaveValue("Urlaub");
  });

  it("saves name and mode, toasts and closes the sheet", async () => {
    let body: unknown = null;
    server.use(
      http.patch("/api/v1/shared-accounts/10", async ({ request }) => {
        body = await request.json();

        return HttpResponse.json({
          data: group({ name: "Reise", settlement_mode: "automatic" }),
        });
      }),
    );
    const sheet = await openFromGear();
    const name = await within(sheet).findByLabelText("Name");

    await userEvent.clear(name);
    await userEvent.type(name, "Reise");
    await userEvent.click(
      within(sheet).getByRole("radio", { name: /Automatisch/ }),
    );
    await userEvent.click(within(sheet).getByRole("radio", { name: /^Ja/ }));
    await userEvent.click(
      within(sheet).getByRole("button", { name: "Einstellungen speichern" }),
    );

    await waitFor(() => {
      expect(body).toStrictEqual({
        name: "Reise",
        settlement_mode: "automatic",
        has_bank_account: true,
      });
    });

    expect(await screen.findByText("Einstellungen gespeichert.")).toBeVisible();

    await waitFor(() => {
      expect(
        screen.queryByRole("dialog", { name: "Gruppeneinstellungen" }),
      ).not.toBeInTheDocument();
    });
  });

  it("shows a 422 on the name field and keeps the sheet open", async () => {
    server.use(
      http.patch("/api/v1/shared-accounts/10", () =>
        HttpResponse.json(
          { message: "x", errors: { name: ["Name ist ungültig."] } },
          { status: 422 },
        ),
      ),
    );
    const sheet = await openFromGear();

    await within(sheet).findByLabelText("Name");
    await userEvent.click(
      within(sheet).getByRole("button", { name: "Einstellungen speichern" }),
    );

    expect(await within(sheet).findByText("Name ist ungültig.")).toBeVisible();
    expect(sheet).toBeInTheDocument();
  });

  it("lists members with me locked and offers only friends who are not members", async () => {
    const sheet = await openFromGear();

    const members = await within(sheet).findByRole("list", {
      name: "Mitglieder",
    });

    expect(within(members).getByText("anna")).toBeVisible();
    expect(within(members).getByText("ben")).toBeVisible();
    expect(within(members).getByText("Du")).toBeVisible();
    expect(
      await within(sheet).findByRole("checkbox", { name: "cleo" }),
    ).toBeVisible();
    expect(
      within(sheet).queryByRole("checkbox", { name: "ben" }),
    ).not.toBeInTheDocument();
  });

  it("invites a friend", async () => {
    let body: unknown = null;
    server.use(
      http.post("/api/v1/shared-accounts/10/members", async ({ request }) => {
        body = await request.json();

        return HttpResponse.json(
          { data: group({ members: [anna, ben, cleo] }) },
          { status: 201 },
        );
      }),
    );
    const sheet = await openFromGear();

    await userEvent.click(
      await within(sheet).findByRole("checkbox", { name: "cleo" }),
    );
    await userEvent.click(
      within(sheet).getByRole("button", { name: "Hinzufügen" }),
    );

    await waitFor(() => {
      expect(body).toStrictEqual({ user_id: 3 });
    });

    expect(await screen.findByText("Mitglieder hinzugefügt.")).toBeVisible();

    await waitFor(() => {
      expect(
        screen.queryByRole("dialog", { name: "Gruppeneinstellungen" }),
      ).not.toBeInTheDocument();
    });
  });

  it("selects the main account as the current target by default", async () => {
    const sheet = await openFromGear();

    expect(
      await within(sheet).findByRole("radio", { name: /Girokonto/ }),
    ).toBeChecked();
    expect(
      within(sheet).getByRole("radio", { name: /Bargeld/ }),
    ).not.toBeChecked();
  });

  it("changes the target account", async () => {
    let body: unknown = null;
    server.use(
      http.patch(
        "/api/v1/shared-accounts/10/membership",
        async ({ request }) => {
          body = await request.json();

          return HttpResponse.json({
            data: { ...anna, target_account_id: 2 },
          });
        },
      ),
    );
    const sheet = await openFromGear();

    await userEvent.click(
      await within(sheet).findByRole("radio", { name: /Bargeld/ }),
    );

    await waitFor(() => {
      expect(body).toStrictEqual({ target_account_id: 2 });
    });

    expect(await screen.findByText("Zielkonto gespeichert.")).toBeVisible();
  });

  it.each([
    [
      "saving",
      async (sheet: HTMLElement) => {
        server.use(
          http.patch("/api/v1/shared-accounts/10", () =>
            HttpResponse.json({ data: group() }),
          ),
        );
        await within(sheet).findByLabelText("Name");
        await userEvent.click(
          within(sheet).getByRole("button", {
            name: "Einstellungen speichern",
          }),
        );
      },
    ],
    [
      "inviting",
      async (sheet: HTMLElement) => {
        server.use(
          http.post("/api/v1/shared-accounts/10/members", () =>
            HttpResponse.json({ data: group() }, { status: 201 }),
          ),
        );
        await userEvent.click(
          await within(sheet).findByRole("checkbox", { name: "cleo" }),
        );
        await userEvent.click(
          within(sheet).getByRole("button", { name: "Hinzufügen" }),
        );
      },
    ],
    [
      "changing the target",
      async (sheet: HTMLElement) => {
        server.use(
          http.patch("/api/v1/shared-accounts/10/membership", () =>
            HttpResponse.json({ data: { ...anna, target_account_id: 2 } }),
          ),
        );
        await userEvent.click(
          await within(sheet).findByRole("radio", { name: /Bargeld/ }),
        );
      },
    ],
  ])("refetches the group and the list after %s", async (_name, act) => {
    const calls = { group: 0, list: 0 };
    const data = group();
    server.use(
      http.get("/api/v1/shared-accounts", () => {
        calls.list += 1;

        return HttpResponse.json({ data: [data] });
      }),
      http.get("/api/v1/shared-accounts/10", () => {
        calls.group += 1;

        return HttpResponse.json({ data });
      }),
    );
    renderRoute("/shared");
    await userEvent.click(
      await screen.findByRole("button", { name: "Einstellungen von Urlaub" }),
    );
    const sheet = await screen.findByRole("dialog", {
      name: "Gruppeneinstellungen",
    });
    await within(sheet).findByLabelText("Name");
    const before = { ...calls };

    await act(sheet);

    await waitFor(() => {
      expect(calls.list).toBeGreaterThan(before.list);
    });

    expect(calls.group).toBeGreaterThan(before.group);
  });

  it("does not offer savings-goal accounts as target", async () => {
    mockGroup(group(), [5]);
    const sheet = await openFromGear();

    await within(sheet).findByRole("radio", { name: /Bargeld/ });

    expect(
      within(sheet).queryByRole("radio", { name: /Urlaubsziel/ }),
    ).not.toBeInTheDocument();
  });

  it("preselects the stored target account", async () => {
    mockGroup(group({ members: [{ ...anna, target_account_id: 2 }, ben] }));
    const sheet = await openFromGear();

    expect(
      await within(sheet).findByRole("radio", { name: /Bargeld/ }),
    ).toBeChecked();
  });
});
