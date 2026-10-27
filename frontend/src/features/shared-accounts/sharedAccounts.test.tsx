import { screen, waitFor, within } from "@testing-library/react";
import userEvent from "@testing-library/user-event";
import { delay, http, HttpResponse } from "msw";

import { server } from "@/test/msw-server";
import { renderRoute } from "@/test/render";
import { locationOf, mockSession } from "@/test/session";

const ben = { id: 2, username: "ben" };
const cleo = { id: 3, username: "cleo" };
const anna = { id: 1, username: "anna" };

const trip = {
  id: 10,
  name: "Urlaub",
  settlement_mode: "per_transaction",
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

describe("shared accounts list", () => {
  beforeEach(() => {
    mockSession();
  });

  it("lists shared accounts with a link to the detail page", async () => {
    mockList([trip]);
    renderRoute("/shared");

    const link = await screen.findByRole("link", { name: /Urlaub/ });

    expect(link).toHaveAttribute("href", "/shared/10");
    expect(link).toHaveTextContent("anna, ben");
  });

  it("shows skeleton while loading", async () => {
    server.use(
      http.get("/api/v1/shared-accounts", async () => {
        await delay("infinite");

        return HttpResponse.json({ data: [] });
      }),
    );
    renderRoute("/shared");

    expect(
      await screen.findByTestId("shared-accounts-skeleton"),
    ).toBeInTheDocument();
  });

  it("shows an empty state", async () => {
    mockList([]);
    renderRoute("/shared");

    expect(
      await screen.findByText("Noch keine Gemeinschaftskonten."),
    ).toBeInTheDocument();
  });

  it("shows an error with retry", async () => {
    let calls = 0;
    server.use(
      http.get("/api/v1/shared-accounts", () => {
        calls += 1;

        return calls === 1
          ? new HttpResponse(null, { status: 500 })
          : HttpResponse.json({ data: [trip] });
      }),
    );
    renderRoute("/shared");

    await userEvent.click(
      await screen.findByRole("button", { name: "Erneut versuchen" }),
    );

    expect(await screen.findByRole("link", { name: /Urlaub/ })).toBeVisible();
  });
});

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
    await userEvent.click(
      within(dialog).getByRole("button", { name: "Erstellen" }),
    );

    expect(await screen.findByRole("link", { name: /Urlaub/ })).toBeVisible();
    expect(body).toStrictEqual({ name: "Urlaub", member_ids: [2] });
    expect(screen.queryByRole("dialog")).not.toBeInTheDocument();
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

describe("shared account detail", () => {
  beforeEach(() => {
    mockSession();
  });

  it("shows name, members and the three tabs", async () => {
    server.use(
      http.get("/api/v1/shared-accounts/10", () =>
        HttpResponse.json({ data: trip }),
      ),
    );
    renderRoute("/shared/10");

    expect(
      await screen.findByRole("heading", { name: "Urlaub" }),
    ).toBeVisible();
    expect(screen.getByText("anna")).toBeVisible();
    expect(screen.getByText("ben")).toBeVisible();
  });

  it("switches between the three tab slots", async () => {
    server.use(
      http.get("/api/v1/shared-accounts/10", () =>
        HttpResponse.json({ data: trip }),
      ),
    );
    renderRoute("/shared/10");

    expect(await screen.findByRole("tab", { name: "Buchungen" })).toBeVisible();
    expect(screen.getByRole("tab", { name: "Salden" })).toBeVisible();

    await userEvent.click(screen.getByRole("tab", { name: "Einstellungen" }));

    expect(
      screen.getByRole("tab", { name: "Einstellungen", selected: true }),
    ).toBeVisible();
    expect(screen.getByRole("tabpanel")).toBeInTheDocument();
  });

  it("shows not found on 404", async () => {
    server.use(
      http.get(
        "/api/v1/shared-accounts/99",
        () => new HttpResponse(null, { status: 404 }),
      ),
    );
    renderRoute("/shared/99");

    expect(
      await screen.findByText("Gemeinschaftskonto nicht gefunden."),
    ).toBeVisible();
  });

  it("is reached from the list", async () => {
    mockList([trip]);
    server.use(
      http.get("/api/v1/shared-accounts/10", () =>
        HttpResponse.json({ data: trip }),
      ),
    );
    const { router } = renderRoute("/shared");

    await userEvent.click(await screen.findByRole("link", { name: /Urlaub/ }));

    await waitFor(() => {
      expect(locationOf(router)).toBe("/shared/10");
    });
  });
});
