import { screen, within } from "@testing-library/react";
import { http, HttpResponse } from "msw";

import { i18n } from "@/i18n";
import { cash, main, mockList } from "@/test/accounts";
import { server } from "@/test/msw-server";
import { renderRoute } from "@/test/render";
import { mockSettings } from "@/test/session";

const refund = {
  id: 1,
  account_id: 1,
  counter_account_id: null,
  type: "income",
  amount_cents: 6000,
  booked_on: "2026-05-15",
  description: "Ausgleich Urlaub",
  category: null,
  is_refund: true,
  direction: "in",
};

const salary = {
  ...refund,
  id: 2,
  amount_cents: 100000,
  booked_on: "2026-05-10",
  description: "Lohn",
  category: { id: 3, name: "Gehalt" },
  is_refund: false,
};

describe("refund rows on the account detail page", () => {
  beforeEach(() => {
    vi.useFakeTimers({
      toFake: ["Date"],
      now: new Date("2026-05-20T10:00:00"),
    });
    mockList([main, cash]);
    server.use(
      http.get("/api/v1/accounts/:id/transactions", () =>
        HttpResponse.json({
          data: [refund, salary],
          meta: { next_cursor: null },
        }),
      ),
      http.get("/api/v1/categories", () => HttpResponse.json({ data: [] })),
    );
  });

  afterEach(() => {
    vi.useRealTimers();
  });

  it("tags a refund with Rückerstattung", async () => {
    renderRoute("/accounts/1");

    const refundDay = await screen.findByRole("group", {
      name: /Fr\., 15\. Mai/u,
    });
    const salaryDay = screen.getByRole("group", { name: /So\., 10\. Mai/u });

    expect(within(refundDay).getByText("Ausgleich Urlaub")).toBeInTheDocument();
    expect(within(refundDay).getByText("Rückerstattung")).toBeInTheDocument();
    expect(
      within(refundDay).getByText("+60,00", { exact: false }),
    ).toBeInTheDocument();
    expect(within(salaryDay).getByText("Gehalt")).toBeInTheDocument();
    expect(screen.getAllByText("Rückerstattung")).toHaveLength(1);
  });

  it("tags a refund with Refund in English", async () => {
    mockSettings({ locale: "en", paypal_me_name: null });
    await i18n.changeLanguage("en");
    renderRoute("/accounts/1");

    const refundDay = await screen.findByRole("group", {
      name: /Fri, May 15/u,
    });

    expect(within(refundDay).getByText("Refund")).toBeInTheDocument();
    expect(screen.getAllByText("Refund")).toHaveLength(1);
  });
});
