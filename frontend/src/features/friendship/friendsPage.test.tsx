import { screen, within } from "@testing-library/react";
import userEvent from "@testing-library/user-event";
import { http, HttpResponse } from "msw";

import { bob, carla, mockLists } from "@/test/friendship";
import { server } from "@/test/msw-server";
import { renderRoute } from "@/test/render";
import { csrfOk, mockSession, mockSettings } from "@/test/session";

describe("friends page", () => {
  beforeEach(() => {
    mockSession();
    mockSettings();
    csrfOk();
  });

  it("lists incoming, outgoing and friends", async () => {
    mockLists({
      friends: [carla],
      incoming: [{ id: 5, status: "pending", user: bob }],
      outgoing: [
        { id: 6, status: "pending", user: { id: 4, username: "dan" } },
      ],
    });
    renderRoute("/friends");

    const incoming = await screen.findByRole("list", { name: "Anfragen" });

    expect(within(incoming).getByText("bob")).toBeInTheDocument();
    expect(within(incoming).getByText("über deinen Link")).toBeInTheDocument();

    const outgoing = screen.getByRole("list", { name: "Gesendet" });

    expect(within(outgoing).getByText("dan")).toBeInTheDocument();
    expect(
      within(outgoing).getByText("Wartet auf Bestätigung"),
    ).toBeInTheDocument();

    const friends = screen.getByRole("list", { name: "Deine Freunde" });

    expect(within(friends).getByText("carla")).toBeInTheDocument();
  });

  it("shows an empty state", async () => {
    mockLists();
    renderRoute("/friends");

    expect(await screen.findByText(/Noch keine Freunde/u)).toBeInTheDocument();
  });

  it("accepts a request and refreshes the lists", async () => {
    let accepted = false;
    server.use(
      http.get("/api/v1/friends", () =>
        HttpResponse.json({ data: accepted ? [bob] : [] }),
      ),
      http.get("/api/v1/friend-requests", () =>
        HttpResponse.json({
          data: {
            incoming: accepted ? [] : [{ id: 5, status: "pending", user: bob }],
            outgoing: [],
          },
        }),
      ),
      http.post("/api/v1/friend-requests/5/accept", () => {
        accepted = true;

        return HttpResponse.json({
          data: { id: 5, status: "accepted", user: bob },
        });
      }),
    );
    renderRoute("/friends");

    await userEvent.click(
      await screen.findByRole("button", {
        name: "Anfrage von bob annehmen",
      }),
    );

    const friends = await screen.findByRole("list", { name: "Deine Freunde" });

    expect(within(friends).getByText("bob")).toBeInTheDocument();
    expect(
      screen.queryByRole("list", { name: "Anfragen" }),
    ).not.toBeInTheDocument();
  });

  it("declines a request", async () => {
    let declined = false;
    server.use(
      http.get("/api/v1/friends", () => HttpResponse.json({ data: [] })),
      http.get("/api/v1/friend-requests", () =>
        HttpResponse.json({
          data: {
            incoming: declined ? [] : [{ id: 5, status: "pending", user: bob }],
            outgoing: [],
          },
        }),
      ),
      http.post("/api/v1/friend-requests/5/decline", () => {
        declined = true;

        return new HttpResponse(null, { status: 204 });
      }),
    );
    renderRoute("/friends");

    await userEvent.click(
      await screen.findByRole("button", {
        name: "Anfrage von bob ablehnen",
      }),
    );

    expect(await screen.findByText("Anfrage abgelehnt.")).toBeInTheDocument();
    expect(
      screen.queryByRole("list", { name: "Anfragen" }),
    ).not.toBeInTheDocument();
  });

  it("toasts and keeps the request when accepting fails", async () => {
    mockLists({ incoming: [{ id: 5, status: "pending", user: bob }] });
    server.use(
      http.post("/api/v1/friend-requests/5/accept", () =>
        HttpResponse.json({ message: "boom" }, { status: 500 }),
      ),
    );
    renderRoute("/friends");

    await userEvent.click(
      await screen.findByRole("button", { name: "Anfrage von bob annehmen" }),
    );

    expect(
      await screen.findByText(/Etwas ist schiefgelaufen/u),
    ).toBeInTheDocument();
    expect(
      screen.getByRole("button", { name: "Anfrage von bob annehmen" }),
    ).toBeEnabled();
  });

  it("removes a friend only after confirming", async () => {
    let removed = false;
    server.use(
      http.get("/api/v1/friends", () =>
        HttpResponse.json({ data: removed ? [] : [carla] }),
      ),
      http.get("/api/v1/friend-requests", () =>
        HttpResponse.json({ data: { incoming: [], outgoing: [] } }),
      ),
      http.delete("/api/v1/friends/3", () => {
        removed = true;

        return new HttpResponse(null, { status: 204 });
      }),
    );
    renderRoute("/friends");

    await userEvent.click(
      await screen.findByRole("button", { name: "carla entfernen" }),
    );
    const dialog = await screen.findByRole("dialog", {
      name: "Freund entfernen?",
    });

    expect(removed).toBe(false);

    await userEvent.click(
      within(dialog).getByRole("button", { name: "Entfernen" }),
    );

    expect(
      await screen.findByText("carla wurde entfernt."),
    ).toBeInTheDocument();
    expect(screen.queryByRole("dialog")).not.toBeInTheDocument();
    expect(removed).toBe(true);
  });

  it("keeps the friend when the dialog is cancelled", async () => {
    mockLists({ friends: [carla] });
    renderRoute("/friends");

    await userEvent.click(
      await screen.findByRole("button", { name: "carla entfernen" }),
    );
    const dialog = await screen.findByRole("dialog");
    await userEvent.click(
      within(dialog).getByRole("button", { name: "Abbrechen" }),
    );

    expect(screen.queryByRole("dialog")).not.toBeInTheDocument();
    expect(screen.getByText("carla")).toBeInTheDocument();
  });

  it("offers a retry when loading fails", async () => {
    server.use(
      http.get("/api/v1/friends", () =>
        HttpResponse.json({ message: "boom" }, { status: 500 }),
      ),
      http.get("/api/v1/friend-requests", () =>
        HttpResponse.json({ data: { incoming: [], outgoing: [] } }),
      ),
    );
    renderRoute("/friends");

    expect(
      await screen.findByText("Freunde konnten nicht geladen werden."),
    ).toBeInTheDocument();
    expect(
      screen.getByRole("button", { name: "Erneut versuchen" }),
    ).toBeInTheDocument();
  });
});
