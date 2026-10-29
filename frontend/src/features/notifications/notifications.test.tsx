import { screen, waitFor, within } from "@testing-library/react";
import userEvent from "@testing-library/user-event";
import { http, HttpResponse } from "msw";

import { i18n } from "@/i18n";
import { server } from "@/test/msw-server";
import { renderRoute } from "@/test/render";
import { mockSettings } from "@/test/session";

interface Item {
  readonly id: string;
  readonly type: string | null;
  readonly read_at: string | null;
  readonly data?: unknown;
}

const friendRequest: Item = {
  id: "11111111-1111-4111-8111-111111111111",
  type: "friend_request",
  read_at: null,
};
const invite: Item = {
  id: "44444444-4444-4444-8444-444444444444",
  type: "shared_account_invite",
  read_at: null,
  data: { shared_account_id: 7, name: "Trip", by: "ann" },
};
const unknown: Item = {
  id: "22222222-2222-4222-8222-222222222222",
  type: "something_new",
  read_at: null,
};
const alreadyRead: Item = {
  id: "33333333-3333-4333-8333-333333333333",
  type: "payment_confirmed",
  read_at: "2026-01-02T10:00:00.000000Z",
};

function mockList(items: readonly Item[]): void {
  server.use(
    http.get("/api/v1/notifications", () =>
      HttpResponse.json({
        data: items.map((item) => ({
          data: {},
          ...item,
          created_at: "2026-01-01T10:00:00.000000Z",
        })),
        links: { next: null },
        meta: { next_cursor: null },
      }),
    ),
  );
}

function mockCount(count: number): void {
  server.use(
    http.get("/api/v1/notifications/unread-count", () =>
      HttpResponse.json({ count }),
    ),
  );
}

async function openSheet(
  user: ReturnType<typeof userEvent.setup>,
): Promise<HTMLElement> {
  await user.click(
    await screen.findByRole(
      "button",
      { name: /^Benachrichtigungen/u },
      { timeout: 3000 },
    ),
  );

  return screen.findByRole("dialog", { name: "Benachrichtigungen" });
}

describe("notification bell", () => {
  it("shows the unread count on a button", async () => {
    mockCount(3);
    renderRoute("/");

    expect(
      await screen.findByRole(
        "button",
        { name: "Benachrichtigungen, 3 ungelesen" },
        { timeout: 3000 },
      ),
    ).toHaveTextContent("3");
  });

  it("shows no badge when nothing is unread", async () => {
    mockCount(0);
    renderRoute("/");

    expect(
      await screen.findByRole(
        "button",
        { name: "Benachrichtigungen" },
        { timeout: 3000 },
      ),
    ).not.toHaveTextContent(/\d/u);
  });

  it("caps a large count", async () => {
    mockCount(150);
    renderRoute("/");

    expect(
      await screen.findByRole(
        "button",
        { name: "Benachrichtigungen, 150 ungelesen" },
        { timeout: 3000 },
      ),
    ).toHaveTextContent("99+");
  });

  it("polls every 60 s and on window focus", async () => {
    mockCount(1);
    const { queryClient } = renderRoute("/");
    await screen.findByRole(
      "button",
      { name: "Benachrichtigungen, 1 ungelesen" },
      { timeout: 3000 },
    );

    const query = queryClient
      .getQueryCache()
      .find({ queryKey: ["notifications", "unread-count"] });

    expect(query?.observers[0]?.options.refetchInterval).toBe(60_000);
    expect(query?.observers[0]?.options.refetchOnWindowFocus).toBe(true);
  });

  it("has no /notifications page any more", async () => {
    renderRoute("/notifications");

    expect(await screen.findByRole("heading", { level: 1 })).toHaveTextContent(
      i18n.t("notFound.title"),
    );
  });
});

