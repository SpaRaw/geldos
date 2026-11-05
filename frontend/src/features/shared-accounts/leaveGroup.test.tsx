import { screen, waitFor, within } from "@testing-library/react";
import userEvent from "@testing-library/user-event";
import { http, HttpResponse, type JsonBodyType } from "msw";

import { mockGroup, owing } from "@/features/shared-accounts/groupFixtures";
import { cash, main, mockList as mockAccounts } from "@/test/accounts";
import { server } from "@/test/msw-server";
import { renderRoute } from "@/test/render";
import { mockSession } from "@/test/session";

const settled: JsonBodyType = {
  members: [
    { user_id: 1, net_cents: 0 },
    { user_id: 2, net_cents: 0 },
    { user_id: 3, net_cents: 0 },
  ],
  debts: [],
  open_entry_count: 0,
};

const NOT_ALLOWED = "Du kannst erst austreten";

function payment(fromUserId: number, toUserId: number): JsonBodyType {
  return {
    id: fromUserId * 10 + toUserId,
    from_user_id: fromUserId,
    to_user_id: toUserId,
    amount_cents: 1000,
    paid_at: null,
    confirmed_at: null,
    paypal_me_url: null,
  };
}

function mockLeaveContext(
  balances: JsonBodyType,
  openPayments: readonly JsonBodyType[] = [],
): void {
  mockSession();
  mockGroup({ balances, openPayments });
  mockAccounts([main, cash]);
  server.use(
    http.get("/api/v1/savings-goals", () => HttpResponse.json({ data: [] })),
    http.get("/api/v1/friends", () => HttpResponse.json({ data: [] })),
  );
}

/** Counts DELETE calls; answers with `response` (204 by default). */
function mockLeave(response?: () => Response): {
  readonly calls: () => number;
} {
  let calls = 0;
  server.use(
    http.delete("/api/v1/shared-accounts/10/membership", () => {
      calls += 1;

      return response?.() ?? new HttpResponse(null, { status: 204 });
    }),
  );

  return { calls: () => calls };
}

async function openSheet(): Promise<{
  readonly sheet: HTMLElement;
  readonly router: ReturnType<typeof renderRoute>["router"];
  readonly queryClient: ReturnType<typeof renderRoute>["queryClient"];
}> {
  const { router, queryClient } = renderRoute("/shared/10");
  await userEvent.click(
    await screen.findByRole("button", { name: "Gruppeneinstellungen" }),
  );

  return {
    sheet: await screen.findByRole("dialog", { name: "Gruppeneinstellungen" }),
    router,
    queryClient,
  };
}

async function findLeaveButton(sheet: HTMLElement): Promise<HTMLElement> {
  return within(sheet).findByRole("button", { name: "Gruppe verlassen" });
}

/** Waits until the checks are done and the button is enabled, then opens the confirmation. */
async function openConfirmation(sheet: HTMLElement): Promise<HTMLElement> {
  await waitFor(async () => {
    expect(await findLeaveButton(sheet)).toBeEnabled();
  });
  await userEvent.click(await findLeaveButton(sheet));

  return screen.findByRole("dialog", { name: "Gruppe verlassen?" });
}

