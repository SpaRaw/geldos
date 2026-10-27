import { screen, waitFor, within } from "@testing-library/react";
import userEvent from "@testing-library/user-event";
import { delay, http, HttpResponse } from "msw";

import { cash, main, mockList, old } from "@/test/accounts";
import { server } from "@/test/msw-server";
import { renderRoute } from "@/test/render";
import { csrfOk } from "@/test/session";

describe("accounts page management", () => {
  it("renames an account", async () => {
    csrfOk();
    const accounts = [main, cash];
    mockList(accounts);
    let body: unknown = null;
    server.use(
      http.patch("/api/v1/accounts/2", async ({ request }) => {
        body = await request.json();
        accounts[1] = { ...cash, name: "Portemonnaie" };

        return HttpResponse.json({ data: accounts[1] });
      }),
    );
    renderRoute("/accounts");

    await userEvent.click(
      // First render in the file loads the lazy route cold; allow for a loaded CI box.
      await screen.findByRole(
        "button",
        { name: "Bargeld umbenennen" },
        { timeout: 5000 },
      ),
    );
    const dialog = await screen.findByRole("dialog", {
      name: "Konto umbenennen",
    });
    const name = within(dialog).getByLabelText("Name");

    expect(name).toHaveValue("Bargeld");

    await userEvent.clear(name);
    await userEvent.type(name, "Portemonnaie");
    await userEvent.click(
      within(dialog).getByRole("button", { name: "Speichern" }),
    );

    expect(await screen.findByText("Portemonnaie")).toBeInTheDocument();
    expect(body).toStrictEqual({ name: "Portemonnaie" });
    expect(await screen.findByText("Konto umbenannt.")).toBeVisible();
  });

  it("archives after confirmation and keeps the list when cancelled", async () => {
    csrfOk();
    const accounts = [main, cash];
    mockList(accounts);
    let archived = 0;
    server.use(
      http.post("/api/v1/accounts/2/archive", () => {
        archived += 1;
        accounts.splice(1, 1);

        return HttpResponse.json({
          data: { ...cash, archived_at: "2026-01-01T00:00:00Z" },
        });
      }),
    );
    renderRoute("/accounts");

    await userEvent.click(
      await screen.findByRole("button", { name: "Bargeld archivieren" }),
    );
    let dialog = await screen.findByRole("dialog", {
      name: "Konto archivieren?",
    });
    await userEvent.click(
      within(dialog).getByRole("button", { name: "Abbrechen" }),
    );

    expect(archived).toBe(0);
    expect(screen.getByText("Bargeld")).toBeInTheDocument();

    await userEvent.click(
      screen.getByRole("button", { name: "Bargeld archivieren" }),
    );
    dialog = await screen.findByRole("dialog", { name: "Konto archivieren?" });
    await userEvent.click(
      within(dialog).getByRole("button", { name: "Archivieren" }),
    );

    await waitFor(() => {
      expect(screen.queryByText("Bargeld")).toBeNull();
    });

    expect(archived).toBe(1);
    expect(await screen.findByText("Konto archiviert.")).toBeVisible();
  });

  it("offers no archive action on the main account", async () => {
    mockList([main, cash]);
    renderRoute("/accounts");

    await screen.findByText("Girokonto");

    expect(
      screen.queryByRole("button", { name: "Girokonto archivieren" }),
    ).toBeNull();
    expect(
      screen.getByRole("button", { name: "Girokonto umbenennen" }),
    ).toBeInTheDocument();
    expect(
      screen.getByRole("button", { name: "Bargeld archivieren" }),
    ).toBeInTheDocument();
  });

  it("shows archived accounts on toggle and unarchives them", async () => {
    csrfOk();
    const queries = mockList([main], [old]);
    server.use(
      http.post("/api/v1/accounts/3/unarchive", () => {
        return HttpResponse.json({ data: { ...old, archived_at: null } });
      }),
    );
    renderRoute("/accounts");

    await screen.findByText("Girokonto");

    expect(screen.queryByText("Altes Konto")).toBeNull();

    await userEvent.click(
      screen.getByRole("checkbox", { name: "Archivierte anzeigen" }),
    );

    expect(await screen.findByText("Altes Konto")).toBeInTheDocument();
    expect(queries).toContain("?archived=1");
    // Archived balances stay out of the sum.
    expect(screen.getByTestId("accounts-total")).toHaveTextContent("1.234,56");

    await userEvent.click(
      screen.getByRole("button", { name: "Altes Konto wiederherstellen" }),
    );

    expect(await screen.findByText("Konto wiederhergestellt.")).toBeVisible();
  });

  it("toasts when archiving fails and keeps the account", async () => {
    csrfOk();
    mockList([main, cash]);
    server.use(
      http.post("/api/v1/accounts/2/archive", () =>
        HttpResponse.json({ message: "boom" }, { status: 500 }),
      ),
    );
    renderRoute("/accounts");

    await userEvent.click(
      await screen.findByRole("button", { name: "Bargeld archivieren" }),
    );
    const dialog = await screen.findByRole("dialog");
    await userEvent.click(
      within(dialog).getByRole("button", { name: "Archivieren" }),
    );

    expect(
      await screen.findByText(
        "Etwas ist schiefgelaufen. Bitte später erneut versuchen.",
      ),
    ).toBeInTheDocument();
    expect(screen.getByText("Bargeld")).toBeInTheDocument();
  });

  it("marks the rename button busy while saving", async () => {
    csrfOk();
    mockList([main, cash]);
    server.use(
      http.patch("/api/v1/accounts/2", async () => {
        await delay("infinite");

        return HttpResponse.json({});
      }),
    );
    renderRoute("/accounts");

    await userEvent.click(
      await screen.findByRole("button", { name: "Bargeld umbenennen" }),
    );
    const dialog = await screen.findByRole("dialog", {
      name: "Konto umbenennen",
    });
    await userEvent.click(
      within(dialog).getByRole("button", { name: "Speichern" }),
    );

    const submit = within(dialog).getByRole("button", { name: "Speichern" });
    await waitFor(() => {
      expect(submit).toHaveAttribute("aria-busy", "true");
    });

    expect(submit).toBeDisabled();
    expect(within(submit).getByTestId("button-spinner")).toBeInTheDocument();
  });

  it("marks the archive button busy while archiving", async () => {
    csrfOk();
    mockList([main, cash]);
    server.use(
      http.post("/api/v1/accounts/2/archive", async () => {
        await delay("infinite");

        return HttpResponse.json({});
      }),
    );
    renderRoute("/accounts");

    await userEvent.click(
      await screen.findByRole("button", { name: "Bargeld archivieren" }),
    );
    const dialog = await screen.findByRole("dialog");
    await userEvent.click(
      within(dialog).getByRole("button", { name: "Archivieren" }),
    );

    const confirm = within(dialog).getByRole("button", { name: "Archivieren" });
    await waitFor(() => {
      expect(confirm).toHaveAttribute("aria-busy", "true");
    });

    expect(confirm).toBeDisabled();
    expect(within(confirm).getByTestId("button-spinner")).toBeInTheDocument();
  });
});
