import { screen, waitFor } from "@testing-library/react";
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
}

const friendRequest: Item = {
  id: "11111111-1111-4111-8111-111111111111",
  type: "friend_request",
  read_at: null,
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
          ...item,
          data: {},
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

describe("notification bell", () => {
  it("shows the unread count and links to the list", async () => {
    mockCount(3);
    renderRoute("/");

    const link = await screen.findByRole(
      "link",
      {
        name: "Benachrichtigungen, 3 ungelesen",
      },
      { timeout: 3000 },
    );

    expect(link).toHaveAttribute("href", "/notifications");
  });

  it("shows no badge when nothing is unread", async () => {
    mockCount(0);
    renderRoute("/");

    const link = await screen.findByRole(
      "link",
      { name: "Benachrichtigungen" },
      { timeout: 3000 },
    );

    expect(link).not.toHaveTextContent(/\d/u);
  });

  it("caps a large count", async () => {
    mockCount(150);
    renderRoute("/");

    expect(
      await screen.findByRole(
        "link",
        { name: "Benachrichtigungen, 150 ungelesen" },
        { timeout: 3000 },
      ),
    ).toHaveTextContent("99+");
  });

  it("polls every 60 s and on window focus", async () => {
    mockCount(1);
    const { queryClient } = renderRoute("/");
    await screen.findByRole(
      "link",
      { name: "Benachrichtigungen, 1 ungelesen" },
      { timeout: 3000 },
    );

    const query = queryClient
      .getQueryCache()
      .find({ queryKey: ["notifications", "unread-count"] });

    expect(query?.observers[0]?.options.refetchInterval).toBe(60_000);
    expect(query?.observers[0]?.options.refetchOnWindowFocus).toBe(true);
  });
});

describe("notifications page", () => {
  it("lists translated messages and a generic text for unknown types", async () => {
    mockList([friendRequest, unknown, alreadyRead]);
    renderRoute("/notifications");

    expect(
      await screen.findByRole("heading", {
        level: 1,
        name: "Benachrichtigungen",
      }),
    ).toBeInTheDocument();
    expect(
      await screen.findByText("Du hast eine Freundschaftsanfrage erhalten."),
    ).toBeInTheDocument();
    expect(screen.getByText("Neue Benachrichtigung")).toBeInTheDocument();
    expect(
      screen.getByText("Eine Zahlung wurde bestätigt."),
    ).toBeInTheDocument();
  });

  it("follows the language", async () => {
    mockList([friendRequest]);
    mockSettings({ locale: "en", paypal_me_name: null });
    await i18n.changeLanguage("en");
    renderRoute("/notifications");

    expect(
      await screen.findByText("You received a friend request."),
    ).toBeInTheDocument();
  });

  it("shows an empty state", async () => {
    mockList([]);
    renderRoute("/notifications");

    expect(
      await screen.findByText("Keine Benachrichtigungen."),
    ).toBeInTheDocument();
  });

  it("marks an item read when opened", async () => {
    mockList([friendRequest]);
    let marked: string | null = null;
    server.use(
      http.post("/api/v1/notifications/:id/read", ({ params }) => {
        marked = String(params["id"]);

        return new HttpResponse(null, { status: 204 });
      }),
    );
    renderRoute("/notifications");
    const user = userEvent.setup();

    await user.click(
      await screen.findByRole("button", {
        name: /Freundschaftsanfrage erhalten/u,
      }),
    );

    await waitFor(() => {
      expect(marked).toBe(friendRequest.id);
    });
    await waitFor(() => {
      expect(
        screen.getByRole("button", { name: /Freundschaftsanfrage erhalten/u }),
      ).toHaveAttribute("data-read", "true");
    });
  });

  it("marks all read", async () => {
    mockList([friendRequest, unknown]);
    mockCount(2);
    let called = false;
    server.use(
      http.post("/api/v1/notifications/read-all", () => {
        called = true;

        return new HttpResponse(null, { status: 204 });
      }),
    );
    renderRoute("/notifications");
    const user = userEvent.setup();
    await screen.findByText("Neue Benachrichtigung");
    mockCount(0);

    await user.click(screen.getByRole("button", { name: "Alle gelesen" }));

    await waitFor(() => {
      expect(called).toBe(true);
    });
    await waitFor(() => {
      expect(
        screen
          .getAllByRole("button", { name: /Benachrichtigung|Freundschaft/u })
          .filter((button) => button.dataset["read"] === "true"),
      ).toHaveLength(2);
    });

    expect(
      await screen.findByRole(
        "link",
        { name: "Benachrichtigungen" },
        { timeout: 3000 },
      ),
    ).toBeInTheDocument();
  });

  it("shows an error with retry when the list fails", async () => {
    server.use(
      http.get(
        "/api/v1/notifications",
        () => new HttpResponse(null, { status: 500 }),
      ),
    );
    renderRoute("/notifications");

    expect(await screen.findByRole("alert")).toHaveTextContent(
      "Etwas ist schiefgelaufen",
    );
    expect(
      screen.getByRole("button", { name: "Erneut versuchen" }),
    ).toBeInTheDocument();
  });
});
