import { screen } from "@testing-library/react";
import userEvent from "@testing-library/user-event";
import { delay, http, HttpResponse } from "msw";

import { fetchCurrentUser } from "@/features/identity/api";
import { currentUserKey } from "@/features/identity/queries";
import { server } from "@/test/msw-server";
import { renderRoute } from "@/test/render";
import { locationOf, mockSession, testUser } from "@/test/session";

describe("current user", () => {
  it("is cached under ['identity', 'user']", () => {
    expect(currentUserKey).toStrictEqual(["identity", "user"]);
  });

  it("resolves to the user", async () => {
    await expect(fetchCurrentUser()).resolves.toStrictEqual(testUser);
  });

  it("resolves to null on 401", async () => {
    mockSession(null);

    await expect(fetchCurrentUser()).resolves.toBeNull();
  });

  it("rejects on other failures", async () => {
    server.use(
      http.get("/api/v1/user", () => new HttpResponse(null, { status: 500 })),
    );

    await expect(fetchCurrentUser()).rejects.toThrow(/500/u);
  });
});

describe("auth guard", () => {
  it("sends a guest to /login with the wanted path as next", async () => {
    mockSession(null);
    const { router } = renderRoute("/accounts?tab=a");

    expect(
      await screen.findByRole("heading", { level: 1, name: "Anmelden" }),
    ).toBeInTheDocument();
    expect(locationOf(router)).toBe("/login?next=%2Faccounts%3Ftab%3Da");
  });

  it("sends a guest on / to plain /login", async () => {
    mockSession(null);
    const { router } = renderRoute("/");

    await screen.findByRole("heading", { level: 1, name: "Anmelden" });

    expect(locationOf(router)).toBe("/login");
  });

  it("lets a signed-in user in", async () => {
    renderRoute("/accounts");

    expect(
      await screen.findByRole("heading", { level: 1, name: "Konten" }),
    ).toBeInTheDocument();
  });

  it.each(["/login", "/register"])(
    "sends a signed-in user on %s to /",
    async (path) => {
      const { router } = renderRoute(path);

      expect(
        await screen.findByRole("heading", { level: 1, name: "Übersicht" }),
      ).toBeInTheDocument();
      expect(locationOf(router)).toBe("/");
    },
  );

  it("shows the auth frame with a loading status on /login while the session check runs", async () => {
    server.use(
      http.get("/api/v1/user", async () => {
        await delay("infinite");
      }),
    );
    renderRoute("/login");

    expect(
      await screen.findByRole("status", { name: "Lädt" }),
    ).toBeInTheDocument();
    expect(screen.getByRole("main")).toBeInTheDocument();
  });

  it("offers a retry when the session check fails", async () => {
    server.use(
      http.get("/api/v1/user", () => new HttpResponse(null, { status: 500 })),
    );
    renderRoute("/");

    expect(await screen.findByRole("alert")).toHaveTextContent(
      "Die Sitzung konnte nicht geprüft werden",
    );

    mockSession();
    await userEvent.click(
      screen.getByRole("button", { name: "Erneut versuchen" }),
    );

    expect(
      await screen.findByRole("heading", { level: 1, name: "Übersicht" }),
    ).toBeInTheDocument();
  });
});

describe("loading placeholders", () => {
  it("match the card height on /login and /register and honour reduced motion", async () => {
    server.use(http.get("/api/v1/user", async () => delay("infinite")));

    const { unmount } = renderRoute("/login");

    expect(await screen.findByRole("status")).toHaveClass(
      "h-120",
      "motion-reduce:animate-none",
    );

    unmount();

    renderRoute("/register");

    expect(await screen.findByRole("status")).toHaveClass(
      "h-138",
      "motion-reduce:animate-none",
    );
  });

  it.each([
    ["/forgot-password", "h-89"],
    ["/reset-password?token=abc&email=a%40b.de", "h-105"],
  ])("match the card height on %s", async (path, height) => {
    server.use(http.get("/api/v1/user", async () => delay("infinite")));
    renderRoute(path);

    expect(await screen.findByRole("status")).toHaveClass(height);
  });

  it("RequireAuth placeholder honours reduced motion", async () => {
    server.use(http.get("/api/v1/user", async () => delay("infinite")));
    renderRoute("/accounts");

    expect(await screen.findByRole("status")).toHaveClass(
      "motion-reduce:animate-none",
    );
  });
});
