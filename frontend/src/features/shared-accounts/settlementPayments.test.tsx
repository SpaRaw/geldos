import { screen, waitFor, within } from "@testing-library/react";
import userEvent from "@testing-library/user-event";
import { http, HttpResponse } from "msw";

import { settlementPayment } from "@/features/shared-accounts/groupFixtures";
import {
  mockSettlement,
  openSheet,
  PAID_AT,
  paymentRow,
} from "@/features/shared-accounts/settlementFixtures";
import { server } from "@/test/msw-server";

// The first render in a worker pays the cold import cost of the whole shell; under coverage that exceeds 5 s.
vi.setConfig({ testTimeout: 15_000 });

const ALREADY_PAID = "Diese Zahlung ist schon als bezahlt markiert.";

const iPay = settlementPayment([1, 2], 1500);
const iReceive = settlementPayment([3, 1], 500);
const others = settlementPayment([2, 3], 300);
const paidToMe = settlementPayment([2, 1], 700, { paid_at: PAID_AT });

describe("settlement payer", () => {
  it("marks my payment as paid and waits for the confirmation", async () => {
    const api = mockSettlement({ open: [iPay] });
    const sheet = await openSheet();
    const mine = await paymentRow(sheet, "Du → ben");

    expect(mine).toHaveTextContent("Offen");

    await userEvent.click(
      within(mine).getByRole("button", { name: "Als bezahlt markieren" }),
    );

    expect(
      await within(mine).findByText("Wartet auf Bestätigung"),
    ).toBeVisible();
    expect(
      within(mine).queryByRole("button", { name: "Als bezahlt markieren" }),
    ).toBeNull();
    expect(api.paid()).toBe(1);
    expect(await screen.findByText("Als bezahlt markiert.")).toBeVisible();
  });

  it("moves the focus to the new status after marking as paid", async () => {
    mockSettlement({ open: [iPay] });
    const sheet = await openSheet();
    const mine = await paymentRow(sheet, "Du → ben");

    await userEvent.click(
      within(mine).getByRole("button", { name: "Als bezahlt markieren" }),
    );

    await waitFor(() => {
      expect(within(mine).getByText("Wartet auf Bestätigung")).toHaveFocus();
    });
    const status = within(mine).getByText("Wartet auf Bestätigung");

    expect(status).toHaveClass(
      "focus-visible:ring-2",
      "focus-visible:ring-ring",
    );
    expect(status).not.toHaveClass("outline-none");

    await waitFor(() => {
      expect(status).toHaveFocus();
    });
  });

  it("refetches payments, balances and the group after marking as paid", async () => {
    const api = mockSettlement({ open: [iPay] });
    const sheet = await openSheet();
    const mine = await paymentRow(sheet, "Du → ben");
    const before = api.reads();

    await userEvent.click(
      within(mine).getByRole("button", { name: "Als bezahlt markieren" }),
    );

    await waitFor(() => {
      expect(api.reads().payments).toBeGreaterThan(before.payments);
    });

    expect(api.reads().balances).toBeGreaterThan(before.balances);
    expect(api.reads().group).toBeGreaterThan(before.group);
  });

  it("keeps the row and shows the server message when marking fails", async () => {
    mockSettlement({ open: [iPay] });
    server.use(
      http.post("/api/v1/settlement-payments/:id/paid", () =>
        HttpResponse.json(
          { message: ALREADY_PAID, errors: { payment: [ALREADY_PAID] } },
          { status: 422 },
        ),
      ),
    );
    const sheet = await openSheet();
    const mine = await paymentRow(sheet, "Du → ben");

    await userEvent.click(
      within(mine).getByRole("button", { name: "Als bezahlt markieren" }),
    );

    expect(await screen.findByText(ALREADY_PAID)).toBeVisible();
    expect(
      within(mine).getByRole("button", { name: "Als bezahlt markieren" }),
    ).toBeEnabled();
  });

  it("says something went wrong when marking fails without a message", async () => {
    mockSettlement({ open: [iPay] });
    server.use(
      http.post(
        "/api/v1/settlement-payments/:id/paid",
        () => new HttpResponse(null, { status: 500 }),
      ),
    );
    const sheet = await openSheet();

    await userEvent.click(
      within(await paymentRow(sheet, "Du → ben")).getByRole("button", {
        name: "Als bezahlt markieren",
      }),
    );

    expect(
      await screen.findByText(
        "Etwas ist schiefgelaufen. Bitte später erneut versuchen.",
      ),
    ).toBeVisible();
  });
});

