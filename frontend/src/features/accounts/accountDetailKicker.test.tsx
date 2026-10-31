import { screen } from "@testing-library/react";
import { http, HttpResponse } from "msw";

import { cash, main, mockList } from "@/test/accounts";
import { server } from "@/test/msw-server";
import { renderRoute } from "@/test/render";

describe("account detail kicker", () => {
  beforeEach(() => {
    mockList([main, cash]);
    server.use(
      http.get("/api/v1/accounts/:id/transactions", () =>
        HttpResponse.json({ data: [], meta: { next_cursor: null } }),
      ),
      http.get("/api/v1/categories", () => HttpResponse.json({ data: [] })),
    );
  });

  it("labels the main account", async () => {
    renderRoute("/accounts/1");

    await screen.findByRole("heading", { name: "Girokonto" });

    expect(screen.getByText("Hauptkonto")).toBeInTheDocument();
    expect(screen.queryByText("Privatkonten")).not.toBeInTheDocument();
  });

  it("labels any other account as private", async () => {
    renderRoute("/accounts/2");

    await screen.findByRole("heading", { name: "Bargeld" });

    expect(screen.getByText("Privatkonten")).toBeInTheDocument();
    expect(screen.queryByText("Hauptkonto")).not.toBeInTheDocument();
  });
});
