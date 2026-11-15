import { screen, waitFor, within } from "@testing-library/react";
import userEvent from "@testing-library/user-event";
import { delay, http, HttpResponse } from "msw";

import { server } from "@/test/msw-server";
import { renderRoute } from "@/test/render";
import { mockSession } from "@/test/session";

const ben = { id: 2, username: "ben" };
const cleo = { id: 3, username: "cleo" };
const anna = { id: 1, username: "anna" };

const trip = {
  id: 10,
  name: "Urlaub",
  settlement_mode: "manual",
  has_bank_account: false,
  bank_balance_cents: 0,
  members: [anna, ben],
};

function mockFriends(): void {
  server.use(
    http.get("/api/v1/friends", () => HttpResponse.json({ data: [ben, cleo] })),
  );
}

function mockList(rows: readonly unknown[]): void {
  server.use(
    http.get("/api/v1/shared-accounts", () =>
      HttpResponse.json({ data: rows }),
    ),
  );
}

async function openDialog(): Promise<void> {
  await userEvent.click(
    await screen.findByRole("button", { name: "Gemeinschaftskonto erstellen" }),
  );
}

describe("create shared account", () => {
  beforeEach(() => {
    vi.stubGlobal(
      "ResizeObserver",
      class {
        observe = vi.fn();
        unobserve = vi.fn();
        disconnect = vi.fn();
      },
    );
    mockSession();
    mockFriends();
  });

  it("creates with name and selected friends, then shows it in the list", async () => {
    let body: unknown = null;
    const rows: unknown[] = [];
    server.use(
      http.get("/api/v1/shared-accounts", () =>
        HttpResponse.json({ data: rows }),
      ),
      http.post("/api/v1/shared-accounts", async ({ request }) => {
        body = await request.json();
        rows.push(trip);

        return HttpResponse.json({ data: trip }, { status: 201 });
      }),
    );
    renderRoute("/shared");

    await openDialog();
    const dialog = await screen.findByRole("dialog");
    await userEvent.type(within(dialog).getByLabelText("Name"), "Urlaub");
    await userEvent.click(await within(dialog).findByLabelText("ben"));
    await userEvent.click(within(dialog).getByRole("radio", { name: /^Nein/ }));
    await userEvent.click(
      within(dialog).getByRole("button", { name: "Erstellen" }),
    );

    expect(await screen.findByRole("link", { name: /Urlaub/ })).toBeVisible();
    expect(body).toStrictEqual({
      name: "Urlaub",
      has_bank_account: false,
      member_ids: [2],
    });
    expect(screen.queryByRole("dialog")).not.toBeInTheDocument();
  });

  it("keeps create disabled until the shared bank account is chosen", async () => {
    mockList([]);
    renderRoute("/shared");

    await openDialog();
    const dialog = await screen.findByRole("dialog");
    const group = within(dialog).getByRole("radiogroup", {
      name: "Gemeinsames Bankkonto",
    });
    const submit = within(dialog).getByRole("button", { name: "Erstellen" });

    expect(within(group).getAllByRole("radio")).toHaveLength(2);
    expect(within(group).queryByRole("radio", { checked: true })).toBeNull();
    expect(submit).toBeDisabled();

    await userEvent.type(within(dialog).getByLabelText("Name"), "Urlaub");
    await userEvent.click(await within(dialog).findByLabelText("ben"));

    expect(submit).toBeDisabled();

    await userEvent.click(within(group).getByRole("radio", { name: /^Ja/ }));

    expect(submit).toBeEnabled();
  });

  it("sends has_bank_account true when Ja is chosen", async () => {
    let body: unknown = null;
    mockList([]);
    server.use(
      http.post("/api/v1/shared-accounts", async ({ request }) => {
        body = await request.json();

        return HttpResponse.json({ data: trip }, { status: 201 });
      }),
    );
    renderRoute("/shared");

    await openDialog();
    const dialog = await screen.findByRole("dialog");
    await userEvent.type(within(dialog).getByLabelText("Name"), "Urlaub");
    await userEvent.click(await within(dialog).findByLabelText("ben"));
    await userEvent.click(within(dialog).getByRole("radio", { name: /^Ja/ }));
    await userEvent.click(
      within(dialog).getByRole("button", { name: "Erstellen" }),
    );

    await waitFor(() => {
      expect(body).toStrictEqual({
        name: "Urlaub",
        has_bank_account: true,
        member_ids: [2],
      });
    });
  });

  it("shows a busy submit button while saving", async () => {
    mockList([]);
    server.use(
      http.post("/api/v1/shared-accounts", async () => {
        await delay("infinite");

        return HttpResponse.json({ data: trip }, { status: 201 });
      }),
    );
    renderRoute("/shared");

    await openDialog();
    const dialog = await screen.findByRole("dialog");
    await userEvent.type(within(dialog).getByLabelText("Name"), "Urlaub");
    await userEvent.click(await within(dialog).findByLabelText("ben"));
    await userEvent.click(within(dialog).getByRole("radio", { name: /^Nein/ }));
    await userEvent.click(
      within(dialog).getByRole("button", { name: "Erstellen" }),
    );

    const submit = await within(dialog).findByRole("button", {
      name: "Erstellen",
    });

    await waitFor(() => {
      expect(submit).toHaveAttribute("aria-busy", "true");
    });

    expect(submit).toBeDisabled();
    expect(within(submit).getByTestId("button-spinner")).toBeInTheDocument();
  });

  it("blocks submit without a friend", async () => {
    mockList([]);
    let posted = false;
    server.use(
      http.post("/api/v1/shared-accounts", () => {
        posted = true;

        return HttpResponse.json({ data: trip }, { status: 201 });
      }),
    );
    renderRoute("/shared");

    await openDialog();
    const dialog = await screen.findByRole("dialog");
    await userEvent.type(within(dialog).getByLabelText("Name"), "Urlaub");
    await userEvent.click(within(dialog).getByRole("radio", { name: /^Nein/ }));
    await userEvent.click(
      within(dialog).getByRole("button", { name: "Erstellen" }),
    );

    expect(
      await within(dialog).findByText("Wähle mindestens einen Freund aus."),
    ).toBeVisible();
    expect(posted).toBe(false);
  });

  it("maps a 422 onto the fields and keeps the input", async () => {
    mockList([]);
    server.use(
      http.post("/api/v1/shared-accounts", () =>
        HttpResponse.json(
          {
            message: "invalid",
            errors: { name: ["Der Name ist zu lang."] },
          },
          { status: 422 },
        ),
      ),
    );
    renderRoute("/shared");

    await openDialog();
    const dialog = await screen.findByRole("dialog");
    await userEvent.type(within(dialog).getByLabelText("Name"), "Urlaub");
    await userEvent.click(await within(dialog).findByLabelText("ben"));
    await userEvent.click(within(dialog).getByRole("radio", { name: /^Nein/ }));
    await userEvent.click(
      within(dialog).getByRole("button", { name: "Erstellen" }),
    );

    expect(
      await within(dialog).findByText("Der Name ist zu lang."),
    ).toBeVisible();
    expect(within(dialog).getByLabelText("Name")).toHaveValue("Urlaub");
    expect(within(dialog).getByLabelText("ben")).toBeChecked();
  });

  it("toasts on a server error and keeps the dialog open", async () => {
    mockList([]);
    server.use(
      http.post(
        "/api/v1/shared-accounts",
        () => new HttpResponse(null, { status: 500 }),
      ),
    );
    renderRoute("/shared");

    await openDialog();
    const dialog = await screen.findByRole("dialog");
    await userEvent.type(within(dialog).getByLabelText("Name"), "Urlaub");
    await userEvent.click(await within(dialog).findByLabelText("ben"));
    await userEvent.click(within(dialog).getByRole("radio", { name: /^Nein/ }));
    await userEvent.click(
      within(dialog).getByRole("button", { name: "Erstellen" }),
    );

    expect(await screen.findByText(/Etwas ist schiefgelaufen/)).toBeVisible();
    expect(screen.getByRole("dialog")).toBeInTheDocument();
  });

  it("tells the user to add friends first when there are none", async () => {
    mockList([]);
    server.use(
      http.get("/api/v1/friends", () => HttpResponse.json({ data: [] })),
    );
    renderRoute("/shared");

    await openDialog();

    expect(
      await screen.findByText(
        "Du hast noch keine Freunde. Füge zuerst Freunde hinzu.",
      ),
    ).toBeVisible();
  });
});