describe("settlement recipient", () => {
  it("enables the confirmation only after the payer marked it as paid", async () => {
    mockSettlement({ open: [iReceive, paidToMe] });
    const sheet = await openSheet();
    const waiting = await paymentRow(sheet, "cleo → Du");
    const paid = await paymentRow(sheet, "ben → Du");

    expect(waiting).toHaveTextContent("Wartet auf Zahlung");
    expect(
      within(waiting).getByRole("button", { name: "Erhalt bestätigen" }),
    ).toBeDisabled();
    expect(paid).toHaveTextContent("Als bezahlt markiert");
    expect(
      within(paid).getByRole("button", { name: "Erhalt bestätigen" }),
    ).toBeEnabled();
  });

  it("confirms the receipt and drops the payment from the open transfers", async () => {
    const api = mockSettlement({ open: [paidToMe] });
    const sheet = await openSheet();
    const paid = await paymentRow(sheet, "ben → Du");

    await userEvent.click(
      within(paid).getByRole("button", { name: "Erhalt bestätigen" }),
    );

    await waitFor(() => {
      expect(
        within(sheet).queryByRole("list", { name: "Überweisungen" }),
      ).toBeNull();
    });

    expect(api.confirmed()).toBe(1);
    expect(api.triggers()).toBe(0);
    expect(within(sheet).getByText("Alles ausgeglichen")).toBeVisible();
    expect(await screen.findByText("Erhalt bestätigt.")).toBeVisible();
  });

  it("keeps a confirmed transfer as a done line under the open ones", async () => {
    mockSettlement({
      open: [paidToMe, settlementPayment([3, 1], 500, { paid_at: PAID_AT })],
    });
    const sheet = await openSheet();

    await userEvent.click(
      within(await paymentRow(sheet, "ben → Du")).getByRole("button", {
        name: "Erhalt bestätigen",
      }),
    );

    const done = await within(sheet).findByRole("list", { name: "Bestätigt" });
    const open = within(sheet).getByRole("list", { name: "Überweisungen" });

    expect(within(done).getByText("ben → Du")).toBeVisible();
    expect(done).toHaveTextContent("7,00 €");
    expect(within(open).queryByText("ben → Du")).toBeNull();
    expect(within(open).getByText("cleo → Du")).toBeVisible();
  });

  it("moves the focus after the confirmation", async () => {
    mockSettlement({ open: [paidToMe] });
    const sheet = await openSheet();

    await userEvent.click(
      within(await paymentRow(sheet, "ben → Du")).getByRole("button", {
        name: "Erhalt bestätigen",
      }),
    );

    const done = await within(sheet).findByRole("list", { name: "Bestätigt" });

    await waitFor(() => {
      expect(done).toHaveFocus();
    });

    expect(done).toHaveClass("focus-visible:ring-2", "focus-visible:ring-ring");
    expect(done).not.toHaveClass("outline-none");
  });

  it("refetches payments, balances and the group after the confirmation", async () => {
    const api = mockSettlement({ open: [paidToMe] });
    const sheet = await openSheet();
    const paid = await paymentRow(sheet, "ben → Du");
    const before = api.reads();

    await userEvent.click(
      within(paid).getByRole("button", { name: "Erhalt bestätigen" }),
    );

    await waitFor(() => {
      expect(api.reads().payments).toBeGreaterThan(before.payments);
    });

    expect(api.reads().balances).toBeGreaterThan(before.balances);
    expect(api.reads().group).toBeGreaterThan(before.group);
  });
});

describe("settlement between other members", () => {
  it("borders my payments and not the others", async () => {
    mockSettlement({ open: [iPay, iReceive, others] });
    const sheet = await openSheet();

    expect(await paymentRow(sheet, "Du → ben")).toHaveClass("border-brand-700");
    expect(await paymentRow(sheet, "cleo → Du")).toHaveClass(
      "border-brand-700",
    );
    expect(await paymentRow(sheet, "ben → cleo")).not.toHaveClass(
      "border-brand-700",
    );
  });

  it("lists the others read-only", async () => {
    mockSettlement({
      open: [
        iPay,
        settlementPayment([2, 3], 300, {
          paypal_me_url: "https://paypal.me/cleo/3.00EUR",
        }),
      ],
    });
    const sheet = await openSheet();
    const between = await paymentRow(sheet, "ben → cleo");

    expect(between).toHaveTextContent("zwischen anderen Mitgliedern");
    expect(between).toHaveTextContent("3,00 €");
    expect(within(between).queryByRole("button")).toBeNull();
    expect(within(between).queryByRole("link")).toBeNull();
  });
});

describe("settlement PayPal link", () => {
  const url = "https://paypal.me/ben/15.00EUR";

  it("opens the PayPal.me link of the recipient in a new tab when I pay", async () => {
    mockSettlement({
      open: [settlementPayment([1, 2], 1500, { paypal_me_url: url })],
    });
    const sheet = await openSheet();

    const link = await within(sheet).findByRole("link", {
      name: /paypal\.me\/ben\/15\.00EUR/u,
    });

    expect(link).toHaveAttribute("href", url);
    expect(link).toHaveAttribute("target", "_blank");
    expect(link).toHaveAttribute("rel", "noopener noreferrer");
  });

  it("shows no link without a PayPal.me name or when I am the recipient", async () => {
    mockSettlement({
      open: [
        iPay,
        settlementPayment([3, 1], 500, {
          paypal_me_url: "https://paypal.me/anna/5.00EUR",
        }),
      ],
    });
    const sheet = await openSheet();

    expect(await paymentRow(sheet, "Du → ben")).toBeVisible();
    expect(await paymentRow(sheet, "cleo → Du")).toBeVisible();
    expect(within(sheet).queryByRole("link")).toBeNull();
  });
});
