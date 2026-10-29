import { screen, within } from "@testing-library/react";
import userEvent from "@testing-library/user-event";
import { http, HttpResponse } from "msw";

import type { SavingsGoal } from "@/features/savings/api";
import { cash, main, mockList } from "@/test/accounts";
import { server } from "@/test/msw-server";
import { renderRoute } from "@/test/render";
import { csrfOk } from "@/test/session";

const goal: SavingsGoal = {
  id: 7,
  account_id: 2,
  name: "Urlaub",
  target_cents: 500000,
  monthly_rate_cents: 20000,
  ends_on: "2099-06-30",
  current_cents: 120000,
  progress_bp: 2400,
};

function mockGoals(goals: SavingsGoal[]): void {
  server.use(
    http.get("/api/v1/savings-goals", () => HttpResponse.json({ data: goals })),
  );
}

async function openSavingsTab(): Promise<void> {
  await userEvent.click(
    await screen.findByRole("tab", { name: "Sparen" }, { timeout: 5000 }),
  );
}

describe("savings tab", () => {
  it("shows goals with a progress bar and the transfer hint", async () => {
    mockList([main, cash]);
    mockGoals([goal]);
    renderRoute("/accounts");
    await openSavingsTab();

    const bar = await screen.findByRole("progressbar", { name: "Urlaub" });

    expect(bar).toHaveAttribute("aria-valuenow", "24");
    expect(bar).toHaveAttribute(
      "aria-valuetext",
      expect.stringContaining("24 %"),
    );
    expect(bar).toHaveAttribute(
      "aria-valuetext",
      expect.stringContaining("1.200,00"),
    );
    expect(
      screen.getByText(/per Umbuchung auf das verknüpfte Konto/u),
    ).toBeVisible();
    expect(screen.getByText("Bargeld")).toBeVisible();
  });

  it("shows an empty state", async () => {
    mockList([main]);
    mockGoals([]);
    renderRoute("/accounts");
    await openSavingsTab();

    expect(await screen.findByText("Noch keine Sparziele.")).toBeVisible();
  });

  it("creates a goal and offers only free accounts", async () => {
    csrfOk();
    mockList([main, cash]);
    const goals: SavingsGoal[] = [goal];
    let body: unknown = null;
    server.use(
      http.get("/api/v1/savings-goals", () =>
        HttpResponse.json({ data: goals }),
      ),
      http.post("/api/v1/savings-goals", async ({ request }) => {
        body = await request.json();
        const created = { ...goal, id: 8, account_id: 1, name: "Auto" };
        goals.push(created);

        return HttpResponse.json({ data: created }, { status: 201 });
      }),
    );
    renderRoute("/accounts");
    await openSavingsTab();
    await userEvent.click(
      await screen.findByRole("button", { name: "Sparziel anlegen" }),
    );

    const dialog = await screen.findByRole("dialog", {
      name: "Sparziel anlegen",
    });
    const options = within(
      within(dialog).getByLabelText("Verknüpftes Konto"),
    ).getAllByRole("option");

    expect(options.map((option) => option.textContent)).toStrictEqual([
      "Konto wählen",
      "Girokonto",
    ]);

    await userEvent.type(within(dialog).getByLabelText("Name"), "Auto");
    await userEvent.type(within(dialog).getByLabelText("Zielbetrag"), "8.000");
    await userEvent.type(
      within(dialog).getByLabelText("Monatliche Sparrate"),
      "150,50",
    );
    await userEvent.type(
      within(dialog).getByLabelText("Enddatum"),
      "2099-12-31",
    );
    await userEvent.selectOptions(
      within(dialog).getByLabelText("Verknüpftes Konto"),
      "Girokonto",
    );
    await userEvent.click(
      within(dialog).getByRole("button", { name: "Anlegen" }),
    );

    expect(await screen.findByText("Sparziel angelegt.")).toBeVisible();
    expect(body).toStrictEqual({
      account_id: 1,
      name: "Auto",
      target_cents: 800000,
      monthly_rate_cents: 15050,
      ends_on: "2099-12-31",
    });
    expect(
      await screen.findByRole("progressbar", { name: "Auto" }),
    ).toBeVisible();
  });

  it("validates the form before sending", async () => {
    mockList([main]);
    mockGoals([]);
    renderRoute("/accounts");
    await openSavingsTab();
    await userEvent.click(
      await screen.findByRole("button", { name: "Sparziel anlegen" }),
    );
    const dialog = await screen.findByRole("dialog");
    await userEvent.type(
      within(dialog).getByLabelText("Enddatum"),
      "2001-01-01",
    );
    await userEvent.click(
      within(dialog).getByRole("button", { name: "Anlegen" }),
    );

    expect(
      await within(dialog).findByText("Bitte einen Namen eingeben."),
    ).toBeVisible();
    expect(within(dialog).getByText("Bitte ein Konto wählen.")).toBeVisible();
    expect(
      within(dialog).getByText(
        "Das Enddatum darf nicht in der Vergangenheit liegen.",
      ),
    ).toBeVisible();
  });

  it("edits a goal; its own account stays selectable", async () => {
    csrfOk();
    mockList([main, cash]);
    mockGoals([goal]);
    let body: unknown = null;
    server.use(
      http.patch("/api/v1/savings-goals/7", async ({ request }) => {
        body = await request.json();

        return HttpResponse.json({ data: { ...goal, name: "Reise" } });
      }),
    );
    renderRoute("/accounts");
    await openSavingsTab();
    await userEvent.click(
      await screen.findByRole("button", { name: "Urlaub bearbeiten" }),
    );
    const dialog = await screen.findByRole("dialog", {
      name: "Sparziel bearbeiten",
    });

    expect(within(dialog).getByLabelText("Zielbetrag")).toHaveValue("5000,00");
    expect(within(dialog).getByLabelText("Verknüpftes Konto")).toHaveValue("2");

    const name = within(dialog).getByLabelText("Name");
    await userEvent.clear(name);
    await userEvent.type(name, "Reise");
    await userEvent.click(
      within(dialog).getByRole("button", { name: "Speichern" }),
    );

    expect(await screen.findByText("Sparziel gespeichert.")).toBeVisible();
    expect(body).toStrictEqual({
      account_id: 2,
      name: "Reise",
      target_cents: 500000,
      monthly_rate_cents: 20000,
      ends_on: "2099-06-30",
    });
  });

  it("shows a server error on the account field", async () => {
    csrfOk();
    mockList([main]);
    mockGoals([]);
    server.use(
      http.post("/api/v1/savings-goals", () =>
        HttpResponse.json(
          {
            message: "x",
            errors: {
              account_id: [
                "Dieses Konto ist bereits mit einem Sparziel verknüpft.",
              ],
            },
          },
          { status: 422 },
        ),
      ),
    );
    renderRoute("/accounts");
    await openSavingsTab();
    await userEvent.click(
      await screen.findByRole("button", { name: "Sparziel anlegen" }),
    );
    const dialog = await screen.findByRole("dialog");
    await userEvent.type(within(dialog).getByLabelText("Name"), "Auto");
    await userEvent.type(within(dialog).getByLabelText("Zielbetrag"), "10");
    await userEvent.type(
      within(dialog).getByLabelText("Enddatum"),
      "2099-12-31",
    );
    await userEvent.selectOptions(
      within(dialog).getByLabelText("Verknüpftes Konto"),
      "Girokonto",
    );
    await userEvent.click(
      within(dialog).getByRole("button", { name: "Anlegen" }),
    );

    expect(
      await within(dialog).findByText(
        "Dieses Konto ist bereits mit einem Sparziel verknüpft.",
      ),
    ).toBeVisible();
  });

  it("deletes after confirmation and keeps the goal when cancelled", async () => {
    csrfOk();
    mockList([main, cash]);
    const goals = [goal];
    let deleted = 0;
    server.use(
      http.get("/api/v1/savings-goals", () =>
        HttpResponse.json({ data: goals }),
      ),
      http.delete("/api/v1/savings-goals/7", () => {
        deleted += 1;
        goals.splice(0, 1);

        return new HttpResponse(null, { status: 204 });
      }),
    );
    renderRoute("/accounts");
    await openSavingsTab();
    await userEvent.click(
      await screen.findByRole("button", { name: "Urlaub löschen" }),
    );
    let dialog = await screen.findByRole("dialog", {
      name: "Sparziel löschen?",
    });
    await userEvent.click(
      within(dialog).getByRole("button", { name: "Abbrechen" }),
    );

    expect(deleted).toBe(0);
    expect(screen.getByRole("progressbar", { name: "Urlaub" })).toBeVisible();

    await userEvent.click(
      screen.getByRole("button", { name: "Urlaub löschen" }),
    );
    dialog = await screen.findByRole("dialog", { name: "Sparziel löschen?" });
    await userEvent.click(
      within(dialog).getByRole("button", { name: "Löschen" }),
    );

    expect(await screen.findByText("Sparziel gelöscht.")).toBeVisible();
    expect(await screen.findByText("Noch keine Sparziele.")).toBeVisible();
    expect(deleted).toBe(1);
  });

  it("offers a retry when loading fails", async () => {
    mockList([main]);
    server.use(
      http.get(
        "/api/v1/savings-goals",
        () => new HttpResponse(null, { status: 500 }),
      ),
    );
    renderRoute("/accounts");
    await openSavingsTab();

    expect(
      await screen.findByText("Sparziele konnten nicht geladen werden."),
    ).toBeVisible();

    mockGoals([]);
    await userEvent.click(
      screen.getByRole("button", { name: "Erneut versuchen" }),
    );

    expect(await screen.findByText("Noch keine Sparziele.")).toBeVisible();
  });

  it("announces the loading skeleton as a status", async () => {
    mockList([main]);
    server.use(
      http.get("/api/v1/savings-goals", async () => {
        await new Promise((resolve) => setTimeout(resolve, 200));
        return HttpResponse.json({ data: [] });
      }),
    );
    renderRoute("/accounts");
    await openSavingsTab();

    expect(await screen.findByRole("status")).toBeVisible();
  });
});