describe("leaving a group from the settings sheet", () => {
  it("is disabled with what I owe as visible reason while my net is not 0", async () => {
    mockLeaveContext(owing);
    const { sheet } = await openSheet();
    const button = await findLeaveButton(sheet);

    expect(button).toBeDisabled();
    expect(button).toHaveAccessibleDescription(
      "Verlassen geht erst bei einem Saldo von 0 €. (Du schuldest 20,00\u00a0€)",
    );
    expect(within(sheet).getByText(/\(Du schuldest 20,00 €\)/)).toBeVisible();
  });

  it("names what I get back when I am the creditor", async () => {
    mockLeaveContext({
      members: [
        { user_id: 1, net_cents: 1500 },
        { user_id: 2, net_cents: -1500 },
      ],
      debts: [{ from_user_id: 2, to_user_id: 1, cents: 1500 }],
      open_entry_count: 0,
    });
    const { sheet } = await openSheet();

    expect(await findLeaveButton(sheet)).toBeDisabled();
    expect(within(sheet).getByText(/\(Du bekommst 15,00 €\)/)).toBeVisible();
  });

  it("is disabled when I owe an open payment even though my net is 0", async () => {
    mockLeaveContext(settled, [payment(1, 2)]);
    const { sheet } = await openSheet();
    const button = await findLeaveButton(sheet);

    expect(button).toBeDisabled();
    expect(button).toHaveAccessibleDescription(
      "Du hast eine offene Ausgleichszahlung. Du kannst die Gruppe erst verlassen, wenn sie bestätigt ist.",
    );
  });

  it("is disabled when I am the recipient of an open payment", async () => {
    mockLeaveContext(settled, [payment(3, 1)]);
    const { sheet } = await openSheet();

    expect(await findLeaveButton(sheet)).toBeDisabled();
    expect(
      within(sheet).getByText(/Du hast eine offene Ausgleichszahlung/),
    ).toBeVisible();
  });

  it("counts several open payments in the reason", async () => {
    mockLeaveContext(settled, [payment(1, 2), payment(3, 1)]);
    const { sheet } = await openSheet();

    expect(await findLeaveButton(sheet)).toBeDisabled();
    expect(
      within(sheet).getByText(/Du hast 2 offene Ausgleichszahlungen/),
    ).toBeVisible();
  });

  it("stays enabled when only other members have an open payment", async () => {
    mockLeaveContext(settled, [payment(2, 3)]);
    const { sheet } = await openSheet();
    const button = await findLeaveButton(sheet);

    expect(button).toBeEnabled();
    expect(
      within(sheet).getByText(/Du kannst die Gruppe verlassen/),
    ).toBeVisible();
    expect(within(sheet).queryByText(/offene Ausgleichszahlung/)).toBeNull();
  });

  it("asks for confirmation, leaves, toasts and goes to the group list", async () => {
    mockLeaveContext(settled);
    const leave = mockLeave();
    const { sheet, router } = await openSheet();
    const confirm = await openConfirmation(sheet);

    expect(leave.calls()).toBe(0);

    await userEvent.click(
      within(confirm).getByRole("button", { name: "Verlassen" }),
    );

    expect(await screen.findByText("Gruppe verlassen.")).toBeVisible();
    expect(leave.calls()).toBe(1);

    await waitFor(() => {
      expect(router.state.location.pathname).toBe("/shared");
    });
  });

  it("refreshes the group list and marks the group's own queries stale", async () => {
    mockLeaveContext(settled);
    mockLeave();
    server.use(
      http.get("/api/v1/shared-accounts", () =>
        HttpResponse.json({ data: [] }),
      ),
    );
    const { sheet, queryClient } = await openSheet();
    const confirm = await openConfirmation(sheet);

    await userEvent.click(
      within(confirm).getByRole("button", { name: "Verlassen" }),
    );

    expect(
      await screen.findByText("Noch keine Gemeinschaftskonten."),
    ).toBeVisible();

    for (const key of ["detail", "balances", "transactions"]) {
      expect(
        queryClient.getQueryState(["shared-accounts", key, 10])?.isInvalidated,
      ).toBe(true);
    }
  });

  it("sends nothing when the confirmation is cancelled", async () => {
    mockLeaveContext(settled);
    const leave = mockLeave();
    const { sheet, router } = await openSheet();
    const confirm = await openConfirmation(sheet);

    await userEvent.click(
      within(confirm).getByRole("button", { name: "Abbrechen" }),
    );

    await waitFor(() => {
      expect(
        screen.queryByRole("dialog", { name: "Gruppe verlassen?" }),
      ).not.toBeInTheDocument();
    });

    expect(leave.calls()).toBe(0);
    expect(router.state.location.pathname).toBe("/shared/10");
    expect(sheet).toBeVisible();
  });

  it("shows the server message of a 422 and stays in the group", async () => {
    mockLeaveContext(settled);
    mockLeave(() =>
      HttpResponse.json(
        {
          message: "x",
          errors: {
            membership: [
              `${NOT_ALLOWED}, wenn alle deine Ausgleichszahlungen bestätigt sind.`,
            ],
          },
        },
        { status: 422 },
      ),
    );
    const { sheet, router } = await openSheet();
    const confirm = await openConfirmation(sheet);

    await userEvent.click(
      within(confirm).getByRole("button", { name: "Verlassen" }),
    );

    expect(await within(confirm).findByRole("alert")).toHaveTextContent(
      `${NOT_ALLOWED}, wenn alle deine Ausgleichszahlungen bestätigt sind.`,
    );
    expect(router.state.location.pathname).toBe("/shared/10");
    expect(
      within(confirm).getByRole("button", { name: "Verlassen" }),
    ).toBeEnabled();
  });

  it("clears the server message when the confirmation is cancelled and opened again", async () => {
    mockLeaveContext(settled);
    mockLeave(() =>
      HttpResponse.json(
        { message: "x", errors: { membership: [NOT_ALLOWED] } },
        { status: 422 },
      ),
    );
    const { sheet } = await openSheet();
    const confirm = await openConfirmation(sheet);

    await userEvent.click(
      within(confirm).getByRole("button", { name: "Verlassen" }),
    );
    await within(confirm).findByRole("alert");
    await userEvent.click(
      within(confirm).getByRole("button", { name: "Abbrechen" }),
    );
    await waitFor(() => {
      expect(confirm).not.toBeInTheDocument();
    });

    const reopened = await openConfirmation(sheet);

    expect(within(reopened).queryByRole("alert")).not.toBeInTheDocument();
  });

  it("shows a generic error when leaving fails without a validation message", async () => {
    mockLeaveContext(settled);
    mockLeave(() => HttpResponse.json({ message: "boom" }, { status: 500 }));
    const { sheet } = await openSheet();
    const confirm = await openConfirmation(sheet);

    await userEvent.click(
      within(confirm).getByRole("button", { name: "Verlassen" }),
    );

    expect(
      await screen.findByText(
        "Etwas ist schiefgelaufen. Bitte später erneut versuchen.",
      ),
    ).toBeVisible();
  });

  it("explains a failed check instead of offering the button, and retries", async () => {
    mockLeaveContext(settled);
    let attempts = 0;
    server.use(
      http.get("/api/v1/shared-accounts/10/settlement-payments", () => {
        attempts += 1;

        return attempts === 1
          ? HttpResponse.json({ message: "boom" }, { status: 500 })
          : HttpResponse.json({ data: [] });
      }),
    );
    const { sheet } = await openSheet();

    expect(
      await within(sheet).findByText("Dein Saldo konnte nicht geprüft werden."),
    ).toBeVisible();
    expect(
      within(sheet).queryByRole("button", { name: "Gruppe verlassen" }),
    ).not.toBeInTheDocument();

    await userEvent.click(
      within(sheet).getByRole("button", { name: "Erneut versuchen" }),
    );

    expect(await findLeaveButton(sheet)).toBeEnabled();
  });
});
