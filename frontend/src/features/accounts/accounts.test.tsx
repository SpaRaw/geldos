import { screen, waitFor, within } from "@testing-library/react";
import userEvent from "@testing-library/user-event";
import { delay, http, HttpResponse } from "msw";

import { i18n } from "@/i18n";
import { account, cash, main, mockList } from "@/test/accounts";
import { server } from "@/test/msw-server";
import { renderRoute } from "@/test/render";
import { csrfOk, mockSettings } from "@/test/session";

async function openCreateDialog(): Promise<HTMLElement> {
  await userEvent.click(
    await screen.findByRole("button", { name: "Konto anlegen" }),
  );

  return screen.findByRole("dialog", { name: "Konto anlegen" });
}

describe("accounts page", () => {
  it("lists accounts with balance, main badge and the active sum", async () => {
    mockList([main, cash]);
    renderRoute("/accounts");

    expect(
      await screen.findByRole("heading", { level: 1, name: "Konten" }),
    ).toBeInTheDocument();

    const list = await screen.findByRole("list", { name: "Konten" });
    const [first, second] = within(list).getAllByRole("listitem");

    expect(first).toHaveTextContent(/Girokonto.*Hauptkonto.*1\.234,56/u);
    expect(second).toHaveTextContent(/Bargeld.*-50,00/u);
    expect(second).not.toHaveTextContent("Hauptkonto");
    expect(screen.getByTestId("accounts-total")).toHaveTextContent("1.184,56");
  });

  it("formats in English when the language is English", async () => {
    mockList([main]);
    mockSettings({ locale: "en", paypal_me_name: null });
    await i18n.changeLanguage("en");
    renderRoute("/accounts");

    expect(
      (await screen.findAllByText("€1,234.56", { exact: false })).length,
    ).toBeGreaterThan(0);
  });

  it("shows a skeleton while loading", async () => {
    server.use(
      http.get("/api/v1/accounts", async () => {
        await delay("infinite");

        return HttpResponse.json({ data: [] });
      }),
    );
    renderRoute("/accounts");

    expect(
      await screen.findByRole("status", { name: "Konten werden geladen" }),
    ).toBeInTheDocument();
  });

  it("reserves the total row with a skeleton while loading", async () => {
    server.use(
      http.get("/api/v1/accounts", async () => {
        await delay("infinite");

        return HttpResponse.json({ data: [] });
      }),
    );
    renderRoute("/accounts");

    expect(
      await screen.findByTestId("accounts-total-skeleton"),
    ).toBeInTheDocument();
    expect(screen.queryByTestId("accounts-total")).toBeNull();
  });

  it("replaces the total skeleton with the sum once loaded", async () => {
    mockList([main]);
    renderRoute("/accounts");

    expect(await screen.findByTestId("accounts-total")).toHaveTextContent(
      "1.234,56",
    );
    expect(screen.queryByTestId("accounts-total-skeleton")).toBeNull();
  });

  it("shows an empty state", async () => {
    mockList([]);
    renderRoute("/accounts");

    expect(await screen.findByText("Noch keine Konten.")).toBeInTheDocument();
  });

  it("shows an error state and retries", async () => {
    let fail = true;
    server.use(
      http.get("/api/v1/accounts", () =>
        fail
          ? HttpResponse.json({ message: "boom" }, { status: 500 })
          : HttpResponse.json({ data: [main] }),
      ),
    );
    renderRoute("/accounts");

    expect(await screen.findByRole("alert")).toHaveTextContent(
      "Konten konnten nicht geladen werden.",
    );

    fail = false;
    await userEvent.click(
      screen.getByRole("button", { name: "Erneut versuchen" }),
    );

    expect(await screen.findByText("Girokonto")).toBeInTheDocument();
  });

  it("shows no total and no total skeleton when the list fails", async () => {
    server.use(
      http.get("/api/v1/accounts", () =>
        HttpResponse.json({ message: "boom" }, { status: 500 }),
      ),
    );
    renderRoute("/accounts");

    await screen.findByRole("alert");

    expect(screen.queryByTestId("accounts-total-skeleton")).toBeNull();
    expect(screen.queryByTestId("accounts-total")).toBeNull();
  });

  it("creates an account with a negative opening balance", async () => {
    csrfOk();
    const accounts = [main];
    mockList(accounts);
    let body: unknown = null;
    const created = account({
      id: 9,
      name: "Kredit",
      is_main: false,
      balance_cents: -12050,
    });
    server.use(
      http.post("/api/v1/accounts", async ({ request }) => {
        body = await request.json();
        accounts.push(created);

        return HttpResponse.json({ data: created }, { status: 201 });
      }),
    );
    renderRoute("/accounts");

    const dialog = await openCreateDialog();
    await userEvent.type(within(dialog).getByLabelText("Name"), "Kredit");
    await userEvent.type(
      within(dialog).getByLabelText("Startsaldo"),
      "-120,50",
    );
    await userEvent.click(
      within(dialog).getByRole("button", { name: "Anlegen" }),
    );

    expect(await screen.findByText("Kredit")).toBeInTheDocument();
    expect(body).toStrictEqual({
      name: "Kredit",
      opening_balance_cents: -12050,
    });
    expect(screen.queryByRole("dialog")).toBeNull();
    expect(await screen.findByText("Konto angelegt.")).toBeVisible();
  });

  it("marks the create button busy while saving", async () => {
    csrfOk();
    mockList([main]);
    server.use(
      http.post("/api/v1/accounts", async () => {
        await delay("infinite");

        return HttpResponse.json({});
      }),
    );
    renderRoute("/accounts");

    const dialog = await openCreateDialog();
    await userEvent.type(within(dialog).getByLabelText("Name"), "Kredit");
    await userEvent.click(
      within(dialog).getByRole("button", { name: "Anlegen" }),
    );

    const submit = await within(dialog).findByRole("button", {
      name: "Anlegen",
    });
    await waitFor(() => {
      expect(submit).toHaveAttribute("aria-busy", "true");
    });

    expect(submit).toBeDisabled();
    expect(within(submit).getByTestId("button-spinner")).toBeInTheDocument();
  });

  it("omits an empty opening balance", async () => {
    csrfOk();
    mockList([main]);
    let body: unknown = null;
    server.use(
      http.post("/api/v1/accounts", async ({ request }) => {
        body = await request.json();

        return HttpResponse.json({ data: cash }, { status: 201 });
      }),
    );
    renderRoute("/accounts");

    const dialog = await openCreateDialog();
    await userEvent.type(within(dialog).getByLabelText("Name"), "Bargeld");
    await userEvent.click(
      within(dialog).getByRole("button", { name: "Anlegen" }),
    );

    await waitFor(() => {
      expect(body).toStrictEqual({ name: "Bargeld" });
    });
  });

  it("validates the form client side", async () => {
    mockList([main]);
    renderRoute("/accounts");

    const dialog = await openCreateDialog();
    await userEvent.type(within(dialog).getByLabelText("Startsaldo"), "abc");
    await userEvent.click(
      within(dialog).getByRole("button", { name: "Anlegen" }),
    );

    expect(
      await within(dialog).findByText("Bitte einen Namen eingeben."),
    ).toBeInTheDocument();
    expect(
      within(dialog).getByText("Ungültiger Betrag. Beispiel: 12,50"),
    ).toBeInTheDocument();
  });

  it("re-validates the opening balance in the new language after a switch", async () => {
    csrfOk();
    mockList([main]);
    let posted = 0;
    server.use(
      http.post("/api/v1/accounts", () => {
        posted += 1;

        return HttpResponse.json({ data: cash }, { status: 201 });
      }),
    );
    renderRoute("/accounts");

    const dialog = await openCreateDialog();
    await userEvent.type(within(dialog).getByLabelText("Name"), "X");
    // de: "1.234" is 1234 euros. en: it is no amount.
    await userEvent.type(within(dialog).getByLabelText("Startsaldo"), "1.234");
    await i18n.changeLanguage("en");
    await userEvent.click(
      await within(dialog).findByRole("button", { name: "Create" }),
    );

    expect(
      await within(dialog).findByText(/Invalid amount/u),
    ).toBeInTheDocument();
    expect(posted).toBe(0);
  });

  it("maps a 422 onto the fields", async () => {
    csrfOk();
    mockList([main]);
    server.use(
      http.post("/api/v1/accounts", () =>
        HttpResponse.json(
          {
            message: "invalid",
            errors: {
              name: ["Der Name ist bereits vergeben."],
              opening_balance_cents: ["Startsaldo zu groß."],
            },
          },
          { status: 422 },
        ),
      ),
    );
    renderRoute("/accounts");

    const dialog = await openCreateDialog();
    await userEvent.type(within(dialog).getByLabelText("Name"), "Girokonto");
    await userEvent.type(within(dialog).getByLabelText("Startsaldo"), "5");
    await userEvent.click(
      within(dialog).getByRole("button", { name: "Anlegen" }),
    );

    expect(
      await within(dialog).findByText("Der Name ist bereits vergeben."),
    ).toBeInTheDocument();
    expect(within(dialog).getByText("Startsaldo zu groß.")).toBeInTheDocument();
    expect(within(dialog).getByLabelText("Name")).toHaveValue("Girokonto");
  });
});