describe("notifications sheet", () => {
  it("lists translated messages and a generic text for unknown types", async () => {
    mockList([friendRequest, unknown, alreadyRead]);
    renderRoute("/");
    const sheet = await openSheet(userEvent.setup());

    expect(
      await within(sheet).findByText(
        "Du hast eine Freundschaftsanfrage erhalten.",
      ),
    ).toBeInTheDocument();
    expect(
      within(sheet).getByText("Neue Benachrichtigung"),
    ).toBeInTheDocument();
    expect(
      within(sheet).getByText("Eine Zahlung wurde bestätigt."),
    ).toBeInTheDocument();
  });

  it("follows the language", async () => {
    mockList([friendRequest]);
    mockSettings({ locale: "en", paypal_me_name: null });
    await i18n.changeLanguage("en");
    renderRoute("/");
    const user = userEvent.setup();
    await user.click(
      await screen.findByRole(
        "button",
        { name: /^Notifications/u },
        { timeout: 3000 },
      ),
    );

    expect(
      await screen.findByText("You received a friend request."),
    ).toBeInTheDocument();
  });

  it("shows an empty state", async () => {
    mockList([]);
    renderRoute("/");
    const sheet = await openSheet(userEvent.setup());

    expect(
      await within(sheet).findByText("Keine Benachrichtigungen."),
    ).toBeInTheDocument();
  });

  it("marks read, closes and opens the target on tap", async () => {
    mockList([invite]);
    let marked: string | null = null;
    server.use(
      http.post("/api/v1/notifications/:id/read", ({ params }) => {
        marked = String(params["id"]);

        return new HttpResponse(null, { status: 204 });
      }),
    );
    const { router } = renderRoute("/");
    const user = userEvent.setup();
    const sheet = await openSheet(user);

    await user.click(
      await within(sheet).findByRole("button", { name: /Gemeinschaftskonto/u }),
    );

    await waitFor(() => {
      expect(marked).toBe(invite.id);
    });
    await waitFor(() => {
      expect(router.state.location.pathname).toBe("/shared/7");
    });

    expect(screen.queryByRole("dialog")).not.toBeInTheDocument();
  });

  it("opens the friends screen for a friend request", async () => {
    mockList([friendRequest]);
    const { router } = renderRoute("/");
    const user = userEvent.setup();
    const sheet = await openSheet(user);

    await user.click(
      await within(sheet).findByRole("button", {
        name: /Freundschaftsanfrage erhalten/u,
      }),
    );

    await waitFor(() => {
      expect(router.state.location.pathname).toBe("/friends");
    });
  });

  it("only marks read when there is no target", async () => {
    mockList([unknown]);
    let marked = false;
    server.use(
      http.post("/api/v1/notifications/:id/read", () => {
        marked = true;

        return new HttpResponse(null, { status: 204 });
      }),
    );
    const { router } = renderRoute("/");
    const user = userEvent.setup();
    const sheet = await openSheet(user);

    await user.click(
      await within(sheet).findByRole("button", {
        name: /Neue Benachrichtigung/u,
      }),
    );

    await waitFor(() => {
      expect(marked).toBe(true);
    });
    await waitFor(() => {
      expect(
        screen.getByRole("button", { name: /Neue Benachrichtigung/u }),
      ).toHaveAttribute("data-read", "true");
    });

    expect(router.state.location.pathname).toBe("/");
    expect(screen.getByRole("dialog")).toBeInTheDocument();
  });

  it("marks all read and updates the badge", async () => {
    mockList([friendRequest, unknown]);
    mockCount(2);
    let called = false;
    server.use(
      http.post("/api/v1/notifications/read-all", () => {
        called = true;

        return new HttpResponse(null, { status: 204 });
      }),
    );
    renderRoute("/");
    const user = userEvent.setup();
    const sheet = await openSheet(user);
    await within(sheet).findByText("Neue Benachrichtigung");
    mockCount(0);

    await user.click(
      within(sheet).getByRole("button", { name: "Alle gelesen" }),
    );

    await waitFor(() => {
      expect(called).toBe(true);
    });
    await waitFor(() => {
      expect(
        within(sheet)
          .getAllByRole("button", { name: /Benachrichtigung|Freundschaft/u })
          .filter((button) => button.dataset["read"] === "true"),
      ).toHaveLength(2);
    });
    await waitFor(() => {
      expect(
        screen.getByRole("button", {
          name: "Benachrichtigungen",
          hidden: true,
        }),
      ).not.toHaveTextContent(/\d/u);
    });
  });

  it("returns focus to the bell on close", async () => {
    mockList([]);
    renderRoute("/");
    const user = userEvent.setup();
    const bell = await screen.findByRole(
      "button",
      { name: /^Benachrichtigungen/u },
      { timeout: 3000 },
    );
    await openSheet(user);

    await user.keyboard("{Escape}");

    await waitFor(() => {
      expect(bell).toHaveFocus();
    });
  });

  it("shows an error with retry when the list fails", async () => {
    server.use(
      http.get(
        "/api/v1/notifications",
        () => new HttpResponse(null, { status: 500 }),
      ),
    );
    renderRoute("/");
    const sheet = await openSheet(userEvent.setup());

    expect(await within(sheet).findByRole("alert")).toHaveTextContent(
      "Etwas ist schiefgelaufen",
    );
    expect(
      within(sheet).getByRole("button", { name: "Erneut versuchen" }),
    ).toBeInTheDocument();
  });
});
